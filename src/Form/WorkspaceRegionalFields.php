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

namespace App\Form;

use App\Entity\WorkspaceSettings;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CurrencyType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The three choices every workspace makes first: currency, timezone and the day the week starts.
 * Shared by the onboarding form and the settings page so both ask the same way.
 */
final class WorkspaceRegionalFields
{
    /**
     * @var array<string, int>
     */
    public const array WEEK_DAYS = [
        'Monday' => 1,
        'Tuesday' => 2,
        'Wednesday' => 3,
        'Thursday' => 4,
        'Friday' => 5,
        'Saturday' => 6,
        'Sunday' => 7,
    ];

    /**
     * @param FormBuilderInterface<covariant mixed> $builder
     * @param bool                        $mapped          false when the form's data is not a WorkspaceSettings
     * @param bool                        $browserTimezone preselect the visitor's own timezone in the browser
     */
    public static function add(FormBuilderInterface $builder, bool $mapped = true, bool $browserTimezone = false): void
    {
        $builder
            ->add('currency', CurrencyType::class, [
                'label' => 'Currency',
                'mapped' => $mapped,
                'data' => $mapped ? null : WorkspaceSettings::DEFAULT_CURRENCY,
                'help' => 'New clients start with this currency.',
            ])
            ->add('timezone', TimezoneType::class, [
                'label' => 'Timezone',
                'mapped' => $mapped,
                'data' => $mapped ? null : WorkspaceSettings::DEFAULT_TIMEZONE,
                'help' => 'Team reports, reminders and lock dates follow this timezone.',
                'attr' => $browserTimezone ? ['data-controller' => 'browser-timezone'] : [],
            ])
            ->add('weekStart', ChoiceType::class, [
                'label' => 'Week starts on',
                'mapped' => $mapped,
                'choices' => self::WEEK_DAYS,
                'data' => $mapped ? null : WorkspaceSettings::DEFAULT_WEEK_START,
            ]);
    }
}
