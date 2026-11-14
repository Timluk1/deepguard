<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Проверяет CSRF-токен (id "api", заголовок X-CSRF-Token) для мутирующих запросов к /api.
 * Приоритет 5 — после роутера (32) и firewall (8), т.е. анонимы уже получили 401 от entry point.
 */
final class ApiCsrfSubscriber implements EventSubscriberInterface
{
    public const TOKEN_ID = 'api';
    public const HEADER = 'X-CSRF-Token';

    private const PROTECTED_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 5],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api')
            || !\in_array($request->getMethod(), self::PROTECTED_METHODS, true)) {
            return;
        }

        $token = (string) $request->headers->get(self::HEADER, '');
        if ('' !== $token && $this->csrfTokenManager->isTokenValid(new CsrfToken(self::TOKEN_ID, $token))) {
            return;
        }

        $event->setResponse(new JsonResponse(['error' => 'Неверный CSRF-токен'], Response::HTTP_FORBIDDEN));
    }
}
