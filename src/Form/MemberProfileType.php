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

use App\Entity\MemberProfile;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<MemberProfile>
 */
final class MemberProfileType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('capacitySecondsPerWeek', DurationType::class, ['label' => 'Capacity per week', 'help' => 'h:mm, for example 40:00'])
            ->add('workingDayList', ChoiceType::class, [
                'label' => 'Working days',
                'choices' => WorkspaceRegionalFields::WEEK_DAYS,
                'multiple' => true,
                'expanded' => true,
            ])
            ->add('defaultRateMinor', MoneyType::class, [
                'label' => 'Default hourly rate',
                'required' => false,
                'currency' => $options['currency'],
                'divisor' => 100,
                'input' => 'integer',
                'help' => 'Used for this member when the project does not set a rate.',
            ])
            ->add('startedOn', DateType::class, ['label' => 'Started on', 'widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false])
            ->add('endedOn', DateType::class, ['label' => 'Ended on', 'widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MemberProfile::class, 'currency' => 'USD']);
        $resolver->setAllowedTypes('currency', 'string');
    }
}
