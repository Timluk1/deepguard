<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\AbstractBrowser;

final class LoginTest extends WebTestCase
{
    use TestDataTrait;

    public function testUnverifiedUserCannotLogIn(): void
    {
        $client = static::createClient();
        $user = $this->createUser(verified: false);

        $this->submitLogin($client, (string) $user->getEmail(), self::PASSWORD);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'подтвердите email');
    }

    public function testBlockedUserCannotLogIn(): void
    {
        $client = static::createClient();
        $user = $this->createUser(verified: true, blocked: true);

        $this->submitLogin($client, (string) $user->getEmail(), self::PASSWORD);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'заблокирован');
    }

    public function testWrongPasswordIsRejected(): void
    {
        $client = static::createClient();
        $user = $this->createUser();

        $this->submitLogin($client, (string) $user->getEmail(), 'Wrong-Password-1!');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorExists('.flash--error');
    }

    public function testVerifiedUserIsRedirectedToDashboard(): void
    {
        $client = static::createClient();
        $user = $this->createUser();

        $this->submitLogin($client, (string) $user->getEmail(), self::PASSWORD);

        self::assertResponseRedirects('/dashboard');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#dashboard-app');
    }

    public function testDashboardRedirectsAnonymousToLogin(): void
    {
        $client = static::createClient();

        $client->request('GET', '/dashboard');

        self::assertResponseRedirects('/login');
    }

    private function submitLogin(AbstractBrowser $client, string $email, string $password): void
    {
        $crawler = $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Войти')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
        $client->submit($form);
    }
}
