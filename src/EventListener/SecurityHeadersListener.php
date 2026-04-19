<?php

namespace App\EventListener;

use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Ajoute les headers HTTP de sécurité à toutes les réponses de l'API.
 *
 * Protection contre :
 *   - Clickjacking (X-Frame-Options, CSP frame-ancestors)
 *   - MIME sniffing (X-Content-Type-Options)
 *   - Fuite de données via Referer (Referrer-Policy)
 *   - Exécution de scripts non autorisés (CSP default-src)
 *   - Abus des APIs navigateur (Permissions-Policy)
 *   - Man-in-the-middle en prod (HSTS)
 *
 * Référence OWASP Secure Headers : https://owasp.org/www-project-secure-headers/
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
class SecurityHeadersListener
{
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();
        $headers = $response->headers;
        $path = $request->getPathInfo();

        // --- Anti-MIME sniffing ---
        $headers->set('X-Content-Type-Options', 'nosniff');

        // --- Anti-clickjacking ---
        $headers->set('X-Frame-Options', 'DENY');

        // --- Limitation du Referer ---
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // --- Permissions-Policy ---
        $headers->set(
            'Permissions-Policy',
            'geolocation=(), microphone=(), camera=(), payment=(), usb=(), magnetometer=(), gyroscope=()'
        );

        // --- HSTS : force HTTPS en production uniquement ---
        if (($_ENV['APP_ENV'] ?? 'dev') === 'prod') {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        // --- CSP : adaptative selon la route ---
        // Sur /api/docs et / (accueil) : CSP permissive pour que Swagger UI / ReDoc chargent
        //   leurs assets (CSS, JS, polices, images)
        // Sur le reste (endpoints JSON) : CSP stricte default-src 'none'
        if ($this->isDocumentationRoute($path)) {
            // CSP permissive pour l'UI de la doc (Swagger, ReDoc, GraphiQL)
            $headers->set(
                'Content-Security-Policy',
                "default-src 'self'; " .
                "img-src 'self' data: https:; " .
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://unpkg.com; " .
                "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; " .
                "font-src 'self' data: https://fonts.gstatic.com; " .
                "connect-src 'self';"
            );
        } else {
            // CSP ultra-stricte pour les endpoints JSON de l'API
            $headers->set(
                'Content-Security-Policy',
                "default-src 'none'; frame-ancestors 'none'; base-uri 'none';"
            );
        }

        // --- Cross-Origin-Resource-Policy ---
        // Empêche les attaques Spectre en interdisant l'embed cross-origin
        $headers->set('Cross-Origin-Resource-Policy', 'same-site');
    }

    /**
     * Détermine si la route concerne la documentation API (Swagger, ReDoc, GraphiQL...)
     * qui a besoin d'une CSP permissive pour charger ses assets visuels.
     */
    private function isDocumentationRoute(string $path): bool
    {
        // Racine (page d'accueil Symfony) + endpoints de doc API Platform
        return $path === '/'
            || $path === '/api'
            || $path === '/api/'
            || str_starts_with($path, '/api/docs')
            || str_starts_with($path, '/api/graphql')
            || str_starts_with($path, '/api/contexts');
    }
}
