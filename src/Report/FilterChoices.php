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

namespace App\Report;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Repository\ClientRepository;
use App\Repository\ProjectRepository;
use App\Repository\TagRepository;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Component\Uid\Ulid;

/**
 * The clients, projects and tags the report filters offer.
 *
 * Archived items are left out unless the filter asks for them, but an archived item that is already
 * selected stays in the list so the filter still shows what it is applied to.
 */
/**
 * @see \App\Tests\Report\FilterChoicesTest
 */
final readonly class FilterChoices
{
    public function __construct(
        private ClientRepository $clientRepository,
        private ProjectRepository $projectRepository,
        private TagRepository $tagRepository,
    ) {
    }

    /**
     * @param list<string> $tagIds
     *
     * @return array{projects: list<Project>, clients: list<Client>, tags: list<Tag>}
     */
    public function choices(string $clientId, string $projectId, array $tagIds, bool $includeArchived): array
    {
        $selectedClient = $this->find($this->clientRepository, $clientId);
        $selectedProject = $this->find($this->projectRepository, $projectId);

        $projects = $this->projectRepository->listing($includeArchived);
        if ($selectedClient instanceof Client) {
            $projects = array_values(array_filter(
                $projects,
                static fn (Project $project): bool => $project->getClient()?->getId()?->equals($selectedClient->getId()) === true,
            ));
        }

        $tags = $this->tagRepository->listing($includeArchived);
        foreach ($tagIds as $tagId) {
            $tags = $this->withItem($tags, $this->find($this->tagRepository, $tagId));
        }

        return [
            'projects' => $this->withItem($projects, $selectedProject),
            'clients' => $this->withItem($this->clientRepository->listing($includeArchived), $selectedClient),
            'tags' => $tags,
        ];
    }

    /**
     * @template T of Client|Project|Tag
     *
     * @param list<T> $items
     * @param T|null  $item
     *
     * @return list<T>
     */
    private function withItem(array $items, Client|Project|Tag|null $item): array
    {
        if ($item === null) {
            return $items;
        }

        foreach ($items as $existing) {
            if ($existing->getId()?->equals($item->getId()) === true) {
                return $items;
            }
        }

        $items[] = $item;
        usort($items, static fn (Client|Project|Tag $a, Client|Project|Tag $b): int => strcasecmp((string) $a, (string) $b));

        return $items;
    }

    /**
     * @template T of object
     *
     * @param EntityRepository<T> $repository
     *
     * @return T|null
     */
    private function find(EntityRepository $repository, string $id): ?object
    {
        if ($id === '' || ! Ulid::isValid($id, Ulid::FORMAT_BASE_32)) {
            return null;
        }

        return $repository->findOneBy(['id' => Ulid::fromString($id)]);
    }
}
