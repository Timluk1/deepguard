<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class AdminTest extends WebTestCase
{
    use TestDataTrait;

    public function testGuestIsRedirectedToLogin(): void
    {
        $client = static::createClient();

        $client->request('GET', '/admin/users');

        self::assertResponseRedirects('/login');
        self::assertFalse($client->getResponse()->headers->has('WWW-Authenticate'));
    }

    public function testOrdinaryUserCannotOpenAdmin(): void
    {
        $client = static::createClient();
        $user = $this->createUser();

        $this->signIn($client, $user);
        self::assertResponseRedirects('/dashboard');
        $client->followRedirect();
        self::assertSelectorNotExists('header a[href="/admin/users"]');

        $client->request('GET', '/admin/users');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPromotedUserCanOpenAdminUntilLogout(): void
    {
        $client = static::createClient();
        $admin = $this->createUser();
        $user = $this->createUser();

        $application = new Application($client->getKernel());
        $grantAdmin = new CommandTester($application->find('app:user:grant-admin'));
        $grantAdmin->execute(['email' => $admin->getUserIdentifier()]);
        $grantAdmin->assertCommandIsSuccessful();

        $client->request('GET', '/admin/users');
        self::assertResponseRedirects('/login');
        $this->signIn($client, $admin);
        self::assertResponseRedirects('/admin/users');
        $client->followRedirect();

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('h1', 'Пользователи');
        self::assertSelectorTextContains('table', $user->getUserIdentifier());
        self::assertSelectorTextContains('header a[href="/admin/users"]', 'Админка');

        $client->clickLink('Выход');
        self::assertResponseRedirects('/');
        $client->request('GET', '/admin/users');
        self::assertResponseRedirects('/login');
    }

    public function testRevokedAdminRoleClosesAdminForAnExistingSession(): void
    {
        $client = static::createClient();
        $admin = $this->createUser()->setRoles(['ROLE_ADMIN']);
        $this->entityManager()->flush();

        $this->signIn($client, $admin);
        $client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();

        $entityManager = $this->entityManager();
        $admin = $entityManager->find(User::class, $admin->getId());
        self::assertInstanceOf(User::class, $admin);
        $admin->setRoles(['ROLE_USER']);
        $entityManager->flush();

        $client->request('GET', '/admin/users');
        self::assertResponseRedirects('/login');
    }

    private function signIn(KernelBrowser $client, User $user): void
    {
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Войти')->form([
            '_username' => $user->getUserIdentifier(),
            '_password' => self::PASSWORD,
        ]));
    }
}
