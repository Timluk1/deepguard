<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Constraints\PasswordStrength;

/**
 * Единый набор правил для нового пароля: регистрация, сброс, смена в профиле и консольная команда.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 8;
    public const MAX_LENGTH = 4096;

    /**
     * @return list<Constraint>
     */
    public static function constraints(): array
    {
        return [
            new NotBlank(message: 'Введите пароль.'),
            new Length(
                min: self::MIN_LENGTH,
                max: self::MAX_LENGTH,
                minMessage: 'Пароль должен содержать не менее {{ limit }} символов.',
                maxMessage: 'Пароль слишком длинный.',
            ),
            new PasswordStrength(
                minScore: PasswordStrength::STRENGTH_MEDIUM,
                message: 'Пароль слишком простой: используйте буквы разного регистра, цифры и спецсимволы.',
            ),
            new NotCompromisedPassword(
                message: 'Этот пароль встречается в утечках данных. Выберите другой пароль.',
            ),
        ];
    }
}
