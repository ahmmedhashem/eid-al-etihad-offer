<?php

namespace App\Http\Middleware;

use App\Support\LandingUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the landing page be served at another site's sub-path (LANDING_PUBLIC_URL) through a proxy.
 *
 * - Requests from the proxy (proven by the X-LP-Proxy-Key secret) get links, assets and uploads built
 *   on the public address, and the visitor's real IP from X-LP-Client-IP (for rate limits and leads).
 *   Only the page itself and the lead form are reachable that way; the dashboard is not.
 * - With LANDING_REDIRECT on, the old address (this app's own / and /en) answers with a 301 to the
 *   public address, keeping the query string (UTM tags).
 */
class ServeLandingFromPublicUrl
{
    private const PUBLIC_PATHS = ['/', 'en', 'leads'];

    public function handle(Request $request, Closure $next): Response
    {
        // Start clean (matters when one process handles several requests, e.g. in tests).
        LandingUrl::markProxied(false);
        URL::forceRootUrl(null);
        Inertia::resolveUrlUsing(null);
        $public = LandingUrl::publicUrl();
        $key = (string) config('landing.proxy_key');

        if ($public === '') {
            return $next($request);
        }

        $sentKey = (string) $request->headers->get('X-LP-Proxy-Key', '');
        if ($key !== '' && $sentKey !== '' && hash_equals($key, $sentKey)) {
            if (! in_array($request->path(), self::PUBLIC_PATHS, true)) {
                abort(404);
            }

            $ip = $request->headers->get('X-LP-Client-IP');
            if ($ip && filter_var($ip, FILTER_VALIDATE_IP)) {
                $request->server->set('REMOTE_ADDR', $ip);
            }

            LandingUrl::markProxied();
            URL::forceRootUrl($public);
            URL::forceScheme((string) parse_url($public, PHP_URL_SCHEME) ?: 'https');
            $basePath = rtrim((string) parse_url($public, PHP_URL_PATH), '/');
            Inertia::resolveUrlUsing(fn (Request $request) => $basePath.($request->path() === '/' ? '' : '/'.$request->path()).self::rawQuery($request));

            return $next($request);
        }

        if (config('landing.redirect_old') && $request->isMethod('GET') && in_array($request->path(), ['/', 'en'], true)) {
            $target = $request->path() === 'en' ? $public.'/en' : $public;

            // no-store: the server's nginx cache (cPanel ea-nginx) must never keep this redirect. It keys its
            // cache on this app's host + path, which the proxy also uses for the new address, so a cached
            // copy would be served back to the new address and loop forever.
            return redirect()->away($target.self::rawQuery($request), 301)
                ->header('Cache-Control', 'no-store, private');
        }

        return $next($request);
    }

    /** The query string exactly as sent (UTM tags and click IDs untouched), with its "?". */
    private static function rawQuery(Request $request): string
    {
        $uri = $request->getRequestUri();

        return str_contains($uri, '?') && ! str_ends_with($uri, '?') ? '?'.substr($uri, strpos($uri, '?') + 1) : '';
    }
}
