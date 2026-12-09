<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Turns what an admin pastes for a map location into coordinates: a full Google Maps link, a short
 * "maps.app.goo.gl" share link (followed to Google only), or plain "25.1234, 55.5678".
 */
class MapLink
{
    private const GOOGLE_HOST = '/(^|\.)google\.[a-z.]{2,6}$|^maps\.app\.goo\.gl$|^goo\.gl$/i';

    /** @return array{lat: float, lng: float}|null */
    public static function coordinates(?string $input): ?array
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }

        if ($pair = self::parse($input)) {
            return $pair;
        }

        // Short share links hide the coordinates behind redirects: follow them, but only within Google.
        $url = $input;
        for ($hop = 0; $hop < 5 && self::isGoogle($url); $hop++) {
            try {
                $response = Http::timeout(6)->withoutRedirecting()->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get($url);
            } catch (Throwable) {
                return null;
            }
            $next = $response->header('Location');
            if (! $next) {
                return null;
            }
            if ($pair = self::parse($next)) {
                return $pair;
            }
            $url = $next;
        }

        return null;
    }

    /** @return array{lat: float, lng: float}|null */
    public static function parse(string $text): ?array
    {
        $text = urldecode($text);
        $patterns = [
            '/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/',                                  // the dropped pin itself
            '/[?&](?:q|query|ll|center|destination|daddr)=(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/',
            '/\/search\/(-?\d{1,2}\.\d+)\s*,\s*\+?(-?\d{1,3}\.\d+)/',
            '/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/',                                       // map centre (last resort)
            '/^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/',                           // typed coordinates
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $lat = (float) $m[1];
                $lng = (float) $m[2];
                if (abs($lat) <= 90 && abs($lng) <= 180) {
                    return ['lat' => round($lat, 7), 'lng' => round($lng, 7)];
                }
            }
        }

        return null;
    }

    private static function isGoogle(string $url): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') === 'https' && preg_match(self::GOOGLE_HOST, $parts['host'] ?? '') === 1;
    }
}
