<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Dependency;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\Ecosystem;
use App\Enum\ScanStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AppFixtures extends Fixture
{
    public const DEMO_EMAIL = 'demo@depguard.local';
    public const DEMO_PASSWORD = 'Demo-Pass-2026!';
    public const DEMO_PROJECT_NAME = 'Демо: устаревший Laravel-проект';
    public const DEMO_LOCKFILE = __DIR__.'/../../fixtures/demo/composer.lock';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $user = new User();
        $user->setEmail(self::DEMO_EMAIL)
            ->setRoles(['ROLE_USER'])
            ->setIsVerified(true)
            ->setPassword($this->passwordHasher->hashPassword($user, self::DEMO_PASSWORD));
        $manager->persist($user);

        $project = new Project();
        $project->setName(self::DEMO_PROJECT_NAME)
            ->setDescription('Демонстрационный проект с намеренно устаревшими PHP-зависимостями (Guzzle 6, PHPMailer 5, Symfony 4.4 и др.).')
            ->setEcosystem(Ecosystem::Packagist)
            ->setScanStatus(ScanStatus::Pending);
        $user->addProject($project);

        foreach ($this->readLockfile(self::DEMO_LOCKFILE) as [$name, $version, $isDev]) {
            $dependency = (new Dependency())
                ->setName($name)
                ->setVersion($version)
                ->setIsDev($isDev);
            $project->addDependency($dependency);
        }

        $manager->persist($project);
        $manager->flush();
    }

    /**
     * Простой разбор composer.lock (без зависимости от LockfileParser, чтобы фикстуры были самодостаточны).
     *
     * @return list<array{string, string, bool}>
     */
    private function readLockfile(string $path): array
    {
        $content = file_get_contents($path);
        if (false === $content) {
            throw new \RuntimeException(\sprintf('Cannot read demo lockfile "%s".', $path));
        }

        $data = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($data)) {
            throw new \RuntimeException('Demo lockfile must contain a JSON object.');
        }

        $result = [];
        foreach (['packages' => false, 'packages-dev' => true] as $section => $isDev) {
            $packages = $data[$section] ?? [];
            if (!\is_array($packages)) {
                continue;
            }

            foreach ($packages as $package) {
                if (!\is_array($package)) {
                    continue;
                }

                $name = $package['name'] ?? null;
                $version = $package['version'] ?? null;
                if (!\is_string($name) || !\is_string($version)) {
                    continue;
                }

                if (1 === preg_match('/^v\d/i', $version)) {
                    $version = substr($version, 1);
                }

                $result[] = [$name, $version, $isDev];
            }
        }

        return $result;
    }
}
