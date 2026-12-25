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

use App\Enum\ProjectRole;
use App\Repository\ProjectMemberRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Someone assigned to a project. On a private project only these people (and admins) can see it
 * and log time on it; a member with the manager role also manages the project.
 */
#[ORM\Entity(repositoryClass: ProjectMemberRepository::class)]
#[ORM\Table(name: self::TABLE_NAME)]
#[ORM\UniqueConstraint(columns: ['tenant_id', 'project_id', 'user_id'])]
#[UniqueEntity(fields: ['project', 'user'], message: 'This person is already a member of the project.')]
class ProjectMember implements TenantAwareInterface
{
    use TenantAwareTrait;

    public const string TABLE_NAME = 'project_members';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\ManyToOne(inversedBy: 'members')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Project $project = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?User $user = null;

    #[ORM\Column(length: 20, enumType: ProjectRole::class, options: ['default' => 'member'])]
    private ProjectRole $role = ProjectRole::Member;

    /**
     * The person's hourly rate on this project in minor units of the project's currency; level 5 of
     * the rate ladder.
     */
    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $rateMinor = null;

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

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getRole(): ProjectRole
    {
        return $this->role;
    }

    public function setRole(ProjectRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function isManager(): bool
    {
        return $this->role === ProjectRole::Manager;
    }

    public function getRateMinor(): ?int
    {
        return $this->rateMinor;
    }

    public function setRateMinor(?int $rateMinor): static
    {
        $this->rateMinor = $rateMinor;

        return $this;
    }
}
