<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DependencyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DependencyRepository::class)]
#[ORM\Table(name: 'dependency')]
#[ORM\Index(name: 'idx_dependency_project', columns: ['project_id'])]
class Dependency
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'dependencies')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Project $project = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column(length: 100)]
    private ?string $version = null;

    #[ORM\Column]
    private bool $isDev = false;

    /**
     * @var Collection<int, Vulnerability>
     */
    #[ORM\ManyToMany(targetEntity: Vulnerability::class, inversedBy: 'dependencies')]
    #[ORM\JoinTable(name: 'dependency_vulnerability')]
    #[ORM\JoinColumn(name: 'dependency_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'vulnerability_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $vulnerabilities;

    public function __construct()
    {
        $this->vulnerabilities = new ArrayCollection();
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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    public function setVersion(string $version): static
    {
        $this->version = $version;

        return $this;
    }

    public function isDev(): bool
    {
        return $this->isDev;
    }

    public function setIsDev(bool $isDev): static
    {
        $this->isDev = $isDev;

        return $this;
    }

    /**
     * @return Collection<int, Vulnerability>
     */
    public function getVulnerabilities(): Collection
    {
        return $this->vulnerabilities;
    }

    public function addVulnerability(Vulnerability $vulnerability): static
    {
        if (!$this->vulnerabilities->contains($vulnerability)) {
            $this->vulnerabilities->add($vulnerability);
        }

        return $this;
    }

    public function removeVulnerability(Vulnerability $vulnerability): static
    {
        $this->vulnerabilities->removeElement($vulnerability);

        return $this;
    }
}
