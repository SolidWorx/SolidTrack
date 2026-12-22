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

use App\Enum\TimeEntryStatus;
use App\Enum\TimeEntryType;
use App\Repository\TimeEntryRepository;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use Stringable;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @see \App\Tests\Entity\TimeEntryTest
 */
#[ORM\Entity(repositoryClass: TimeEntryRepository::class)]
#[ORM\Table(name: self::TABLE_NAME)]
#[ORM\UniqueConstraint(name: 'uniq_time_entries_running_user', columns: ['tenant_id', 'running_user_id'])]
#[ORM\HasLifecycleCallbacks]
class TimeEntry implements Stringable, TenantAwareInterface
{
    use TenantAwareTrait;

    public const string TABLE_NAME = 'time_entries';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\ManyToOne(inversedBy: 'timeEntries')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Project $project = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?CarbonImmutable $dateStart = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Assert\GreaterThan(propertyPath: 'dateStart', message: 'The end time must be after the start time.')]
    private ?CarbonImmutable $dateEnd = null;

    #[ORM\Column]
    private bool $billable = true;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(enumType: TimeEntryStatus::class)]
    private ?TimeEntryStatus $status = null;

    #[ORM\Column(enumType: TimeEntryType::class)]
    private ?TimeEntryType $entryType = null;

    private ?CarbonInterval $duration = null;

    #[ORM\ManyToOne(inversedBy: 'timeEntries')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    /**
     * Holds the user's id only while the entry is running and is null otherwise. The unique
     * constraint on (tenant_id, running_user_id) lets the database refuse a second running entry
     * for the same user in the same workspace; NULLs never collide, so finished entries are free.
     * It is derived from the status and user in {@see self::syncRunningUser()}; never set it by hand.
     */
    #[ORM\Column(name: 'running_user_id', type: UlidType::NAME, nullable: true)]
    private ?Ulid $runningUserId = null;

    /**
     * @var Collection<int, Tag>
     */
    #[ORM\ManyToMany(targetEntity: Tag::class)]
    #[ORM\JoinTable(name: 'time_entry_tags')]
    #[ORM\JoinColumn(name: 'time_entry_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'tag_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $tags;

    public function __construct()
    {
        $this->tags = new ArrayCollection();
    }

    public function getId(): ?Ulid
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

    public function getDateStart(): ?CarbonImmutable
    {
        return $this->dateStart;
    }

    public function setDateStart(?DateTimeInterface $dateStart): static
    {
        $this->dateStart = $dateStart instanceof DateTimeInterface ? CarbonImmutable::instance($dateStart) : null;

        return $this;
    }

    public function getDateEnd(): ?CarbonImmutable
    {
        return $this->dateEnd;
    }

    public function setDateEnd(?DateTimeInterface $dateEnd): static
    {
        $this->dateEnd = $dateEnd instanceof DateTimeInterface ? CarbonImmutable::instance($dateEnd) : null;

        return $this;
    }

    public function isBillable(): bool
    {
        return $this->billable;
    }

    public function setBillable(bool $billable): static
    {
        $this->billable = $billable;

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

    /**
     * Falls back to the project name, then the start time, so that string-casting
     * an entry (Twig, log lines, EntityType choice labels) is safe for the very
     * common case of a timer started without a description.
     */
    public function __toString(): string
    {
        if ($this->description !== null && $this->description !== '') {
            return $this->description;
        }

        return $this->project?->getName()
            ?? $this->dateStart?->format('Y-m-d H:i')
            ?? '';
    }

    public function getStatus(): ?TimeEntryStatus
    {
        return $this->status;
    }

    public function setStatus(TimeEntryStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getEntryType(): ?TimeEntryType
    {
        return $this->entryType;
    }

    public function setEntryType(TimeEntryType $entryType): static
    {
        $this->entryType = $entryType;

        return $this;
    }

    public function getDuration(): ?CarbonInterval
    {
        if (! $this->dateStart instanceof CarbonImmutable || ! $this->dateEnd instanceof CarbonImmutable) {
            return null;
        }

        return $this->duration ??= CarbonInterval::diff($this->dateStart, $this->dateEnd);
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    /**
     * @return Collection<int, Tag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function addTag(Tag $tag): static
    {
        if (! $this->tags->contains($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    public function removeTag(Tag $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function syncRunningUser(): void
    {
        $this->runningUserId = $this->status === TimeEntryStatus::TRACKING && $this->user instanceof User
            ? $this->user->getId()
            : null;
    }
}
