<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Ecosystem;
use App\Enum\ScanStatus;
use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\Table(name: 'project')]
#[ORM\Index(name: 'idx_project_owner', columns: ['owner_id'])]
class Project
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Укажите название проекта.')]
    #[Assert\Length(min: 2, max: 120, minMessage: 'Название должно быть не короче {{ limit }} символов.', maxMessage: 'Название не должно быть длиннее {{ limit }} символов.')]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 2000, maxMessage: 'Описание не должно быть длиннее {{ limit }} символов.')]
    private ?string $description = null;

    #[ORM\Column(length: 16, enumType: Ecosystem::class)]
    private ?Ecosystem $ecosystem = null;

    #[ORM\ManyToOne(inversedBy: 'projects')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $owner = null;

    #[ORM\Column(length: 16, enumType: ScanStatus::class)]
    private ScanStatus $scanStatus = ScanStatus::Pending;

    #[ORM\Column(nullable: true)]
    private ?int $riskScore = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastScannedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /**
     * @var Collection<int, Dependency>
     */
    #[ORM\OneToMany(targetEntity: Dependency::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $dependencies;

    /**
     * @var Collection<int, ScanRun>
     */
    #[ORM\OneToMany(targetEntity: ScanRun::class, mappedBy: 'project', cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['startedAt' => 'DESC'])]
    private Collection $scanRuns;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->dependencies = new ArrayCollection();
        $this->scanRuns = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getEcosystem(): ?Ecosystem
    {
        return $this->ecosystem;
    }

    public function setEcosystem(Ecosystem $ecosystem): static
    {
        $this->ecosystem = $ecosystem;

        return $this;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function getScanStatus(): ScanStatus
    {
        return $this->scanStatus;
    }

    public function setScanStatus(ScanStatus $scanStatus): static
    {
        $this->scanStatus = $scanStatus;

        return $this;
    }

    public function getRiskScore(): ?int
    {
        return $this->riskScore;
    }

    public function setRiskScore(?int $riskScore): static
    {
        $this->riskScore = $riskScore;

        return $this;
    }

    public function getLastScannedAt(): ?\DateTimeImmutable
    {
        return $this->lastScannedAt;
    }

    public function setLastScannedAt(?\DateTimeImmutable $lastScannedAt): static
    {
        $this->lastScannedAt = $lastScannedAt;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /**
     * @return Collection<int, Dependency>
     */
    public function getDependencies(): Collection
    {
        return $this->dependencies;
    }

    public function addDependency(Dependency $dependency): static
    {
        if (!$this->dependencies->contains($dependency)) {
            $this->dependencies->add($dependency);
            $dependency->setProject($this);
        }

        return $this;
    }

    public function removeDependency(Dependency $dependency): static
    {
        $this->dependencies->removeElement($dependency);

        return $this;
    }

    /**
     * @return Collection<int, ScanRun>
     */
    public function getScanRuns(): Collection
    {
        return $this->scanRuns;
    }

    public function addScanRun(ScanRun $scanRun): static
    {
        if (!$this->scanRuns->contains($scanRun)) {
            $this->scanRuns->add($scanRun);
            $scanRun->setProject($this);
        }

        return $this;
    }

    public function removeScanRun(ScanRun $scanRun): static
    {
        $this->scanRuns->removeElement($scanRun);

        return $this;
    }
}
