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

use App\Domain\Rate\DefaultCurrency;
use App\Entity\Client;
use App\Entity\Project;
use App\Repository\ClientRepository;
use Brick\Math\RoundingMode;
use Doctrine\ORM\QueryBuilder;
use InvalidArgumentException;
use Locale;
use SolidWorx\Platform\PlatformBundle\Money\Form\MoneyType;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use function sprintf;

/**
 * @extends AbstractType<Project>
 */
class ProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $project = $options['data'] ?? null;
        $keepClient = $project instanceof Project && $project->getClient() instanceof Client ? [$project->getClient()] : [];

        $builder
            ->add('name')
            ->add('client', EntityType::class, [
                'class' => Client::class,
                // Archived clients are not offered, except the one the project already belongs to.
                'query_builder' => static fn (ClientRepository $repository): QueryBuilder => $repository->pickerQueryBuilder($keepClient),
                'choice_label' => 'name',
                'autocomplete' => true,
            ])
            // Typed in the project's currency as it is now; stored in the currency of the submitted client.
            ->add('rate', MoneyType::class, [
                'required' => false,
                'mapped' => false,
                'data' => $project instanceof Project ? $project->getRate() : null,
                'currency' => $project instanceof Project ? $project->getCurrency() : DefaultCurrency::resolve(clientCurrency: null),
                // The platform's default locale option is a closure that its own type check rejects, so it is passed.
                'locale' => Locale::getDefault(),
                'amount_attr' => ['placeholder' => 'Workspace Default'],
                'constraints' => [RateConstraint::nonNegative()],
            ])
            ->add('color', ColorType::class, [
                'attr' => [
                    'data-controller' => 'color-picker',
                    'data-color-picker-default-value' => Project::DEFAULT_COLOR,
                ],
            ])
        ;

        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->storeRate(...));
    }

    /**
     * The rate is in the currency of the client that was submitted, which can differ from the one the
     * form was built with, so it is read again in that currency. More digits than that currency has
     * (a fraction of a yen) is a validation error, never a rounding.
     */
    private function storeRate(FormEvent $event): void
    {
        $form = $event->getForm();
        $project = $event->getData();
        $rate = $form->get('rate')->getData();

        if (! $project instanceof Project || ! $form->isValid()) {
            return;
        }

        if (! $rate instanceof Money) {
            $project->setRate(rate: null);

            return;
        }

        try {
            $project->setRate(Money::of($rate->getAmount(), $project->getCurrency(), RoundingMode::Unnecessary));
        } catch (InvalidArgumentException) {
            $form->get('rate')->addError(new FormError(sprintf('A rate in %s cannot have this many decimals.', $project->getCurrency())));
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Project::class,
        ]);
    }
}
