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

use App\Domain\Rate\DefaultCurrency;
use App\Entity\Concern\RoundingOverride;
use App\Enum\ProjectStatus;
use App\Enum\ProjectVisibility;
use App\Repository\ProjectRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Attributes\Trashable;
use SolidWorx\Platform\PlatformBundle\Money\Currency;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableTrait;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use SortDirection;
use Stringable;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use function sprintf;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\Table(name: self::TABLE_NAME)]
#[ORM\UniqueConstraint(columns: ['tenant_id', 'client_id', 'name'])]
#[ORM\UniqueConstraint(columns: ['tenant_id', 'code'])]
#[UniqueEntity(fields: ['client', 'name'], message: 'A project with this name already exists for this client.', ignoreNull: false)]
#[UniqueEntity(fields: ['code'], message: 'A project with this code already exists.', ignoreNull: true)]
#[Trashable(label: 'Projects', icon: 'tabler:briefcase')]
class Project implements Stringable, TenantAwareInterface, SoftDeletableInterface
{
    use RoundingOverride;
    use SoftDeletableTrait;
    use TenantAwareTrait;

    public const string TABLE_NAME = 'projects';

    public const string DEFAULT_COLOR = '#206bc4';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    /**
     * The client the work is for. A project without one is an internal project.
     */
    #[ORM\ManyToOne(inversedBy: 'projects')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Client $client = null;

    #[ORM\Column()]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $name = '';

    /**
     * The hourly rate in minor units of the project's currency (see {@see self::getCurrency()}).
     */
    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?int $rateMinor = null;

    #[ORM\Column(length: 7)]
    #[Assert\NotBlank]
    #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
    private string $color = self::DEFAULT_COLOR;

    #[ORM\Column(length: 20, enumType: ProjectStatus::class, options: ['default' => 'active'])]
    private ProjectStatus $status = ProjectStatus::Active;

    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Length(max: 32)]
    private ?string $code = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 20, enumType: ProjectVisibility::class, options: ['default' => 'public'])]
    private ProjectVisibility $visibility = ProjectVisibility::Public;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $billableDefault = true;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $startsOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\GreaterThanOrEqual(propertyPath: 'startsOn', message: 'The due date cannot be before the start date.')]
    private ?DateTimeImmutable $dueOn = null;

    /**
     * @var Collection<int, TimeEntry>
     */
    #[ORM\OneToMany(targetEntity: TimeEntry::class, mappedBy: 'project')]
    private Collection $timeEntries;

    /**
     * @var Collection<int, Task>
     */
    #[ORM\OneToMany(targetEntity: Task::class, mappedBy: 'project')]
    #[ORM\OrderBy(value: ['position' => SortDirection::Ascending, 'name' => SortDirection::Ascending])]
    private Collection $tasks;

    /**
     * @var Collection<int, ProjectMember>
     */
    #[ORM\OneToMany(targetEntity: ProjectMember::class, mappedBy: 'project')]
    private Collection $members;

    public function __construct()
    {
        $this->timeEntries = new ArrayCollection();
        $this->tasks = new ArrayCollection();
        $this->members = new ArrayCollection();
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function getClient(): ?Client
    {
        return $this->client;
    }

    public function setClient(?Client $client): static
    {
        $this->client = $client;

        return $this;
    }

    /**
     * The currency of the project's rate: its client's, or the app default when the client has none.
     */
    public function getCurrency(): Currency
    {
        return DefaultCurrency::resolve($this->client?->getCurrency());
    }

    public function getRateMinor(): ?int
    {
        return $this->rateMinor;
    }

    public function getRate(): ?Money
    {
        return $this->rateMinor === null ? null : Money::ofMinor($this->rateMinor, $this->getCurrency());
    }

    /**
     * @throws InvalidArgumentException when the rate is negative or not in the project's currency
     */
    public function setRate(?Money $rate): static
    {
        if ($rate instanceof Money) {
            if ($rate->isNegative()) {
                throw new InvalidArgumentException('A rate cannot be negative.');
            }

            if (! $rate->getCurrency()->equals($this->getCurrency())) {
                throw new InvalidArgumentException(sprintf('The rate is in %s but the project is in %s.', $rate->getCurrency(), $this->getCurrency()));
            }
        }

        $this->rateMinor = $rate?->getAmountMinor();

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

    public function getColor(): string
    {
        return $this->color;
    }

    public function setColor(string $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function isInternal(): bool
    {
        return ! $this->client instanceof Client;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(?string $code): static
    {
        $this->code = $code === null || trim($code) === '' ? null : trim($code);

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

    public function getVisibility(): ProjectVisibility
    {
        return $this->visibility;
    }

    public function setVisibility(ProjectVisibility $visibility): static
    {
        $this->visibility = $visibility;

        return $this;
    }

    public function isPrivate(): bool
    {
        return $this->visibility === ProjectVisibility::Private;
    }

    public function isBillableDefault(): bool
    {
        return $this->billableDefault;
    }

    public function setBillableDefault(bool $billableDefault): static
    {
        $this->billableDefault = $billableDefault;

        return $this;
    }

    public function getStartsOn(): ?DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function setStartsOn(?DateTimeImmutable $startsOn): static
    {
        $this->startsOn = $startsOn;

        return $this;
    }

    public function getDueOn(): ?DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function setDueOn(?DateTimeImmutable $dueOn): static
    {
        $this->dueOn = $dueOn;

        return $this;
    }

    /**
     * @return Collection<int, Task>
     */
    public function getTasks(): Collection
    {
        return $this->tasks;
    }

    /**
     * @return Collection<int, ProjectMember>
     */
    public function getMembers(): Collection
    {
        return $this->members;
    }

    public function getStatus(): ProjectStatus
    {
        return $this->status;
    }

    public function isArchived(): bool
    {
        return $this->status === ProjectStatus::Archived;
    }

    public function archive(): static
    {
        $this->status = ProjectStatus::Archived;

        return $this;
    }

    public function restore(): static
    {
        $this->status = ProjectStatus::Active;

        return $this;
    }

    /**
     * @return Collection<int, TimeEntry>
     */
    public function getTimeEntries(): Collection
    {
        return $this->timeEntries;
    }

    public function addTimeEntry(TimeEntry $timeEntry): static
    {
        if (! $this->timeEntries->contains($timeEntry)) {
            $this->timeEntries->add($timeEntry);
            $timeEntry->setProject($this);
        }

        return $this;
    }

    public function removeTimeEntry(TimeEntry $timeEntry): static
    {
        // set the owning side to null (unless already changed)
        if ($this->timeEntries->removeElement($timeEntry) && $timeEntry->getProject() === $this) {
            $timeEntry->setProject(project: null);
        }

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
