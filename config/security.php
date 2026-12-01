<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Security headers (App\Http\Middleware\SecurityHeaders)
    |--------------------------------------------------------------------------
    |
    | The always-safe headers are sent on every response. HSTS is sent only on
    | HTTPS requests. The Content-Security-Policy ships in report-only mode so
    | it can be tuned against real traffic before it is enforced: the layouts
    | use an inline theme script and Alpine, which need 'unsafe-inline' /
    | 'unsafe-eval' until a nonce-based policy replaces them.
    |
    */

    'headers' => [
        'enabled' => env('SECURITY_HEADERS_ENABLED', true),

        'x_content_type_options' => 'nosniff',
        'x_frame_options' => 'SAMEORIGIN',
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'permissions_policy' => 'camera=(), microphone=(), geolocation=(), payment=()',

        'hsts' => [
            'enabled' => env('SECURITY_HSTS_ENABLED', true),
            'max_age' => 31536000,
            'include_subdomains' => true,
        ],

        'csp' => [
            'enabled' => env('SECURITY_CSP_ENABLED', true),
            'report_only' => env('SECURITY_CSP_REPORT_ONLY', true),
            'report_uri' => env('SECURITY_CSP_REPORT_URI'),
            'directives' => [
                'default-src' => ["'self'"],
                'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'"],
                'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.bunny.net'],
                'font-src' => ["'self'", 'https://fonts.bunny.net', 'data:'],
                'img-src' => ["'self'", 'data:', 'blob:'],
                'connect-src' => ["'self'"],
                'frame-ancestors' => ["'self'"],
                'base-uri' => ["'self'"],
                'form-action' => ["'self'"],
                'object-src' => ["'none'"],
            ],
        ],
    ],

];
