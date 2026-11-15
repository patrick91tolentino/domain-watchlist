<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The response headers in docs/security.md (T4, T13, T17).
 */
final class SecurityHeaders
{
    public function __construct(private readonly Vite $vite) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = $this->vite->useCspNonce();

        // PHP's built-in server sends it at the SAPI level, outside the response object (T13).
        header_remove('X-Powered-By');

        $response = $next($request);
        $response->headers->remove('X-Powered-By');
        $response->headers->add($this->headers($nonce));

        return $response;
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $nonce): array
    {
        return [
            'Content-Security-Policy' => $this->contentSecurityPolicy($nonce),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        $dev = $this->viteDevOrigins();

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$dev['http']}",
            "style-src 'self' 'unsafe-inline'{$dev['http']}",
            "img-src 'self' data:{$dev['http']}",
            "font-src 'self'{$dev['http']}",
            "connect-src 'self'{$dev['http']}{$dev['ws']}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    /**
     * The Vite dev server's origin, allowed only while its hot file exists.
     *
     * @return array{http: string, ws: string}
     */
    private function viteDevOrigins(): array
    {
        if (! $this->vite->isRunningHot()) {
            return ['http' => '', 'ws' => ''];
        }

        $origin = rtrim(trim((string) file_get_contents($this->vite->hotFile())), '/');
        $websocket = preg_replace('/^http/', 'ws', $origin) ?? $origin;

        return ['http' => " {$origin}", 'ws' => " {$websocket}"];
    }
}
