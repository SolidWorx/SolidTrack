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

use App\Domain\Archive\ArchiveException;
use App\Domain\Time\PeriodIntent;
use App\Domain\Time\TimeContext;
use App\Domain\TimeTracking\TimerService;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Repository\TimeEntryRepository;
use Carbon\CarbonInterval;
use LogicException;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;

#[AsLiveComponent]
final class UserActivity extends AbstractController
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    public function __construct(
        private readonly TimeEntryRepository $timeEntryRepository,
        private readonly TimerService $timerService,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        private readonly TimeContext $timeContext,
    ) {
    }

    /**
     * @return iterable<string, array{total: CarbonInterval, entries: list<TimeEntry>}>
     */
    #[ExposeInTemplate]
    #[LiveListener(eventName: 'timer-stopped')]
    public function userActivity(): iterable
    {
        $groups = [];

        $user = $this->currentUser();
        $today = $this->timeContext->period(PeriodIntent::Today);
        $yesterday = $this->timeContext->period(PeriodIntent::Yesterday);

        foreach ($this->timeEntryRepository->findCompleteTrackersForUser($user) as $tracker) {
            $duration = $tracker->getDuration();
            $startedAt = $tracker->getStartedAt();
            if ($duration === null || $startedAt === null) {
                continue;
            }

            $group = match (true) {
                $today->contains($startedAt) => $this->translator->trans('Today'),
                $yesterday->contains($startedAt) => $this->translator->trans('Yesterday'),
                default => $startedAt->setTimezone($today->timezone)->format('D d M Y'),
            };

            $groups[$group] ??= [
                'total' => CarbonInterval::create(),
                'entries' => [],
            ];

            $groups[$group]['total'] = $groups[$group]['total']->add($duration);
            $groups[$group]['entries'][] = $tracker;
        }

        return yield from $groups;
    }

    #[LiveAction]
    public function removeItem(#[LiveArg(name: 'id')] TimeEntry $entry): void
    {
        $this->assertOwnedByCurrentUser($entry);

        $this->timeEntryRepository->remove($entry);
        $this->emit('entry-updated');
    }

    #[LiveAction]
    public function toggleBillable(#[LiveArg(name: 'id')] TimeEntry $entry): void
    {
        $this->assertOwnedByCurrentUser($entry);

        $entry->setBillable(! $entry->isBillable());
        $this->timeEntryRepository->save($entry);
        $this->emit('entry-updated');
    }

    /**
     * Start a new timer carrying over the project, description, tags and billable
     * flag of an entry already in the list.
     *
     * Only one tracker may run per user (see TimeEntryRepository::findActiveTrackersForUser),
     * so a running timer is stopped and closed off first rather than the click being
     * refused — refusing would leave the most-used control in the list doing nothing
     * whenever a timer happens to be running.
     *
     * Returns a redirect rather than re-rendering in place: the tracker bar's project
     * and tag fields sit behind `data-live-ignore` (TomSelect owns that DOM), so a
     * live morph cannot show the carried-over project. A full render can.
     */
    #[LiveAction]
    public function resumeEntry(#[LiveArg(name: 'id')] TimeEntry $entry): RedirectResponse
    {
        $this->assertOwnedByCurrentUser($entry);

        $resumed = new TimeEntry();
        $resumed
            ->setProject($entry->getProject())
            ->setDescription($entry->getDescription())
            ->setBillable($entry->isBillable());

        foreach ($entry->getTags() as $tag) {
            $resumed->addTag($tag);
        }

        try {
            $running = $this->timerService->start($resumed, $this->currentUser(), $this->clock->now());
        } catch (ArchiveException) {
            $this->addFlash('danger', $this->translator->trans('This entry is on an archived project, client or tag. Restore it before you track time on it.'));

            return $this->redirectToRoute('dashboard');
        }

        // Rendered by the layout's flash block as a Tabler alert, which is what
        // announces the state change to screen readers after the redirect.
        $this->addFlash(
            $running instanceof TimeEntry ? 'info' : 'success',
            $running instanceof TimeEntry
                ? $this->translator->trans('Previous timer stopped. Now tracking: %entry%', ['%entry%' => (string) $resumed])
                : $this->translator->trans('Now tracking: %entry%', ['%entry%' => (string) $resumed]),
        );

        return $this->redirectToRoute('dashboard');
    }

    private function assertOwnedByCurrentUser(TimeEntry $entry): void
    {
        if ($entry->getUser()?->getId()->equals($this->currentUser()->getId()) !== true) {
            throw $this->createAccessDeniedException('This time entry belongs to another user.');
        }
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (! $user instanceof User) {
            throw new LogicException('UserActivity requires an authenticated User.');
        }

        return $user;
    }
}
