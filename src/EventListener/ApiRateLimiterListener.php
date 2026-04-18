<?php

namespace App\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Applique un rate limit global sur toutes les routes /api.
 *
 * Objectif : protéger contre les attaques DDoS de base et les scrapers.
 * Limite : 120 requêtes par minute par IP (voir rate_limiter.yaml, clé 'global_api').
 *
 * L'utilisateur normal ne touchera jamais cette limite ; les clients automatisés
 * qui flood l'API seront bloqués avec un HTTP 429.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 10)]
class ApiRateLimiterListener
{
    public function __construct(
        // Injection automatique du service généré depuis rate_limiter.yaml
        #[Autowire(service: 'limiter.global_api')]
        private RateLimiterFactory $globalApiLimiter,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        // On n'applique le rate limit que sur /api (pas sur /_profiler, /_wdt...)
        if (!str_starts_with($path, '/api')) {
            return;
        }

        // Identifiant du bucket : l'IP client
        // En prod derrière un reverse proxy, penser à configurer TRUSTED_PROXIES
        $clientIp = $request->getClientIp() ?? 'unknown';
        $limiter = $this->globalApiLimiter->create($clientIp);

        $limit = $limiter->consume(1);

        // Ajout des headers standards RateLimit (RFC 9331) dans la réponse
        $request->attributes->set('_rate_limit', [
            'limit' => $limit->getLimit(),
            'remaining' => $limit->getRemainingTokens(),
            'retry_after' => $limit->getRetryAfter()->getTimestamp(),
        ]);

        if (!$limit->isAccepted()) {
            // Log pour détection d'attaque en cours
            $this->logger->warning('Global rate limit exceeded', [
                'ip' => $clientIp,
                'path' => $path,
                'user_agent' => $request->headers->get('User-Agent'),
            ]);

            $response = new JsonResponse(
                [
                    'error' => 'Trop de requêtes. Veuillez ralentir.',
                    'retryAfter' => $limit->getRetryAfter()->getTimestamp(),
                ],
                Response::HTTP_TOO_MANY_REQUESTS,
                [
                    'Retry-After' => $limit->getRetryAfter()->getTimestamp() - time(),
                    'X-RateLimit-Limit' => $limit->getLimit(),
                    'X-RateLimit-Remaining' => 0,
                ]
            );

            $event->setResponse($response);
        }
    }
}
