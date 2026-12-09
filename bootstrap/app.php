<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ServeLandingFromPublicUrl;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // The public lead form has its own spam protection (honeypot + rate limit) and no login behind it.
        // Without this, a visitor whose page sat open longer than the session lifetime would lose their lead to a 419.
        $middleware->validateCsrfTokens(except: ['leads']);

        // Before everything else, so the proxy's visitor IP is in place for rate limits.
        $middleware->prepend(ServeLandingFromPublicUrl::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A form left open past the session lifetime (or restored by the browser) carries an old security token.
        // Instead of a dead-end "419 Page Expired" screen, go back to the form with a fresh token and a short note.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() === 419 && ($e instanceof TokenMismatchException || $e->getPrevious() instanceof TokenMismatchException)) {
                // Signed-in admins (dashboard forms) get a visible "not saved" warning; everyone else is asked to sign in again.
                return $request->user()
                    ? back()->with('warning', 'Not saved because the page was out of date. Check your change and click Save again.')
                    : back()->with('status', 'Your session expired. Please sign in again.');
            }

            return $response;
        });
    })->create();
