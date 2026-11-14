<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Any failure while talking to OSV.dev (network, HTTP status, malformed payload).
 */
final class OsvApiException extends \RuntimeException
{
    public static function fromTransport(string $endpoint, \Throwable $previous): self
    {
        return new self(
            sprintf('Не удалось связаться с OSV.dev (%s): %s', $endpoint, $previous->getMessage()),
            0,
            $previous,
        );
    }

    public static function badResponse(int $status, string $endpoint, ?\Throwable $previous = null): self
    {
        return new self(
            sprintf('OSV.dev вернул HTTP %d для %s.', $status, $endpoint),
            $status,
            $previous,
        );
    }

    public static function invalidPayload(string $endpoint, string $reason, ?\Throwable $previous = null): self
    {
        return new self(
            sprintf('Некорректный ответ OSV.dev (%s): %s', $endpoint, $reason),
            0,
            $previous,
        );
    }
}
