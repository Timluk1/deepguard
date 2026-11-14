<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Для запросов к /api превращает исключения в JSON {"error": "..."}.
 *
 * Приоритет -10: после Security\Http\Firewall\ExceptionListener (1), который для анонимов отдаёт ответ
 * entry point'а (401 JSON), а для вошедших пользователей заменяет AccessDeniedException на
 * AccessDeniedHttpException (403); и после логирования исключения в ErrorListener (0),
 * но до рендера HTML-страницы ошибки (-128).
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    private const MESSAGES = [
        Response::HTTP_BAD_REQUEST => 'Некорректный запрос.',
        Response::HTTP_UNAUTHORIZED => 'Требуется вход в систему.',
        Response::HTTP_FORBIDDEN => 'Доступ запрещён.',
        Response::HTTP_NOT_FOUND => 'Не найдено.',
        Response::HTTP_METHOD_NOT_ALLOWED => 'Метод не поддерживается.',
        Response::HTTP_CONFLICT => 'Конфликт состояния.',
        Response::HTTP_UNPROCESSABLE_ENTITY => 'Некорректные данные.',
        Response::HTTP_TOO_MANY_REQUESTS => 'Слишком много запросов.',
    ];

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', -10],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $exception = $event->getThrowable();
        $headers = [];

        if ($exception instanceof AccessDeniedException) {
            $status = Response::HTTP_FORBIDDEN;
        } elseif ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            $headers = $exception->getHeaders();
        } else {
            $status = Response::HTTP_INTERNAL_SERVER_ERROR;
        }

        $message = self::MESSAGES[$status] ?? ($status >= 500 ? 'Внутренняя ошибка сервера.' : 'Ошибка запроса.');

        $event->allowCustomResponseCode();
        $event->setResponse(new JsonResponse(['error' => $message], $status, $headers));
    }
}
