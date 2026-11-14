<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Dependency;
use App\Entity\Project;
use App\Entity\ScanRun;
use App\Entity\User;
use App\Entity\Vulnerability;
use App\Enum\Ecosystem;
use App\Enum\ScanStatus;
use App\Enum\Severity;
use App\Repository\ScanRunRepository;
use App\Repository\VulnerabilityRepository;
use App\Service\OsvClient;
use App\Service\RiskScoreCalculator;
use App\Service\ScanReportMailer;
use App\Service\ScanService;
use App\Tests\Support\FakeOsvHttp;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class ScanServiceTest extends TestCase
{
    private const GUZZLE_VULN = 'GHSA-cwmx-hcrq-mhc3';
    private const OTHER_VULN = 'GHSA-25mq-v84q-4j7r';

    private MockClock $clock;

    /** @var list<object> */
    private array $persisted = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-10-17 12:00:00');
        $this->persisted = [];
    }

    public function testSuccessfulScanStoresResultAndQueuesReport(): void
    {
        $project = $this->project();
        $osv = new FakeOsvHttp(
            ['guzzlehttp/guzzle' => [self::GUZZLE_VULN, self::OTHER_VULN]],
            [self::GUZZLE_VULN => 'MODERATE', self::OTHER_VULN => 'HIGH'],
        );

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())
            ->method('send')
            ->with(self::callback(static function (mixed $email): bool {
                return $email instanceof Email
                    && 'owner@example.com' === $email->getTo()[0]->getAddress()
                    && str_contains($email->getSubject() ?? '', 'Тестовый проект');
            }));

        $run = $this->service($osv, $mailer)->scan($project);

        self::assertSame(ScanStatus::Done, $run->getStatus());
        self::assertSame(2, $run->getDependenciesCount());
        self::assertSame(2, $run->getVulnerabilitiesCount());
        self::assertSame(2, $run->getNewVulnerabilitiesCount());
        self::assertSame([self::GUZZLE_VULN, self::OTHER_VULN], $run->getVulnerabilityIds());
        self::assertNotNull($run->getFinishedAt());
        self::assertNull($run->getErrorMessage());

        // S = 4 (MEDIUM) + 7 (HIGH) = 11 -> 100 * (1 - e^(-0.55)) = 42.3 -> 42, grade C
        self::assertSame(42, $project->getRiskScore());
        self::assertSame(ScanStatus::Done, $project->getScanStatus());
        self::assertEquals($this->clock->now(), $project->getLastScannedAt());

        self::assertCount(2, $this->dependency($project, 0)->getVulnerabilities());
        self::assertCount(0, $this->dependency($project, 1)->getVulnerabilities());

        $stored = $this->persistedVulnerabilities();
        self::assertSame(Severity::Medium, $stored[self::GUZZLE_VULN]->getSeverity());
        self::assertSame(Severity::High, $stored[self::OTHER_VULN]->getSeverity());
        self::assertSame('9.9.9', $stored[self::GUZZLE_VULN]->getFixedVersion());
        self::assertSame(['CVE-0000-'.substr(md5(self::GUZZLE_VULN), 0, 4)], $stored[self::GUZZLE_VULN]->getAliases());
    }

    public function testScanWithoutVulnerabilitiesGivesZeroScoreAndNoMail(): void
    {
        $project = $this->project();
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $run = $this->service(new FakeOsvHttp(), $mailer)->scan($project);

        self::assertSame(ScanStatus::Done, $run->getStatus());
        self::assertSame(0, $run->getVulnerabilitiesCount());
        self::assertSame(0, $run->getNewVulnerabilitiesCount());
        self::assertSame([], $run->getVulnerabilityIds());
        self::assertSame(0, $project->getRiskScore());
    }

    public function testNewVulnerabilitiesAreComparedWithPreviousFinishedRun(): void
    {
        $project = $this->project();
        $previous = (new ScanRun())
            ->setStatus(ScanStatus::Done)
            ->setVulnerabilityIds([self::GUZZLE_VULN]);
        $osv = new FakeOsvHttp(
            ['guzzlehttp/guzzle' => [self::GUZZLE_VULN, self::OTHER_VULN]],
            [self::GUZZLE_VULN => 'MEDIUM', self::OTHER_VULN => 'MEDIUM'],
        );

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send'); // новая уязвимость только MEDIUM — письмо не нужно

        $run = $this->service($osv, $mailer, previous: $previous)->scan($project);

        self::assertSame(2, $run->getVulnerabilitiesCount());
        self::assertSame(1, $run->getNewVulnerabilitiesCount());
    }

    public function testNewHighVulnerabilityTriggersReportButKnownOneDoesNot(): void
    {
        $project = $this->project();
        $previous = (new ScanRun())
            ->setStatus(ScanStatus::Done)
            ->setVulnerabilityIds([self::GUZZLE_VULN]);
        $osv = new FakeOsvHttp(
            ['guzzlehttp/guzzle' => [self::GUZZLE_VULN, self::OTHER_VULN]],
            [self::GUZZLE_VULN => 'CRITICAL', self::OTHER_VULN => 'HIGH'],
        );

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send');

        $run = $this->service($osv, $mailer, previous: $previous)->scan($project);

        self::assertSame(1, $run->getNewVulnerabilitiesCount());
    }

    public function testFirstScanTreatsEverythingAsNew(): void
    {
        $osv = new FakeOsvHttp(['guzzlehttp/guzzle' => [self::GUZZLE_VULN]], [self::GUZZLE_VULN => 'LOW']);

        $run = $this->service($osv, $this->createStub(MailerInterface::class))->scan($this->project());

        self::assertSame(1, $run->getNewVulnerabilitiesCount());
    }

    public function testOnlyMissingAndStaleVulnerabilitiesAreFetched(): void
    {
        $fresh = $this->knownVulnerability('GHSA-fresh-fresh-fresh', 1);
        $stale = $this->knownVulnerability('GHSA-stale-stale-stale', 8);
        $edge = $this->knownVulnerability('GHSA-edge-edge-edge', 6);

        $osv = new FakeOsvHttp(
            ['guzzlehttp/guzzle' => [
                'GHSA-fresh-fresh-fresh',
                'GHSA-stale-stale-stale',
                'GHSA-edge-edge-edge',
                'GHSA-missing-missing-missing',
            ]],
            ['GHSA-stale-stale-stale' => 'HIGH', 'GHSA-missing-missing-missing' => 'LOW'],
        );

        $run = $this->service(
            $osv,
            $this->createStub(MailerInterface::class),
            existing: [
                'GHSA-fresh-fresh-fresh' => $fresh,
                'GHSA-stale-stale-stale' => $stale,
                'GHSA-edge-edge-edge' => $edge,
            ],
        )->scan($this->project());

        self::assertSame(ScanStatus::Done, $run->getStatus());
        self::assertSame(4, $run->getVulnerabilitiesCount());
        self::assertSame(['GHSA-stale-stale-stale', 'GHSA-missing-missing-missing'], $osv->fetchedVulnerabilityIds());

        // устаревшая запись обновлена на месте и получила новое время загрузки
        self::assertSame(Severity::High, $stale->getSeverity());
        self::assertEquals($this->clock->now(), $stale->getFetchedAt());
        // свежая запись не тронута
        self::assertSame(Severity::Unknown, $fresh->getSeverity());
        // новая запись создана и сохранена
        self::assertArrayHasKey('GHSA-missing-missing-missing', $this->persistedVulnerabilities());
        self::assertArrayNotHasKey('GHSA-stale-stale-stale', $this->persistedVulnerabilities());
    }

    public function testRelinkReplacesOldVulnerabilitiesOfDependencies(): void
    {
        $project = $this->project();
        $old = $this->knownVulnerability('GHSA-old-old-old', 1);
        $this->dependency($project, 0)->addVulnerability($old);

        $osv = new FakeOsvHttp(['guzzlehttp/guzzle' => [self::GUZZLE_VULN]], [self::GUZZLE_VULN => 'LOW']);

        $this->service($osv, $this->createStub(MailerInterface::class))->scan($project);

        $linked = $this->dependency($project, 0)->getVulnerabilities();
        self::assertSame(
            [self::GUZZLE_VULN],
            $linked->map(static fn (Vulnerability $v): ?string => $v->getOsvId())->getValues(),
        );
    }

    public function testOsvFailureMarksRunAndProjectAsFailed(): void
    {
        $project = $this->project();
        $project->setRiskScore(17);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $run = $this->service(new FakeOsvHttp(failStatus: 500), $mailer)->scan($project);

        self::assertSame(ScanStatus::Failed, $run->getStatus());
        self::assertNotNull($run->getErrorMessage());
        self::assertStringContainsString('500', (string) $run->getErrorMessage());
        self::assertNotNull($run->getFinishedAt());
        self::assertSame(ScanStatus::Failed, $project->getScanStatus());
        // прошлый результат не затирается
        self::assertSame(17, $project->getRiskScore());
        self::assertNull($project->getLastScannedAt());
    }

    public function testFailureOfVulnerabilityDetailsMarksRunAsFailed(): void
    {
        // querybatch отвечает нормально, а GET /v1/vulns/{id} падает: подменяем клиент вручную.
        $http = new MockHttpClient(
            static function (string $method): MockResponse {
                if ('POST' === $method) {
                    return new MockResponse(
                        '{"results":[{"vulns":[{"id":"GHSA-cwmx-hcrq-mhc3"}]},{}]}',
                        ['http_code' => 200],
                    );
                }

                return new MockResponse('oops', ['http_code' => 502]);
            },
            'https://api.osv.dev',
        );

        $project = $this->project();
        $run = $this->buildService(new OsvClient($http, new NullLogger()), $this->createStub(MailerInterface::class))->scan($project);

        self::assertSame(ScanStatus::Failed, $run->getStatus());
        self::assertStringContainsString('502', (string) $run->getErrorMessage());
        self::assertSame(ScanStatus::Failed, $project->getScanStatus());
    }

    /**
     * @param array<string, Vulnerability> $existing
     */
    private function service(
        FakeOsvHttp $osv,
        MailerInterface $mailer,
        array $existing = [],
        ?ScanRun $previous = null,
    ): ScanService {
        return $this->buildService(new OsvClient($osv->client(), new NullLogger()), $mailer, $existing, $previous);
    }

    /**
     * @param array<string, Vulnerability> $existing
     */
    private function buildService(
        OsvClient $osvClient,
        MailerInterface $mailer,
        array $existing = [],
        ?ScanRun $previous = null,
    ): ScanService {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('isOpen')->willReturn(true);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        $vulnerabilities = $this->createStub(VulnerabilityRepository::class);
        $vulnerabilities->method('findByOsvIds')->willReturnCallback(
            static fn (array $ids): array => array_intersect_key($existing, array_flip($ids)),
        );

        $scanRuns = $this->createStub(ScanRunRepository::class);
        $scanRuns->method('findPreviousFinished')->willReturn($previous);

        $calculator = new RiskScoreCalculator();

        return new ScanService(
            $entityManager,
            $osvClient,
            $vulnerabilities,
            $scanRuns,
            $calculator,
            new ScanReportMailer($mailer, $calculator, new NullLogger(), 'noreply@depguard.local'),
            new NullLogger(),
            $this->clock,
        );
    }

    private function project(): Project
    {
        $owner = (new User())->setEmail('owner@example.com');

        $project = (new Project())
            ->setName('Тестовый проект')
            ->setEcosystem(Ecosystem::Packagist)
            ->setScanStatus(ScanStatus::Pending)
            ->setOwner($owner);
        $project->addDependency((new Dependency())->setName('guzzlehttp/guzzle')->setVersion('6.5.0')->setIsDev(false));
        $project->addDependency((new Dependency())->setName('psr/log')->setVersion('1.1.4')->setIsDev(false));

        return $project;
    }

    private function knownVulnerability(string $osvId, int $fetchedDaysAgo): Vulnerability
    {
        return (new Vulnerability())
            ->setOsvId($osvId)
            ->setSummary('known')
            ->setSeverity(Severity::Unknown)
            ->setFetchedAt($this->clock->now()->sub(new \DateInterval('P'.$fetchedDaysAgo.'D')));
    }

    private function dependency(Project $project, int $index): Dependency
    {
        $dependency = $project->getDependencies()->get($index);
        self::assertInstanceOf(Dependency::class, $dependency);

        return $dependency;
    }

    /**
     * @return array<string, Vulnerability>
     */
    private function persistedVulnerabilities(): array
    {
        $result = [];
        foreach ($this->persisted as $entity) {
            if ($entity instanceof Vulnerability) {
                $result[(string) $entity->getOsvId()] = $entity;
            }
        }

        return $result;
    }
}
