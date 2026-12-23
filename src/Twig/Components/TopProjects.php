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

namespace App\Twig\Components;

use App\Domain\Report\ReportDimension;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Repository\ProjectRepository;
use App\Time\Duration;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use LogicException;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;

#[AsLiveComponent]
final class TopProjects extends AbstractController
{
    use DefaultActionTrait;

    private const int LIMIT = 5;

    public function __construct(
        private readonly ReportQuery $reportQuery,
        private readonly ProjectRepository $projectRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{
     *     projects: list<array{project: Project, duration: CarbonInterval, percent: float}>,
     *     total: CarbonInterval,
     * }
     */
    #[ExposeInTemplate]
    #[LiveListener(eventName: 'timer-stopped')]
    #[LiveListener(eventName: 'entry-updated')]
    public function topProjects(): array
    {
        $user = $this->currentUser();
        $now = CarbonImmutable::instance($this->clock->now());
        $start = $now->startOfWeek();
        $end = $now->endOfWeek();

        $scope = new ReportScope($user, $start, $end);

        /** @var array<string, array{id: string, seconds: int}> $byProject */
        $byProject = [];
        foreach ($this->reportQuery->totals($scope, ReportDimension::Project) as $row) {
            if ($row->projectId === null) {
                continue;
            }

            $key = $row->projectId->toRfc4122();
            $byProject[$key] ??= ['id' => $key, 'seconds' => 0];
            $byProject[$key]['seconds'] += $row->seconds;
        }

        $running = $this->reportQuery->runningEntryIn($scope, $now);
        $runningProject = $running?->getProject();
        if ($running instanceof TimeEntry && $runningProject instanceof Project && $runningProject->getId() instanceof Ulid) {
            $key = $runningProject->getId()->toRfc4122();
            $byProject[$key] ??= ['id' => $key, 'seconds' => 0];
            $byProject[$key]['seconds'] += $running->elapsedSeconds($now) ?? 0;
        }

        usort($byProject, static fn (array $a, array $b): int => $b['seconds'] <=> $a['seconds']);
        $top = array_slice($byProject, 0, self::LIMIT);
        $totalSeconds = array_sum(array_column($byProject, 'seconds'));

        // Only the few projects that are shown are loaded as entities.
        $projects = [];
        foreach ($top as $row) {
            $project = $this->projectRepository->find(Ulid::fromString($row['id']));
            if (! $project instanceof Project) {
                continue;
            }

            $projects[] = [
                'project' => $project,
                'duration' => Duration::fromSeconds($row['seconds']),
                'percent' => $totalSeconds > 0 ? ($row['seconds'] / $totalSeconds) * 100 : 0.0,
            ];
        }

        return [
            'projects' => $projects,
            'total' => Duration::fromSeconds($totalSeconds),
        ];
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (! $user instanceof User) {
            throw new LogicException('TopProjects requires an authenticated User.');
        }

        return $user;
    }
}
