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

use SolidWorx\Platform\PlatformBundle\Money\Currency;
use SolidWorx\Platform\PlatformBundle\Money\Form\MoneyType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Edits one project's rate, in the currency the project is billed in.
 *
 * @extends AbstractType<mixed>
 */
final class InlineRateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('rate', MoneyType::class, [
            'required' => false,
            'currency' => $options['currency'],
            // The input is a number field, which always submits a dot as the decimal separator.
            'locale' => 'en',
            'constraints' => [RateConstraint::nonNegative()],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('currency');
        $resolver->setAllowedTypes('currency', [Currency::class, 'string']);
        $resolver->setDefaults([
            'data_class' => null,
            'csrf_protection' => false,
        ]);
    }
}
