<?php

return [
    /*
     * The public address of the landing page when it is served from another site through a proxy,
     * e.g. https://alrasikhoon.ae/final-year-offers. Empty = the page lives at this app's own root.
     */
    'public_url' => rtrim((string) env('LANDING_PUBLIC_URL', ''), '/'),

    /*
     * Shared secret the proxy sends in the X-LP-Proxy-Key header. Only requests carrying it are treated
     * as coming through the public address (and may set the visitor's IP).
     */
    'proxy_key' => (string) env('LANDING_PROXY_KEY', ''),

    /* Send visitors of the old address (this app's own / and /en) to the public address with a 301. */
    'redirect_old' => (bool) env('LANDING_REDIRECT', false),
];
