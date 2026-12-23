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

use App\Domain\Workspace\WorkingDays;
use App\Repository\MemberProfileRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * What a workspace knows about a member beyond their role: how much they work, on which days, at
 * which rate, and over which dates.
 *
 * Whether the member is deactivated is the platform membership's business, so it is read from there
 * rather than copied here where it could go stale.
 */
#[ORM\Entity(repositoryClass: MemberProfileRepository::class)]
#[ORM\Table(name: self::TABLE_NAME)]
class MemberProfile implements TenantAwareInterface
{
    use TenantAwareTrait;

    public const string TABLE_NAME = 'member_profiles';

    /**
     * 40 hours.
     */
    public const int DEFAULT_CAPACITY_SECONDS = 144_000;

    private const int MAX_CAPACITY_SECONDS = 168 * 3600;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => self::DEFAULT_CAPACITY_SECONDS])]
    #[Assert\Range(min: 0, max: self::MAX_CAPACITY_SECONDS)]
    private int $capacitySecondsPerWeek = self::DEFAULT_CAPACITY_SECONDS;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => WorkingDays::MONDAY_TO_FRIDAY])]
    private int $workingDays = WorkingDays::MONDAY_TO_FRIDAY;

    /**
     * Level 3 of the rate ladder, in minor units of the client's currency.
     */
    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $defaultRateMinor = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $startedOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $endedOn = null;

    public function __construct(
        #[ORM\OneToOne(targetEntity: UserTenant::class)]
        #[ORM\JoinColumn(name: 'membership_id', nullable: false, onDelete: 'CASCADE')]
        private readonly UserTenant $membership,
    ) {
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        if ($this->startedOn instanceof DateTimeImmutable && $this->endedOn instanceof DateTimeImmutable && $this->endedOn < $this->startedOn) {
            $context->buildViolation('The end date cannot be before the start date.')
                ->atPath('endedOn')
                ->addViolation();
        }
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getMembership(): UserTenant
    {
        return $this->membership;
    }

    public function getUser(): User
    {
        $user = $this->membership->getUser();
        \assert($user instanceof User);

        return $user;
    }

    public function isDeactivated(): bool
    {
        return ! $this->membership->isActive();
    }

    public function getDeactivatedAt(): ?DateTimeImmutable
    {
        return $this->membership->getDeactivatedAt();
    }

    public function getCapacitySecondsPerWeek(): int
    {
        return $this->capacitySecondsPerWeek;
    }

    public function setCapacitySecondsPerWeek(int $capacitySecondsPerWeek): static
    {
        $this->capacitySecondsPerWeek = $capacitySecondsPerWeek;

        return $this;
    }

    public function getWorkingDays(): WorkingDays
    {
        return WorkingDays::fromMask($this->workingDays);
    }

    public function setWorkingDays(WorkingDays $days): static
    {
        $this->workingDays = $days->mask;

        return $this;
    }

    /**
     * The working days as ISO-8601 numbers, for forms.
     *
     * @return list<int>
     */
    public function getWorkingDayList(): array
    {
        return $this->getWorkingDays()->days();
    }

    /**
     * @param iterable<int|string> $days
     */
    public function setWorkingDayList(iterable $days): static
    {
        $numbers = [];
        foreach ($days as $day) {
            $numbers[] = (int) $day;
        }

        return $this->setWorkingDays(WorkingDays::fromDays($numbers));
    }

    public function getDefaultRateMinor(): ?int
    {
        return $this->defaultRateMinor;
    }

    public function setDefaultRateMinor(?int $defaultRateMinor): static
    {
        $this->defaultRateMinor = $defaultRateMinor;

        return $this;
    }

    public function getStartedOn(): ?DateTimeImmutable
    {
        return $this->startedOn;
    }

    public function setStartedOn(?DateTimeImmutable $startedOn): static
    {
        $this->startedOn = $startedOn;

        return $this;
    }

    public function getEndedOn(): ?DateTimeImmutable
    {
        return $this->endedOn;
    }

    public function setEndedOn(?DateTimeImmutable $endedOn): static
    {
        $this->endedOn = $endedOn;

        return $this;
    }
}
