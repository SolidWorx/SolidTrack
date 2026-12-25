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

use App\Enum\EntryMode;
use App\Enum\OverlapPolicy;
use App\Repository\WorkspaceSettingsRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The settings of one workspace (one row per workspace).
 *
 * The timezone, week start and currency are in use. The entry policies, rounding and locking are
 * stored and shown but nothing enforces them yet.
 */
#[ORM\Entity(repositoryClass: WorkspaceSettingsRepository::class)]
#[ORM\Table(name: self::TABLE_NAME)]
#[ORM\UniqueConstraint(name: 'uniq_workspace_settings_tenant', columns: ['tenant_id'])]
class WorkspaceSettings implements TenantAwareInterface
{
    use TenantAwareTrait;

    public const string TABLE_NAME = 'workspace_settings';

    public const string DEFAULT_TIMEZONE = 'UTC';

    public const string DEFAULT_CURRENCY = 'USD';

    /**
     * ISO-8601 day numbers: 1 is Monday, 7 is Sunday.
     */
    public const int DEFAULT_WEEK_START = 1;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\Column(length: 64)]
    private string $timezone = self::DEFAULT_TIMEZONE;

    #[ORM\Column(type: Types::STRING, length: 3, options: ['fixed' => true])]
    #[Assert\NotBlank]
    #[Assert\Currency]
    private string $currency = self::DEFAULT_CURRENCY;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    #[Assert\Range(min: 1, max: 7)]
    private int $weekStart = self::DEFAULT_WEEK_START;

    #[ORM\Column(length: 32, enumType: EntryMode::class, options: ['default' => 'timer_and_range'])]
    private EntryMode $entryMode = EntryMode::TimerAndRange;

    /**
     * Level 1 of the rate ladder, in minor units of the workspace currency.
     */
    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $defaultRateMinor = null;

    #[ORM\Embedded(class: RoundingPolicy::class, columnPrefix: 'rounding_')]
    private RoundingPolicy $rounding;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $policyRequireProject = false;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $policyRequireTask = false;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $policyRequireDescription = false;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $policyRequireTag = false;

    #[ORM\Column(length: 8, enumType: OverlapPolicy::class, options: ['default' => 'warn'])]
    private OverlapPolicy $policyOverlap = OverlapPolicy::Warn;

    #[ORM\Column(type: Types::INTEGER, nullable: true, options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private ?int $policyFutureDays = 0;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $policyMinSeconds = 0;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 43200])]
    #[Assert\Positive]
    private int $policyMaxDailySeconds = 43200;

    #[ORM\Column(type: Types::INTEGER, nullable: true, options: ['default' => 43200])]
    #[Assert\Positive]
    private ?int $timerMaxSeconds = 43200;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lockDate = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Positive]
    private ?int $autoLockAfterDays = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $defaultBillable = true;

    /**
     * Names of the tasks every new project starts with. Null while none are set.
     *
     * @var list<string>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $defaultTasks = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $membersSeeOwnAmounts = false;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $managersSeeRates = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $membersCreateTags = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $managersHandOff = false;

    public function __construct()
    {
        $this->rounding = new RoundingPolicy();
    }

    #[Assert\Callback]
    public function validateTimezone(ExecutionContextInterface $context): void
    {
        if (! UserClock::isValid($this->timezone)) {
            $context->buildViolation('This is not a timezone.')
                ->atPath('timezone')
                ->addViolation();
        }
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = strtoupper($currency);

        return $this;
    }

    public function getWeekStart(): int
    {
        return $this->weekStart;
    }

    public function setWeekStart(int $weekStart): static
    {
        $this->weekStart = $weekStart;

        return $this;
    }

    public function getEntryMode(): EntryMode
    {
        return $this->entryMode;
    }

    public function setEntryMode(EntryMode $entryMode): static
    {
        $this->entryMode = $entryMode;

        return $this;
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

    /**
     * @return list<string>
     */
    public function getDefaultTasks(): array
    {
        return $this->defaultTasks ?? [];
    }

    /**
     * Keeps the names that are not blank, once each, in the order given.
     *
     * @param list<string> $names
     */
    public function setDefaultTasks(array $names): static
    {
        $clean = [];
        foreach ($names as $name) {
            $name = trim($name);
            if ($name !== '' && ! in_array($name, $clean, strict: true)) {
                $clean[] = $name;
            }
        }

        $this->defaultTasks = $clean === [] ? null : $clean;

        return $this;
    }

    public function getRounding(): RoundingPolicy
    {
        return $this->rounding;
    }

    public function isPolicyRequireProject(): bool
    {
        return $this->policyRequireProject;
    }

    public function setPolicyRequireProject(bool $value): static
    {
        $this->policyRequireProject = $value;

        return $this;
    }

    public function isPolicyRequireTask(): bool
    {
        return $this->policyRequireTask;
    }

    public function setPolicyRequireTask(bool $value): static
    {
        $this->policyRequireTask = $value;

        return $this;
    }

    public function isPolicyRequireDescription(): bool
    {
        return $this->policyRequireDescription;
    }

    public function setPolicyRequireDescription(bool $value): static
    {
        $this->policyRequireDescription = $value;

        return $this;
    }

    public function isPolicyRequireTag(): bool
    {
        return $this->policyRequireTag;
    }

    public function setPolicyRequireTag(bool $value): static
    {
        $this->policyRequireTag = $value;

        return $this;
    }

    public function getPolicyOverlap(): OverlapPolicy
    {
        return $this->policyOverlap;
    }

    public function setPolicyOverlap(OverlapPolicy $policyOverlap): static
    {
        $this->policyOverlap = $policyOverlap;

        return $this;
    }

    public function getPolicyFutureDays(): ?int
    {
        return $this->policyFutureDays;
    }

    public function setPolicyFutureDays(?int $policyFutureDays): static
    {
        $this->policyFutureDays = $policyFutureDays;

        return $this;
    }

    public function getPolicyMinSeconds(): int
    {
        return $this->policyMinSeconds;
    }

    public function setPolicyMinSeconds(int $policyMinSeconds): static
    {
        $this->policyMinSeconds = $policyMinSeconds;

        return $this;
    }

    public function getPolicyMaxDailySeconds(): int
    {
        return $this->policyMaxDailySeconds;
    }

    public function setPolicyMaxDailySeconds(int $policyMaxDailySeconds): static
    {
        $this->policyMaxDailySeconds = $policyMaxDailySeconds;

        return $this;
    }

    public function getTimerMaxSeconds(): ?int
    {
        return $this->timerMaxSeconds;
    }

    public function setTimerMaxSeconds(?int $timerMaxSeconds): static
    {
        $this->timerMaxSeconds = $timerMaxSeconds;

        return $this;
    }

    public function getLockDate(): ?DateTimeImmutable
    {
        return $this->lockDate;
    }

    public function setLockDate(?DateTimeImmutable $lockDate): static
    {
        $this->lockDate = $lockDate;

        return $this;
    }

    public function getAutoLockAfterDays(): ?int
    {
        return $this->autoLockAfterDays;
    }

    public function setAutoLockAfterDays(?int $autoLockAfterDays): static
    {
        $this->autoLockAfterDays = $autoLockAfterDays;

        return $this;
    }

    public function isDefaultBillable(): bool
    {
        return $this->defaultBillable;
    }

    public function setDefaultBillable(bool $defaultBillable): static
    {
        $this->defaultBillable = $defaultBillable;

        return $this;
    }

    public function canMembersSeeOwnAmounts(): bool
    {
        return $this->membersSeeOwnAmounts;
    }

    public function setMembersSeeOwnAmounts(bool $value): static
    {
        $this->membersSeeOwnAmounts = $value;

        return $this;
    }

    public function canManagersSeeRates(): bool
    {
        return $this->managersSeeRates;
    }

    public function setManagersSeeRates(bool $value): static
    {
        $this->managersSeeRates = $value;

        return $this;
    }

    public function canMembersCreateTags(): bool
    {
        return $this->membersCreateTags;
    }

    public function setMembersCreateTags(bool $value): static
    {
        $this->membersCreateTags = $value;

        return $this;
    }

    public function canManagersHandOff(): bool
    {
        return $this->managersHandOff;
    }

    public function setManagersHandOff(bool $value): static
    {
        $this->managersHandOff = $value;

        return $this;
    }
}
