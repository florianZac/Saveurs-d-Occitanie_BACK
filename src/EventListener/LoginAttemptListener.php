<?php

namespace App\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Logge les tentatives de connexion pour la traçabilité (audit de sécurité).
 *
 * Les logs sont écrits dans var/log/{env}.log (canal "security").
 * En production, il est recommandé de les envoyer vers un serveur de logs
 * centralisé (ELK, Graylog, Sentry...) pour détecter les attaques.
 */
class LoginAttemptListener
{
    public function __construct(
        private LoggerInterface $logger,
        private RequestStack $requestStack,
    ) {
    }

    /**
     * Log des échecs de connexion.
     * Utile pour détecter : brute-force, enumération de comptes, attaques distribuées.
     */
    #[AsEventListener(event: LoginFailureEvent::class)]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $request = $this->requestStack->getMainRequest();
        $data = json_decode($request?->getContent() ?? '', true);

        $this->logger->warning('Login failure', [
            'email_attempt' => $data['email'] ?? 'unknown',
            'ip' => $request?->getClientIp(),
            'user_agent' => $request?->headers->get('User-Agent'),
            'reason' => $event->getException()->getMessageKey(),
        ]);
    }

    /**
     * Log des connexions réussies.
     * Utile pour détecter : connexions depuis une IP inhabituelle,
     * reconstituer un timeline en cas d'incident.
     */
    #[AsEventListener(event: LoginSuccessEvent::class)]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        $request = $this->requestStack->getMainRequest();

        $this->logger->info('Login success', [
            'user' => $user->getUserIdentifier(),
            'ip' => $request?->getClientIp(),
        ]);
    }
}
