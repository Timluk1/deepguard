<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ScanStatus;
use App\Repository\ScanRunRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ScanRunRepository::class)]
#[ORM\Table(name: 'scan_run')]
#[ORM\Index(name: 'idx_scan_run_project', columns: ['project_id'])]
class ScanRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'scanRuns')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Project $project = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(length: 16, enumType: ScanStatus::class)]
    private ScanStatus $status = ScanStatus::Running;

    #[ORM\Column]
    private int $dependenciesCount = 0;

    #[ORM\Column]
    private int $vulnerabilitiesCount = 0;

    #[ORM\Column]
    private int $newVulnerabilitiesCount = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $errorMessage = null;

    /**
     * @var list<string> osvId уязвимостей, найденных в этом скане
     */
    #[ORM\Column(type: Types::JSON)]
    private array $vulnerabilityIds = [];

    public function __construct()
    {
        $this->startedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProject(): ?Project
    {
        return $this->project;
    }

    public function setProject(?Project $project): static
    {
        $this->project = $project;

        return $this;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeImmutable $startedAt): static
    {
        $this->startedAt = $startedAt;

        return $this;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function setFinishedAt(?\DateTimeImmutable $finishedAt): static
    {
        $this->finishedAt = $finishedAt;

        return $this;
    }

    public function getStatus(): ScanStatus
    {
        return $this->status;
    }

    public function setStatus(ScanStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getDependenciesCount(): int
    {
        return $this->dependenciesCount;
    }

    public function setDependenciesCount(int $dependenciesCount): static
    {
        $this->dependenciesCount = $dependenciesCount;

        return $this;
    }

    public function getVulnerabilitiesCount(): int
    {
        return $this->vulnerabilitiesCount;
    }

    public function setVulnerabilitiesCount(int $vulnerabilitiesCount): static
    {
        $this->vulnerabilitiesCount = $vulnerabilitiesCount;

        return $this;
    }

    public function getNewVulnerabilitiesCount(): int
    {
        return $this->newVulnerabilitiesCount;
    }

    public function setNewVulnerabilitiesCount(int $newVulnerabilitiesCount): static
    {
        $this->newVulnerabilitiesCount = $newVulnerabilitiesCount;

        return $this;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function setErrorMessage(?string $errorMessage): static
    {
        $this->errorMessage = $errorMessage;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getVulnerabilityIds(): array
    {
        return $this->vulnerabilityIds;
    }

    /**
     * @param list<string> $vulnerabilityIds
     */
    public function setVulnerabilityIds(array $vulnerabilityIds): static
    {
        $this->vulnerabilityIds = $vulnerabilityIds;

        return $this;
    }
}
