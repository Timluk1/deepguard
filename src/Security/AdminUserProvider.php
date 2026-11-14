<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\User\InMemoryUserProvider;

/**
 * In-memory провайдер единственного администратора.
 *
 * Логин и хэш пароля берутся из ADMIN_USERNAME / ADMIN_PASSWORD_HASH.
 * Env-переменные нельзя использовать как ключи в `memory.users` security.yaml,
 * поэтому пользователь собирается здесь, из аргументов конструктора.
 */
final class AdminUserProvider extends InMemoryUserProvider
{
    public function __construct(
        #[Autowire(env: 'ADMIN_USERNAME')]
        string $username,
        #[Autowire(env: 'ADMIN_PASSWORD_HASH')]
        string $passwordHash,
    ) {
        parent::__construct([
            $username => [
                'password' => $passwordHash,
                'roles' => ['ROLE_ADMIN'],
            ],
        ]);
    }
}
