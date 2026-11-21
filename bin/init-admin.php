<?php

/*
 * Записывает bcrypt-хэш пароля администратора в .env.local (используется в `composer setup`).
 * Если хэш уже есть — ничего не делает. Пароль: ADMIN_PASSWORD из окружения, по умолчанию admin123.
 * Пересоздать: удалите строку ADMIN_PASSWORD_HASH из .env.local и запустите скрипт снова.
 */

$envLocal = dirname(__DIR__).'/.env.local';
$content = is_file($envLocal) ? (string) file_get_contents($envLocal) : '';

if (preg_match("/^ADMIN_PASSWORD_HASH='\\$2/m", $content)) {
    echo ".env.local already has ADMIN_PASSWORD_HASH, skipping.\n";
    exit(0);
}

$password = getenv('ADMIN_PASSWORD') ?: 'admin123';
// Одинарные кавычки обязательны: иначе Symfony Dotenv раскроет "$" в хэше как переменные.
$line = "ADMIN_PASSWORD_HASH='".password_hash($password, PASSWORD_BCRYPT, ['cost' => 13])."'";

$content = preg_match('/^ADMIN_PASSWORD_HASH=.*$/m', $content)
    ? (string) preg_replace_callback('/^ADMIN_PASSWORD_HASH=.*$/m', static fn (): string => $line, $content)
    : rtrim($content).($content === '' ? '' : "\n")."###> app/admin ###\n{$line}\n###< app/admin ###\n";

file_put_contents($envLocal, $content);
echo "Admin password hash written to .env.local (login: admin / {$password}).\n";
