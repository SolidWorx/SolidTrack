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
use App\Enum\ProjectStatus;
use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Money\Currency;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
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
#[UniqueEntity(fields: ['client', 'name'], message: 'A project with this name already exists for this client.')]
class Project implements Stringable, TenantAwareInterface
{
    use TenantAwareTrait;

    public const string TABLE_NAME = 'projects';

    public const string DEFAULT_COLOR = '#206bc4';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\ManyToOne(inversedBy: 'projects')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Client $client = null;

    #[ORM\Column()]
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

    /**
     * @var Collection<int, TimeEntry>
     */
    #[ORM\OneToMany(targetEntity: TimeEntry::class, mappedBy: 'project')]
    private Collection $timeEntries;

    public function __construct()
    {
        $this->timeEntries = new ArrayCollection();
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

    public function setName(string $name): void
    {
        $this->name = $name;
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
