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

use App\Entity\Client;
use App\Entity\Project;
use App\Repository\ClientRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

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
            ->add('hourlyRate', options: ['attr' => ['placeholder' => 'Workspace Default']])
            ->add('color', ColorType::class, [
                'attr' => [
                    'data-controller' => 'color-picker',
                    'data-color-picker-default-value' => Project::DEFAULT_COLOR,
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Project::class,
        ]);
    }
}
