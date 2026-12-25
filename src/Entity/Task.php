<?php

declare(strict_types=1);

/*
 * This file is part of SolidTrack project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace App\Entity;

use App\Repository\TaskRepository;
use Carbon\CarbonImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Attributes\Trashable;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableTrait;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use Stringable;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A flat category of work inside a project ("Design", "Meetings"). It is not a to-do item.
 */
#[ORM\Entity(repositoryClass: TaskRepository::class)]
#[ORM\Table(name: self::TABLE_NAME)]
#[ORM\UniqueConstraint(columns: ['tenant_id', 'project_id', 'name'])]
#[UniqueEntity(fields: ['project', 'name'], message: 'A task with this name already exists on this project.')]
#[Trashable(label: 'Tasks', icon: 'tabler:checklist')]
class Task implements Stringable, TenantAwareInterface, SoftDeletableInterface
{
    use SoftDeletableTrait;
    use TenantAwareTrait;

    public const string TABLE_NAME = 'tasks';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\ManyToOne(inversedBy: 'tasks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Project $project = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private string $name = '';

    /**
     * Whether the time on this task is billable; null takes the project's setting.
     */
    #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
    private ?bool $billable = null;

    /**
     * Where the task comes in the project's list, lowest first.
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?CarbonImmutable $archivedAt = null;

    public function getId(): ?Ulid
    {
        return $this->id ?? null;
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

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getBillable(): ?bool
    {
        return $this->billable;
    }

    public function setBillable(?bool $billable): static
    {
        $this->billable = $billable;

        return $this;
    }

    /**
     * Whether time on the task is billable: its own setting, else the project's.
     */
    public function isBillable(): bool
    {
        return $this->billable ?? $this->project?->isBillableDefault() ?? true;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getArchivedAt(): ?CarbonImmutable
    {
        return $this->archivedAt;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt instanceof CarbonImmutable;
    }

    public function archive(CarbonImmutable $at): static
    {
        $this->archivedAt ??= $at;

        return $this;
    }

    public function restore(): static
    {
        $this->archivedAt = null;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
