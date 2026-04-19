<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RateLimiter\AbstractRequestRateLimiter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Rate limiter compatible avec le firewall login_throttling de Symfony.
 *
 * Symfony 8 exige que le limiter injecté dans login_throttling implémente
 * RequestRateLimiterInterface (pas RateLimiterFactory directement).
 *
 * Cette classe fait le pont entre les deux : elle prend un RateLimiterFactory
 * et retourne un limiter basé sur l'IP client pour chaque requête.
 */
class LoginRateLimiter extends AbstractRequestRateLimiter
{
    public function __construct(
        private RateLimiterFactory $loginLimiter,
    ) {
    }

    /**
     * Limiter global par IP : 5 tentatives / 15 min
     */
    protected function getLimiters(Request $request): array
    {
        return [
            $this->loginLimiter->create($request->getClientIp() ?? 'anonymous'),
        ];
    }
}
