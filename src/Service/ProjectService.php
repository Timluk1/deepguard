<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PackageRef;
use App\Entity\Dependency;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\Ecosystem;
use App\Enum\ScanStatus;
use App\Message\ScanProjectMessage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class ProjectService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LockfileParser $lockfileParser,
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws \App\Exception\InvalidLockfileException если lock-файл не удалось разобрать
     */
    public function create(
        User $owner,
        string $name,
        ?string $description,
        Ecosystem $ecosystem,
        string $lockfileContent,
    ): Project {
        $packages = $this->uniquePackages($this->lockfileParser->parse($lockfileContent, $ecosystem));

        $description = null !== $description ? trim($description) : null;

        $project = new Project();
        $project
            ->setOwner($owner)
            ->setName(trim($name))
            ->setDescription('' === $description ? null : $description)
            ->setEcosystem($ecosystem)
            ->setScanStatus(ScanStatus::Pending);

        foreach ($packages as $package) {
            $dependency = new Dependency();
            $dependency
                ->setName($package->name)
                ->setVersion($package->version)
                ->setIsDev($package->isDev);
            $project->addDependency($dependency);
        }

        $this->entityManager->persist($project);
        $this->entityManager->flush();

        $projectId = (int) $project->getId();
        $this->messageBus->dispatch(new ScanProjectMessage($projectId));

        $this->logger->info('Project created', [
            'project_id' => $projectId,
            'owner_id' => $owner->getId(),
            'ecosystem' => $ecosystem->value,
            'dependencies' => \count($packages),
        ]);

        return $project;
    }

    public function requestRescan(Project $project): void
    {
        $project->setScanStatus(ScanStatus::Pending);
        $this->entityManager->flush();

        $projectId = (int) $project->getId();
        $this->messageBus->dispatch(new ScanProjectMessage($projectId));

        $this->logger->info('Project rescan requested', ['project_id' => $projectId]);
    }

    public function delete(Project $project): void
    {
        $projectId = $project->getId();

        $this->entityManager->remove($project);
        $this->entityManager->flush();

        $this->logger->info('Project deleted', ['project_id' => $projectId]);
    }

    /**
     * Убирает дубликаты name@version (в package-lock.json один пакет может встречаться несколько раз).
     * Если пакет встречается и как dev, и как prod — считаем его prod.
     *
     * @param list<PackageRef> $packages
     *
     * @return list<PackageRef>
     */
    private function uniquePackages(array $packages): array
    {
        $unique = [];
        foreach ($packages as $package) {
            $key = $package->key();
            if (!isset($unique[$key]) || ($unique[$key]->isDev && !$package->isDev)) {
                $unique[$key] = $package;
            }
        }

        return array_values($unique);
    }
}
