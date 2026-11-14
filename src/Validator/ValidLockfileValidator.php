<?php

declare(strict_types=1);

namespace App\Validator;

use App\Enum\Ecosystem;
use App\Exception\InvalidLockfileException;
use App\Service\LockfileParser;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ValidLockfileValidator extends ConstraintValidator
{
    public function __construct(
        private readonly LockfileParser $parser,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidLockfile) {
            throw new UnexpectedTypeException($constraint, ValidLockfile::class);
        }

        if (null === $value || '' === $value) {
            return; // NotBlank / NotNull is responsible for emptiness
        }

        if ($value instanceof File) {
            $content = $this->readFile($value, $constraint);
            if (null === $content) {
                return;
            }
        } elseif (\is_string($value)) {
            $content = $value;
            if (\strlen($content) > $constraint->maxSize) {
                $this->addTooLarge(\strlen($content), $constraint);

                return;
            }
        } else {
            throw new UnexpectedValueException($value, File::class.'|string');
        }

        $ecosystem = $constraint->ecosystem ?? $this->resolveEcosystemFromForm();
        if (null === $ecosystem) {
            // The ecosystem field is invalid/empty — it reports its own error; check JSON only.
            try {
                json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $this->context->buildViolation($constraint->invalidJsonMessage)->addViolation();
            }

            return;
        }

        try {
            $this->parser->parse($content, $ecosystem);
        } catch (InvalidLockfileException $e) {
            $message = match ($e->getReason()) {
                InvalidLockfileException::REASON_INVALID_JSON => $constraint->invalidJsonMessage,
                InvalidLockfileException::REASON_UNSUPPORTED_VERSION => $constraint->unsupportedVersionMessage,
                InvalidLockfileException::REASON_NO_PACKAGES => $constraint->noPackagesMessage,
                default => $constraint->invalidStructureMessage,
            };

            $this->context->buildViolation($message)
                ->setParameter('{{ ecosystem }}', $ecosystem->label())
                ->setCause($e)
                ->addViolation();
        }
    }

    /**
     * Returns file content or null if a violation has been added.
     */
    private function readFile(File $file, ValidLockfile $constraint): ?string
    {
        if ($file instanceof UploadedFile && !$file->isValid()) {
            $this->context->buildViolation($constraint->unreadableMessage)->addViolation();

            return null;
        }

        try {
            $size = $file->getSize();
        } catch (\RuntimeException) {
            $size = false;
        }
        if (false === $size) {
            $this->context->buildViolation($constraint->unreadableMessage)->addViolation();

            return null;
        }
        if ($size > $constraint->maxSize) {
            $this->addTooLarge($size, $constraint);

            return null;
        }

        $content = @file_get_contents($file->getPathname());
        if (false === $content) {
            $this->context->buildViolation($constraint->unreadableMessage)->addViolation();

            return null;
        }

        return $content;
    }

    private function addTooLarge(int $size, ValidLockfile $constraint): void
    {
        $this->context->buildViolation($constraint->tooLargeMessage)
            ->setParameter('{{ size }}', self::formatSize($size))
            ->setParameter('{{ limit }}', self::formatSize($constraint->maxSize))
            ->addViolation();
    }

    private function resolveEcosystemFromForm(): ?Ecosystem
    {
        $root = $this->context->getRoot();
        if (!$root instanceof FormInterface || !$root->has('ecosystem')) {
            return null;
        }

        $data = $root->get('ecosystem')->getData();
        if ($data instanceof Ecosystem) {
            return $data;
        }

        return \is_string($data) ? Ecosystem::tryFrom($data) : null;
    }

    private static function formatSize(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return sprintf('%s МБ', rtrim(rtrim(number_format($bytes / (1024 * 1024), 2, ',', ''), '0'), ','));
        }
        if ($bytes >= 1024) {
            return sprintf('%d КБ', (int) round($bytes / 1024));
        }

        return sprintf('%d Б', $bytes);
    }
}
