<?php

declare(strict_types=1);

namespace App\Exception;

use App\Enum\Ecosystem;

/**
 * Thrown by LockfileParser. The message is user-facing (Russian),
 * the reason code lets the validator pick its own configurable message.
 */
final class InvalidLockfileException extends \InvalidArgumentException
{
    public const REASON_INVALID_JSON = 'invalid_json';
    public const REASON_INVALID_STRUCTURE = 'invalid_structure';
    public const REASON_UNSUPPORTED_VERSION = 'unsupported_version';
    public const REASON_NO_PACKAGES = 'no_packages';

    private function __construct(
        string $message,
        private readonly string $reason,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidJson(?\Throwable $previous = null): self
    {
        return new self('Файл не является корректным JSON.', self::REASON_INVALID_JSON, $previous);
    }

    public static function invalidStructure(Ecosystem $ecosystem, string $details): self
    {
        return new self(
            sprintf('Структура файла не соответствует lock-файлу экосистемы %s: %s', $ecosystem->label(), $details),
            self::REASON_INVALID_STRUCTURE,
        );
    }

    public static function unsupportedNpmVersion(int $lockfileVersion): self
    {
        return new self(
            sprintf(
                'package-lock.json версии %d не поддерживается. Пересоздайте lock-файл с помощью npm 7 или новее (lockfileVersion 2 или 3).',
                $lockfileVersion,
            ),
            self::REASON_UNSUPPORTED_VERSION,
        );
    }

    public static function noPackages(): self
    {
        return new self('В lock-файле не найдено ни одного пакета, который можно проверить.', self::REASON_NO_PACKAGES);
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
