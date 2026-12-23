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

namespace App\EventListener;

use App\Domain\Workspace\PendingWorkspaceDefaults;
use App\Domain\Workspace\WorkspaceDefaults;
use App\Form\WorkspaceRegionalFields;
use SolidWorx\Platform\PlatformBundle\Form\Event\TenantOnboardingFormEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use function is_int;
use function is_string;

/**
 * Asks for the workspace's currency, timezone and week start when it is created.
 *
 * The answers are not part of the platform's workspace model, so they are held until the workspace
 * exists and its settings are created.
 */
#[AsEventListener]
final readonly class TenantOnboardingFormListener
{
    public function __construct(
        private PendingWorkspaceDefaults $pending
    ) {
    }

    public function __invoke(TenantOnboardingFormEvent $event): void
    {
        $builder = $event->getBuilder();
        WorkspaceRegionalFields::add($builder, mapped: false, browserTimezone: true);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $formEvent): void {
            $form = $formEvent->getForm();
            if (! $form->isValid()) {
                return;
            }

            $currency = $form->get('currency')->getData();
            $timezone = $form->get('timezone')->getData();
            $weekStart = $form->get('weekStart')->getData();
            if (! is_string($currency) || ! is_string($timezone) || ! is_int($weekStart)) {
                return;
            }

            $this->pending->hold(new WorkspaceDefaults($currency, $timezone, $weekStart));
        });
    }
}
