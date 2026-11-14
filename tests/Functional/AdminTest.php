<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Админка на HTTP Basic. Учётка из .env.test: admin / admin-test-pass
 * (в when@test security.yaml для InMemoryUser включён хэшер plaintext).
 */
final class AdminTest extends WebTestCase
{
    use TestDataTrait;

    private const ADMIN_USER = 'admin';
    private const ADMIN_PASSWORD = 'admin-test-pass';

    public function testWithoutBasicAuthReturns401(): void
    {
        $client = static::createClient();

        $client->request('GET', '/admin/users');

        self::assertResponseStatusCodeSame(401);
        self::assertStringContainsString('Basic', (string) $client->getResponse()->headers->get('WWW-Authenticate'));
    }

    public function testWrongPasswordReturns401(): void
    {
        $client = static::createClient();

        $client->request('GET', '/admin/users', [], [], [
            'PHP_AUTH_USER' => self::ADMIN_USER,
            'PHP_AUTH_PW' => 'wrong-password',
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testWithBasicAuthReturnsUserList(): void
    {
        $client = static::createClient();
        $user = $this->createUser();

        $client->request('GET', '/admin/users', [], [], [
            'PHP_AUTH_USER' => self::ADMIN_USER,
            'PHP_AUTH_PW' => self::ADMIN_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('h1', 'Пользователи');
        self::assertSelectorTextContains('table', (string) $user->getEmail());
    }

    public function testOrdinaryUserSessionDoesNotGiveAccessToAdmin(): void
    {
        $client = static::createClient();
        $user = $this->createUser();

        // Настоящий вход через форму: loginUser() кладёт токен и в общее хранилище,
        // которое видят stateless-фаерволы, поэтому для этой проверки он не подходит.
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Войти')->form([
            '_username' => (string) $user->getEmail(),
            '_password' => self::PASSWORD,
        ]));
        self::assertResponseRedirects('/dashboard');

        $client->request('GET', '/admin/users');

        // firewall "admin" не знает сессий основного firewall: требуется Basic
        self::assertResponseStatusCodeSame(401);
    }
}
