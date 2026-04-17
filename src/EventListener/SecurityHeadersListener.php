<?php

namespace App\EventListener;

use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Ajoute des headers HTTP de sécurité à toutes les réponses.
 *
 * Headers ajoutés :
 *   - X-Content-Type-Options : empêche les navigateurs de deviner le type MIME
 *                              (bloque les attaques de type MIME sniffing)
 *   - X-Frame-Options : empêche l'inclusion du site dans une iframe (anti-clickjacking)
 *   - Referrer-Policy : limite les infos envoyées dans le header Referer
 *   - Strict-Transport-Security (en prod uniquement) : force HTTPS pendant 1 an
 *   - Content-Security-Policy : limite les ressources que le navigateur peut charger
 *
 * Référence OWASP : https://owasp.org/www-project-secure-headers/
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
class SecurityHeadersListener
{
    public function __invoke(ResponseEvent $event): void
    {
        // On ne traite que la requête principale (pas les sous-requêtes ESI)
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();
        $headers = $response->headers;

        // Bloque le MIME sniffing
        $headers->set('X-Content-Type-Options', 'nosniff');

        // Anti-clickjacking : interdit l'inclusion en iframe depuis un autre domaine
        $headers->set('X-Frame-Options', 'DENY');

        // Limite les infos envoyées dans le Referer
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Désactive les fonctionnalités non nécessaires pour une API
        $headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');

        // HSTS : uniquement en prod (HTTPS) car inutile en dev local HTTP
        // max-age=31536000 = 1 an, includeSubDomains, preload : pour HSTS preload list
        if ($_ENV['APP_ENV'] === 'prod') {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Pour une API JSON, on n'a pas besoin d'exécuter de scripts : CSP très strict
        // default-src 'none' = bloque tout par défaut, sauf ce qu'on autorise explicitement
        // frame-ancestors 'none' = équivalent moderne de X-Frame-Options: DENY
        $headers->set(
            'Content-Security-Policy',
            "default-src 'none'; frame-ancestors 'none';"
        );
    }
}
