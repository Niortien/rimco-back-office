<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;

/**
 * En-têtes de sécurité sur toutes les réponses.
 * La CSP interdit tout script ou style inline : le JS et le CSS vivent dans public/assets.
 * Les images sont autorisées depuis le domaine des médias (MEDIA_URL), souvent un CDN distinct.
 */
final class SecurityHeadersMiddleware implements Middleware
{
    private readonly string $csp;

    public function __construct(string $mediaUrl)
    {
        $this->csp = "default-src 'self'; script-src 'self'; style-src 'self'; "
            . trim("img-src 'self' data: blob: " . self::origin($mediaUrl)) . '; '
            . "font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'";
    }

    public function process(Request $request, callable $next, array $args = []): Response
    {
        $response = $next($request)
            ->withHeader('Content-Security-Policy', $this->csp)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure()) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /**
     * « https://media.rimco-motors.com/media » → « https://media.rimco-motors.com ». Chemin relatif → '' (déjà couvert par 'self').
     */
    private static function origin(string $url): string
    {
        $parts = parse_url($url);

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
