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

use App\Domain\TimeTracking\EntryRejected;
use App\Domain\TimeTracking\TimeTracker as Timer;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Form\TimeTrackerType;
use App\Repository\TimeEntryRepository;
use LogicException;
use Override;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class TimeTracker extends AbstractController
{
    use DefaultActionTrait;
    use ComponentWithFormTrait;
    use ComponentToolsTrait;
    use ShowsEntryViolations;

    /**
     * The currently running tracker (or null when nothing is being tracked).
     *
     * Held as a LiveProp so the entire component's behaviour pivots on a single
     * piece of state: actions mutate it, the template branches on it, and the
     * form is bound to it (just like editing any other Doctrine entity).
     */
    #[LiveProp]
    public ?TimeEntry $entry = null;

    public function __construct(
        private readonly TimeEntryRepository $timeEntryRepository,
        private readonly Timer $timer,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return FormInterface<TimeEntry|null>
     */
    #[Override]
    protected function instantiateForm(): FormInterface
    {
        // Lazy-load the active tracker here (rather than in #[PostMount]) so the
        // entity is populated BEFORE the trait's own initializeForm() PostMount
        // calls extractFormValues() — otherwise the form view is built against a
        // null entity and `formValues` snapshots empty values, which the trait's
        // submitFormOnRender then re-applies, wiping the entity on every render.
        $this->entry ??= $this->timeEntryRepository->findActiveTrackersForUser($this->currentUser());

        return $this->createForm(TimeTrackerType::class, $this->entry);
    }

    /**
     * After the trait's submitFormOnRender hook has bound the latest form values
     * onto $this->entry, flush them to the DB. This is what makes "type a
     * description while tracking → it's saved automatically" work.
     */
    #[PreReRender(priority: -100)]
    public function persistOnRender(): void
    {
        if (! $this->entry?->getId() instanceof Ulid) {
            return;
        }

        try {
            $this->timer->update($this->entry);
        } catch (EntryRejected) {
            // Not saved; the rules are shown when the timer stops.
        }
    }

    #[LiveAction]
    public function startTracker(): void
    {
        if ($this->entry instanceof TimeEntry) {
            return;
        }

        $this->submitForm();

        /** @var TimeEntry $entry */
        $entry = $this->getForm()
            ->getData();
        try {
            $this->timer->start($this->currentUser(), $entry);
        } catch (EntryRejected $rejected) {
            $this->showViolations($rejected, $this->translator);
        }

        $this->entry = $entry;
    }

    #[LiveAction]
    public function stopTimer(): void
    {
        $entry = $this->entry;
        if (! $entry instanceof TimeEntry) {
            return;
        }

        // Capture any final edits sitting in formValues before we close the entry.
        // The form is bound to $entry, so it mutates that same instance in place.
        $this->submitForm();

        try {
            $this->timer->stop($this->currentUser());
        } catch (EntryRejected $rejected) {
            $this->showViolations($rejected, $this->translator);
        }

        $this->entry = null;
        $this->resetForm();

        // The project column lives behind `data-live-ignore` (so TomSelect survives
        // re-renders mid-tracking), which means the morph won't visually clear it
        // when we null out the entry. Fire a browser event the field's Stimulus
        // controller listens for and resets TomSelect directly.
        $this->dispatchBrowserEvent('time-tracker:cleared');

        $this->emit('timer-stopped');
    }

    private function currentUser(): User
    {
        $user = $this->security->getUser();
        if (! $user instanceof User) {
            throw new LogicException('TimeTracker requires an authenticated User.');
        }

        return $user;
    }
}
