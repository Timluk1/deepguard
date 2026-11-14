<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RegistrationTest extends WebTestCase
{
    use TestDataTrait;

    public function testRegistrationCreatesUnverifiedUserAndQueuesConfirmationEmail(): void
    {
        $client = static::createClient();
        $email = sprintf('new-%s@example.com', bin2hex(random_bytes(4)));

        $crawler = $client->request('GET', '/register');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Зарегистрироваться')->form([
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => 'Strong-Test-Pass-2026!',
            'registration_form[plainPassword][second]' => 'Strong-Test-Pass-2026!',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/login');
        self::assertQueuedEmailCount(1);

        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);
        self::assertFalse($user->isVerified());
        self::assertFalse($user->isBlocked());
        self::assertNotSame('Strong-Test-Pass-2026!', $user->getPassword());
        self::assertNotEmpty($user->getPassword());
    }

    public function testRegistrationWithMismatchedPasswordsShowsErrorAndCreatesNothing(): void
    {
        $client = static::createClient();
        $email = sprintf('mismatch-%s@example.com', bin2hex(random_bytes(4)));

        $crawler = $client->request('GET', '/register');
        $form = $crawler->selectButton('Зарегистрироваться')->form([
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => 'Strong-Test-Pass-2026!',
            'registration_form[plainPassword][second]' => 'Another-Test-Pass-2026!',
        ]);
        $client->submit($form);

        self::assertFalse($client->getResponse()->isRedirect());
        self::assertSelectorTextContains('body', 'Пароли не совпадают');
        self::assertQueuedEmailCount(0);
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => $email]));
    }

    public function testRegistrationWithDuplicateEmailIsRejected(): void
    {
        $client = static::createClient();
        $existing = $this->createUser();

        $crawler = $client->request('GET', '/register');
        $form = $crawler->selectButton('Зарегистрироваться')->form([
            'registration_form[email]' => (string) $existing->getEmail(),
            'registration_form[plainPassword][first]' => 'Strong-Test-Pass-2026!',
            'registration_form[plainPassword][second]' => 'Strong-Test-Pass-2026!',
        ]);
        $client->submit($form);

        self::assertFalse($client->getResponse()->isRedirect());
        self::assertSelectorTextContains('body', 'уже зарегистрирован');
        self::assertQueuedEmailCount(0);
    }
}
