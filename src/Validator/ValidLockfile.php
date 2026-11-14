<?php

declare(strict_types=1);

namespace App\Validator;

use App\Enum\Ecosystem;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * Validates an uploaded lock file (File/UploadedFile) or its raw content (string).
 *
 * The ecosystem is taken from the explicit `ecosystem` option or, inside a form,
 * from the root form's `ecosystem` field.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class ValidLockfile extends Constraint
{
    public const DEFAULT_MAX_SIZE = 5 * 1024 * 1024;

    public string $tooLargeMessage = 'Файл слишком большой ({{ size }}). Максимальный размер — {{ limit }}.';
    public string $unreadableMessage = 'Не удалось прочитать загруженный файл.';
    public string $invalidJsonMessage = 'Файл не является корректным JSON.';
    public string $invalidStructureMessage = 'Структура файла не соответствует lock-файлу экосистемы {{ ecosystem }}.';
    public string $unsupportedVersionMessage = 'Формат package-lock.json версии 1 не поддерживается. Пересоздайте файл с помощью npm 7 или новее.';
    public string $noPackagesMessage = 'В lock-файле не найдено ни одного пакета, который можно проверить.';

    public int $maxSize = self::DEFAULT_MAX_SIZE;
    public ?Ecosystem $ecosystem = null;

    /**
     * @param string[]|null $groups
     */
    #[HasNamedArguments]
    public function __construct(
        ?int $maxSize = null,
        ?Ecosystem $ecosystem = null,
        ?string $tooLargeMessage = null,
        ?string $invalidJsonMessage = null,
        ?string $invalidStructureMessage = null,
        ?string $noPackagesMessage = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);

        $this->maxSize = $maxSize ?? $this->maxSize;
        $this->ecosystem = $ecosystem ?? $this->ecosystem;
        $this->tooLargeMessage = $tooLargeMessage ?? $this->tooLargeMessage;
        $this->invalidJsonMessage = $invalidJsonMessage ?? $this->invalidJsonMessage;
        $this->invalidStructureMessage = $invalidStructureMessage ?? $this->invalidStructureMessage;
        $this->noPackagesMessage = $noPackagesMessage ?? $this->noPackagesMessage;
    }
}
