<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Dependency;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\Ecosystem;
use App\Enum\ScanStatus;
use App\Message\ScanProjectMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Хелперы для функциональных тестов (используется в классах, наследующих WebTestCase).
 * Данные создаются через EntityManager; изоляцию между тестами обеспечивает DAMA (откат транзакции).
 */
trait TestDataTrait
{
    private const PASSWORD = 'Test-Pass-2026!';

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function createUser(
        ?string $email = null,
        bool $verified = true,
        bool $blocked = false,
        string $password = self::PASSWORD,
    ): User {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);

        $user = new User();
        $user->setEmail($email ?? sprintf('user-%s@example.com', bin2hex(random_bytes(4))))
            ->setRoles(['ROLE_USER'])
            ->setIsVerified($verified)
            ->setIsBlocked($blocked)
            ->setPassword($hasher->hashPassword($user, $password));

        $entityManager = $this->entityManager();
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    /**
     * Проект Packagist с двумя зависимостями (guzzlehttp/guzzle 6.5.0 и dev-зависимость phpunit/phpunit 9.5.0).
     */
    private function createProject(
        User $owner,
        string $name = 'Тестовый проект',
        ScanStatus $status = ScanStatus::Done,
        ?int $riskScore = 42,
    ): Project {
        $project = new Project();
        $project->setName($name)
            ->setDescription('Создан в тесте')
            ->setEcosystem(Ecosystem::Packagist)
            ->setScanStatus($status)
            ->setRiskScore($riskScore)
            ->setOwner($owner);
        $project->addDependency((new Dependency())->setName('guzzlehttp/guzzle')->setVersion('6.5.0')->setIsDev(false));
        $project->addDependency((new Dependency())->setName('phpunit/phpunit')->setVersion('9.5.0')->setIsDev(true));

        $entityManager = $this->entityManager();
        $entityManager->persist($project);
        $entityManager->flush();

        return $project;
    }

    /**
     * Сообщения ScanProjectMessage, отправленные в in-memory транспорт async за последний запрос.
     *
     * @return list<ScanProjectMessage>
     */
    private function sentScanMessages(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        $messages = [];
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof ScanProjectMessage) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * @return array<mixed>
     */
    private function decodeJson(string $content): array
    {
        $data = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
