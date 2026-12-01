<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds baseline security headers to every response (see config/security.php).
 * Headers a route already set itself are left alone.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('security.headers.enabled')) {
            return $response;
        }

        $config = config('security.headers');

        $headers = [
            'X-Content-Type-Options' => $config['x_content_type_options'],
            'X-Frame-Options' => $config['x_frame_options'],
            'Referrer-Policy' => $config['referrer_policy'],
            'Permissions-Policy' => $config['permissions_policy'],
        ];

        if ($request->isSecure() && $config['hsts']['enabled']) {
            $headers['Strict-Transport-Security'] = 'max-age='.$config['hsts']['max_age']
                .($config['hsts']['include_subdomains'] ? '; includeSubDomains' : '');
        }

        if ($config['csp']['enabled']) {
            $name = $config['csp']['report_only']
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';
            $headers[$name] = $this->contentSecurityPolicy($config['csp']);
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    /**
     * @param  array{directives: array<string, array<int, string>>, report_uri: string|null}  $csp
     */
    private function contentSecurityPolicy(array $csp): string
    {
        $parts = [];

        foreach ($csp['directives'] as $directive => $sources) {
            $parts[] = trim($directive.' '.implode(' ', $sources));
        }

        if (! empty($csp['report_uri'])) {
            $parts[] = 'report-uri '.$csp['report_uri'];
        }

        return implode('; ', $parts);
    }
}
