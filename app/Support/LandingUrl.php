<?php

namespace App\Support;

/**
 * Where the landing page lives. Normally at this app's root; when LANDING_PUBLIC_URL is set it is
 * served through a proxy at that address (e.g. alrasikhoon.ae/final-year-offers) while the dashboard
 * stays on this app's own domain.
 */
class LandingUrl
{
    private static bool $proxied = false;

    public static function markProxied(bool $proxied = true): void
    {
        self::$proxied = $proxied;
    }

    /** True while handling a request that came through the public address. */
    public static function proxied(): bool
    {
        return self::$proxied;
    }

    public static function publicUrl(): string
    {
        return (string) config('landing.public_url');
    }

    /** Absolute page URLs per language: the public address when one is set, else this app's own. */
    public static function alternates(): array
    {
        $base = self::publicUrl();

        return $base !== ''
            ? ['ar' => $base, 'en' => $base.'/en']
            : ['ar' => url('/'), 'en' => url('/en')];
    }

    /** Path (no host) the browser should use for an app path such as /leads on the current address. */
    public static function path(string $path): string
    {
        return (string) parse_url(url($path), PHP_URL_PATH) ?: '/';
    }

    /**
     * Uploaded files are stored as "/storage/..." paths. Under the public address those must carry
     * the sub-path, so turn every one into a full URL on the address the page is being viewed on.
     */
    public static function absolutizeUploads(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map([self::class, 'absolutizeUploads'], $value);
        }

        return is_string($value) && str_starts_with($value, '/storage/') ? url($value) : $value;
    }
}
