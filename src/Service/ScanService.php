<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\OsvVulnerability;
use App\Dto\PackageRef;
use App\Entity\Dependency;
use App\Entity\Project;
use App\Entity\ScanRun;
use App\Entity\Vulnerability;
use App\Enum\Ecosystem;
use App\Enum\ScanStatus;
use App\Enum\Severity;
use App\Repository\ScanRunRepository;
use App\Repository\VulnerabilityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Scans the dependencies of a project against OSV.dev and stores the result as a ScanRun.
 */
final class ScanService
{
    private const REFRESH_AFTER = 'P7D';
    private const ERROR_MESSAGE_MAX_LENGTH = 2000;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OsvClient $osvClient,
        private readonly VulnerabilityRepository $vulnerabilityRepository,
        private readonly ScanRunRepository $scanRunRepository,
        private readonly RiskScoreCalculator $riskScoreCalculator,
        private readonly ScanReportMailer $scanReportMailer,
        private readonly LoggerInterface $logger,
        private readonly ClockInterface $clock,
    ) {
    }

    public function scan(Project $project): ScanRun
    {
        $projectId = $project->getId();
        /** @var list<Dependency> $dependencies */
        $dependencies = array_values($project->getDependencies()->toArray());

        // 1. Start the run.
        $run = new ScanRun();
        $run->setProject($project);
        $run->setStartedAt($this->clock->now());
        $run->setStatus(ScanStatus::Running);
        $run->setDependenciesCount(\count($dependencies));
        $run->setVulnerabilitiesCount(0);
        $run->setNewVulnerabilitiesCount(0);
        $run->setVulnerabilityIds([]);
        $project->setScanStatus(ScanStatus::Running);
        $this->entityManager->persist($run);
        $this->entityManager->flush();

        $this->logger->info('Scan started', ['project' => $projectId, 'dependencies' => \count($dependencies)]);

        /** @var list<Vulnerability> $newVulnerabilities */
        $newVulnerabilities = [];

        try {
            $ecosystem = self::requireEcosystem($project->getEcosystem());

            // 2. Ask OSV which vulnerabilities affect each dependency.
            $packages = array_map(
                static fn (Dependency $d): PackageRef => new PackageRef((string) $d->getName(), (string) $d->getVersion(), $d->isDev()),
                $dependencies,
            );
            $idsByIndex = [] === $packages ? [] : $this->osvClient->queryBatch($packages, $ecosystem);

            /** @var array<string, PackageRef> $packageById osvId => first affected package */
            $packageById = [];
            foreach ($idsByIndex as $index => $ids) {
                foreach ($ids as $id) {
                    $packageById[$id] ??= $packages[$index];
                }
            }
            $allIds = array_map('strval', array_keys($packageById));

            // 3. Load known vulnerabilities, fetch new or stale ones.
            $vulnerabilities = $this->upsertVulnerabilities($allIds, $packageById);

            // 4. Relink dependencies.
            foreach ($dependencies as $index => $dependency) {
                foreach ($dependency->getVulnerabilities()->toArray() as $old) {
                    $dependency->removeVulnerability($old);
                }
                foreach ($idsByIndex[$index] ?? [] as $id) {
                    if (isset($vulnerabilities[$id])) {
                        $dependency->addVulnerability($vulnerabilities[$id]);
                    }
                }
            }

            // 5. New vulnerabilities (compared to the previous finished run) and risk score.
            $previous = $this->scanRunRepository->findPreviousFinished($project, $run);
            $previousIds = null !== $previous ? array_flip(self::stringList($previous->getVulnerabilityIds())) : [];
            $newVulnerabilities = [];
            foreach ($vulnerabilities as $id => $vulnerability) {
                if (!isset($previousIds[$id])) {
                    $newVulnerabilities[] = $vulnerability;
                }
            }

            $riskScore = $this->riskScoreCalculator->calculate(array_map(
                static fn (Vulnerability $v): Severity => self::severityOf($v->getSeverity()),
                array_values($vulnerabilities),
            ));

            // 6. Finish.
            $now = $this->clock->now();
            $run->setStatus(ScanStatus::Done);
            $run->setFinishedAt($now);
            $run->setVulnerabilitiesCount(\count($vulnerabilities));
            $run->setNewVulnerabilitiesCount(\count($newVulnerabilities));
            $run->setVulnerabilityIds($allIds);
            $project->setRiskScore($riskScore->score);
            $project->setLastScannedAt($now);
            $project->setScanStatus(ScanStatus::Done);
            $this->entityManager->flush();

            $this->logger->info('Scan finished', [
                'project' => $projectId,
                'dependencies' => \count($dependencies),
                'vulnerabilities' => \count($vulnerabilities),
                'new' => \count($newVulnerabilities),
                'risk_score' => $riskScore->score,
                'grade' => $riskScore->grade,
            ]);
        } catch (\Throwable $e) {
            $this->markFailed($project, $run, $e);

            return $run;
        }

        try {
            $this->scanReportMailer->sendIfNeeded($project, $run, $newVulnerabilities);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send scan report', ['project' => $projectId, 'exception' => $e]);
        }

        return $run;
    }

    /**
     * @param list<string>              $ids
     * @param array<string, PackageRef> $packageById
     *
     * @return array<string, Vulnerability> keyed by osvId
     */
    private function upsertVulnerabilities(array $ids, array $packageById): array
    {
        if ([] === $ids) {
            return [];
        }

        $now = $this->clock->now();
        $staleBefore = $now->sub(new \DateInterval(self::REFRESH_AFTER));
        $existing = $this->vulnerabilityRepository->findByOsvIds($ids);

        $result = [];
        $fetched = 0;
        foreach ($ids as $id) {
            $vulnerability = $existing[$id] ?? null;
            if (null !== $vulnerability && !self::isStale($vulnerability->getFetchedAt(), $staleBefore)) {
                $result[$id] = $vulnerability;
                continue;
            }

            $dto = $this->osvClient->getVulnerability($id);
            ++$fetched;

            if (null === $vulnerability) {
                $vulnerability = new Vulnerability($now);
                $vulnerability->setOsvId($id);
                $this->entityManager->persist($vulnerability);
            }
            $this->apply($vulnerability, $dto, $packageById[$id] ?? null, $now);
            $result[$id] = $vulnerability;
        }

        $this->logger->info('Vulnerabilities resolved', ['total' => \count($ids), 'fetched' => $fetched]);

        return $result;
    }

    private function apply(Vulnerability $vulnerability, OsvVulnerability $dto, ?PackageRef $package, \DateTimeImmutable $now): void
    {
        $vulnerability->setAliases($dto->aliases);
        $vulnerability->setSummary($dto->summary);
        $vulnerability->setDetails($dto->details);
        $vulnerability->setSeverity($dto->severity);
        $vulnerability->setFixedVersion(null !== $package ? $dto->fixedVersionFor($package->name, $package->version) : null);
        $vulnerability->setPublishedAt($dto->publishedAt);
        $vulnerability->setModifiedAt($dto->modifiedAt);
        $vulnerability->setFetchedAt($now);
    }

    private function markFailed(Project $project, ScanRun $run, \Throwable $e): void
    {
        $this->logger->error('Scan failed', ['project' => $project->getId(), 'exception' => $e]);

        $errorMessage = mb_substr($e->getMessage(), 0, self::ERROR_MESSAGE_MAX_LENGTH);

        if (!$this->entityManager->isOpen()) {
            // A database error closed the EntityManager: write the failed state through the
            // connection directly, otherwise the project would stay "running" forever.
            $this->markFailedViaConnection($project, $run, $errorMessage);

            return;
        }

        try {
            $run->setStatus(ScanStatus::Failed);
            $run->setFinishedAt($this->clock->now());
            $run->setErrorMessage($errorMessage);
            $project->setScanStatus(ScanStatus::Failed);
            $this->entityManager->flush();
        } catch (\Throwable $flushError) {
            $this->logger->error('Failed to persist failed scan state', ['project' => $project->getId(), 'exception' => $flushError]);
        }
    }

    private function markFailedViaConnection(Project $project, ScanRun $run, string $errorMessage): void
    {
        $runId = $run->getId();
        $projectId = $project->getId();
        if (null === $runId || null === $projectId) {
            return;
        }

        try {
            $connection = $this->entityManager->getConnection();
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $connection->update(
                $this->entityManager->getClassMetadata(ScanRun::class)->getTableName(),
                [
                    'status' => ScanStatus::Failed->value,
                    'finished_at' => $this->clock->now()->format('Y-m-d H:i:s'),
                    'error_message' => $errorMessage,
                ],
                ['id' => $runId],
            );
            $connection->update(
                $this->entityManager->getClassMetadata(Project::class)->getTableName(),
                ['scan_status' => ScanStatus::Failed->value],
                ['id' => $projectId],
            );
        } catch (\Throwable $dbError) {
            $this->logger->error('Failed to persist failed scan state', ['project' => $projectId, 'exception' => $dbError]);
        }
    }

    private static function requireEcosystem(?Ecosystem $ecosystem): Ecosystem
    {
        return $ecosystem ?? throw new \LogicException('Project ecosystem is not set.');
    }

    private static function severityOf(?Severity $severity): Severity
    {
        return $severity ?? Severity::Unknown;
    }

    private static function isStale(?\DateTimeInterface $fetchedAt, \DateTimeImmutable $staleBefore): bool
    {
        return null === $fetchedAt || $fetchedAt < $staleBefore;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function stringList(array $values): array
    {
        return array_values(array_filter($values, 'is_string'));
    }
}
