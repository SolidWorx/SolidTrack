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

use App\Entity\RoundingPolicy;
use App\Enum\RoundingMode;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use function sprintf;

/**
 * @extends AbstractType<RoundingPolicy>
 */
final class RoundingPolicyType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $intervals = ['No rounding' => 0];
        foreach (RoundingPolicy::INTERVALS as $seconds) {
            if ($seconds > 0) {
                $intervals[sprintf('%d minutes', $seconds / 60)] = $seconds;
            }
        }

        $builder
            ->add('intervalSeconds', ChoiceType::class, ['label' => 'Round to', 'choices' => $intervals])
            ->add('mode', EnumType::class, [
                'label' => 'Rounding direction',
                'class' => RoundingMode::class,
                'choice_label' => static fn (RoundingMode $mode): string => ucfirst($mode->value),
            ])
            ->add('minimumSeconds', DurationType::class, ['label' => 'Minimum billable time', 'help' => 'h:mm']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => RoundingPolicy::class]);
    }
}
