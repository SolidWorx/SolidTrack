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

use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Repository\TimeEntryRepository;
use App\Time\Duration;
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
use Symfony\Component\Validator\Context\ExecutionContextInterface;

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
    private ?Ulid $id = null;

    #[ORM\ManyToOne(inversedBy: 'timeEntries')]
    #[ORM\JoinColumn(onDelete: 'RESTRICT')]
    private ?Project $project = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'RESTRICT')]
    private ?Task $task = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?CarbonImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Assert\GreaterThan(propertyPath: 'startedAt', message: 'The end time must be after the start time.')]
    private ?CarbonImmutable $endedAt = null;

    /**
     * Whole seconds between start and end. Null while the entry is running. It is derived from
     * the two timestamps by {@see self::complete()}, {@see self::reschedule()} and the date setters,
     * so reports can sum it in SQL; never set it by hand.
     */
    #[ORM\Column(name: 'duration_seconds', type: Types::INTEGER, nullable: true)]
    private ?int $durationSeconds = null;

    #[ORM\Column]
    private bool $billable = true;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $description = null;

    #[ORM\Column(enumType: TimeEntryStatus::class)]
    private ?TimeEntryStatus $status = null;

    #[ORM\Column(enumType: TimeEntrySource::class)]
    private ?TimeEntrySource $source = null;

    #[ORM\ManyToOne(inversedBy: 'timeEntries')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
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
    #[ORM\InverseJoinColumn(name: 'tag_id', referencedColumnName: 'id', onDelete: 'RESTRICT')]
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

    public function getTask(): ?Task
    {
        return $this->task;
    }

    public function setTask(?Task $task): static
    {
        $this->task = $task;

        return $this;
    }

    /**
     * A task is only valid on its own project.
     */
    #[Assert\Callback]
    public function validateTask(ExecutionContextInterface $context): void
    {
        if (! $this->task instanceof Task) {
            return;
        }

        $taskProject = $this->task->getProject();
        if (! $this->project instanceof Project) {
            $context->buildViolation('Choose a project before choosing a task.')
                ->atPath('task')
                ->addViolation();

            return;
        }

        $same = $taskProject instanceof Project
            && ($taskProject === $this->project || ($taskProject->getId() instanceof Ulid && $taskProject->getId()->equals($this->project->getId())));
        if (! $same) {
            $context->buildViolation('This task does not belong to the chosen project.')
                ->atPath('task')
                ->addViolation();
        }
    }

    public function getStartedAt(): ?CarbonImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(?DateTimeInterface $startedAt): static
    {
        $this->startedAt = $startedAt instanceof DateTimeInterface ? CarbonImmutable::instance($startedAt) : null;
        $this->syncDuration();

        return $this;
    }

    public function getEndedAt(): ?CarbonImmutable
    {
        return $this->endedAt;
    }

    public function setEndedAt(?DateTimeInterface $endedAt): static
    {
        $this->endedAt = $endedAt instanceof DateTimeInterface ? CarbonImmutable::instance($endedAt) : null;
        $this->syncDuration();

        return $this;
    }

    /**
     * Stops the entry at the given time and marks it as completed.
     */
    public function complete(DateTimeInterface $endedAt): static
    {
        $this->setEndedAt($endedAt);
        $this->status = TimeEntryStatus::COMPLETED;

        return $this;
    }

    /**
     * Moves the entry to a new start and end. An entry given an end time is complete, one without
     * an end time is running.
     */
    public function reschedule(DateTimeInterface $startedAt, ?DateTimeInterface $endedAt): static
    {
        $this->startedAt = CarbonImmutable::instance($startedAt);
        $this->endedAt = $endedAt instanceof DateTimeInterface ? CarbonImmutable::instance($endedAt) : null;
        $this->status = $this->endedAt instanceof CarbonImmutable ? TimeEntryStatus::COMPLETED : TimeEntryStatus::RUNNING;
        $this->syncDuration();

        return $this;
    }

    /**
     * A new, unsaved entry with this one's project, description, tags, billable flag, user and
     * source, and no times.
     */
    public function copyDetails(): self
    {
        $copy = new self();
        $copy->project = $this->project;
        $copy->description = $this->description;
        $copy->billable = $this->billable;
        $copy->user = $this->user;
        $copy->source = $this->source;

        foreach ($this->tags as $tag) {
            $copy->addTag($tag);
        }

        return $copy;
    }

    public function getDurationSeconds(): ?int
    {
        return $this->durationSeconds;
    }

    /**
     * Seconds the entry has been running at the given time; null unless it is running.
     */
    public function elapsedSeconds(DateTimeInterface $now): ?int
    {
        if ($this->status !== TimeEntryStatus::RUNNING || ! $this->startedAt instanceof CarbonImmutable) {
            return null;
        }

        return max(0, $now->getTimestamp() - $this->startedAt->getTimestamp());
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
            ?? $this->startedAt?->format('Y-m-d H:i')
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

    public function getSource(): ?TimeEntrySource
    {
        return $this->source;
    }

    public function setSource(TimeEntrySource $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getDuration(): ?CarbonInterval
    {
        if ($this->durationSeconds === null) {
            return null;
        }

        return Duration::fromSeconds($this->durationSeconds);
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

    /**
     * Names of the archived project, client and tags this entry points at.
     *
     * @return list<string>
     */
    public function archivedItemNames(): array
    {
        $names = [];
        if ($this->project?->isArchived() === true) {
            $names[] = $this->project->getName();
        }

        $client = $this->project?->getClient();
        if ($client?->isArchived() === true) {
            $names[] = $client->getName() ?? '';
        }

        if ($this->task?->isArchived() === true) {
            $names[] = $this->task->getName();
        }

        foreach ($this->tags as $tag) {
            if ($tag->isArchived()) {
                $names[] = $tag->getName();
            }
        }

        return array_values(array_unique($names));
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
        $this->runningUserId = $this->status === TimeEntryStatus::RUNNING && $this->user instanceof User
            ? $this->user->getId()
            : null;
    }

    private function syncDuration(): void
    {
        $this->durationSeconds = $this->startedAt instanceof CarbonImmutable && $this->endedAt instanceof CarbonImmutable
            ? $this->endedAt->getTimestamp() - $this->startedAt->getTimestamp()
            : null;
    }
}
