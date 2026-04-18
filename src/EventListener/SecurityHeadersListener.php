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

        $response = $event->getResponse();
        $headers = $response->headers;

        // --- Anti-MIME sniffing ---
        // Empêche le navigateur de "deviner" le type MIME et d'exécuter
        // du JS déguisé en image par exemple
        $headers->set('X-Content-Type-Options', 'nosniff');

        // --- Anti-clickjacking ---
        // Interdit TOUT embedding du site en iframe, même depuis le même domaine
        $headers->set('X-Frame-Options', 'DENY');

        // --- Limitation du Referer ---
        // En cross-origin, on envoie juste l'origine (pas l'URL complète avec paramètres)
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // --- Permissions-Policy ---
        // Désactive les APIs navigateur qui ne servent pas à l'API JSON
        $headers->set(
            'Permissions-Policy',
            'geolocation=(), microphone=(), camera=(), payment=(), usb=(), magnetometer=(), gyroscope=()'
        );

        // --- HSTS : force HTTPS en production ---
        // max-age = 1 an, includeSubDomains, preload pour HSTS preload list
        if (($_ENV['APP_ENV'] ?? 'dev') === 'prod') {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        // --- CSP sur l'API ---
        // default-src 'none' : tout est bloqué sauf ce qu'on autorise explicitement
        // frame-ancestors 'none' : équivalent moderne et plus strict de X-Frame-Options
        // NOTE : connect-src 'self' permet au front de faire des appels AJAX vers l'API
        //        si le front est servi depuis le même domaine (sinon utiliser une CSP front).
        $headers->set(
            'Content-Security-Policy',
            "default-src 'none'; frame-ancestors 'none'; base-uri 'none';"
        );

        // --- Cross-Origin-Resource-Policy ---
        // Empêche les attaques de type Spectre en interdisant aux autres origines
        // d'embed la réponse de l'API
        $headers->set('Cross-Origin-Resource-Policy', 'same-site');
    }
}
