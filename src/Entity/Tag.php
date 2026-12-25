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

use App\Repository\TagRepository;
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
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TagRepository::class)]
#[ORM\Table(name: self::TABLE_NAME)]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(columns: ['tenant_id', 'name'])]
#[UniqueEntity(fields: ['name'], message: 'A tag with this name already exists.')]
#[Trashable(label: 'Tags', icon: 'tabler:tag')]
class Tag implements Stringable, TenantAwareInterface, SoftDeletableInterface
{
    use SoftDeletableTrait;
    use TenantAwareTrait;

    public const string TABLE_NAME = 'tags';

    public const string DEFAULT_COLOR = '#206bc4';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name = '';

    #[ORM\Column(length: 100)]
    private string $slug = '';

    #[ORM\Column(length: 7)]
    #[Assert\NotBlank]
    #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
    private string $color = self::DEFAULT_COLOR;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?CarbonImmutable $archivedAt = null;

    public function getId(): ?Ulid
    {
        return $this->id;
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

    public function getSlug(): string
    {
        return $this->slug;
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

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function updateSlug(): void
    {
        $this->slug = new AsciiSlugger()
            ->slug($this->name)
            ->lower()
            ->toString();
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
