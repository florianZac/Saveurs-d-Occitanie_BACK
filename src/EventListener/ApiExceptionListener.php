<?php

namespace App\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Intercepte toutes les exceptions non gérées sur les endpoints /api
 * pour retourner du JSON propre et éviter de fuiter la stack trace complète
 * (qui peut révéler la structure du code, des chemins serveur, etc.).
 *
 * Les erreurs sont quand même loggées côté serveur pour debug.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 0)]
class ApiExceptionListener
{
    public function __construct(
        private LoggerInterface $logger,
        private string $appEnv,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();

        // N'intercepter que les requêtes API
        if (!str_starts_with($request->getPathInfo(), '/api')) {
            return;
        }

        $exception = $event->getThrowable();

        // Si c'est une HttpException Symfony, on récupère le code HTTP prévu
        if ($exception instanceof HttpExceptionInterface) {
            $statusCode = $exception->getStatusCode();
            $message = $exception->getMessage();
        } else {
            // Erreur non prévue : on renvoie 500 et on cache le détail en prod
            $statusCode = JsonResponse::HTTP_INTERNAL_SERVER_ERROR;
            $message = $this->appEnv === 'dev'
                ? $exception->getMessage()
                : 'Une erreur interne est survenue.';
        }

        // Log de l'erreur pour debug (toujours, même en dev)
        $this->logger->error('API exception', [
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'path' => $request->getPathInfo(),
            'method' => $request->getMethod(),
        ]);

        $response = new JsonResponse([
            'error' => $message,
            'code' => $statusCode,
        ], $statusCode);

        $event->setResponse($response);
    }
}
