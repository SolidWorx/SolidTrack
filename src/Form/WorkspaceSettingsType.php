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
use App\Enum\EntryMode;
use App\Enum\OverlapPolicy;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The workspace settings page. The time entry policies, rounding and locking are saved here but
 * not enforced yet.
 *
 * @extends AbstractType<WorkspaceSettings>
 */
final class WorkspaceSettingsType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $settings = $builder->getData();
        $currency = $settings instanceof WorkspaceSettings ? $settings->getCurrency() : WorkspaceSettings::DEFAULT_CURRENCY;

        $builder->add('name', TextType::class, [
            'label' => 'Workspace name',
            'mapped' => false,
            'data' => $options['workspace_name'],
            'constraints' => [new NotBlank(), new Length(max: 255)],
        ]);

        WorkspaceRegionalFields::add($builder);

        $builder
            ->add('entryMode', EnumType::class, [
                'label' => 'Entry mode',
                'class' => EntryMode::class,
                'choice_label' => static fn (EntryMode $mode): string => match ($mode) {
                    EntryMode::TimerAndRange => 'Timer and time range',
                    EntryMode::DurationOnly => 'Duration only',
                },
            ])
            ->add('defaultTasks', TextareaType::class, [
                'label' => 'Default tasks',
                'required' => false,
                'help' => 'One task name per line. New projects start with these tasks.',
                'attr' => ['rows' => 4],
            ])
            ->add('defaultBillable', CheckboxType::class, ['label' => 'New entries are billable', 'required' => false])
            ->add('membersSeeOwnAmounts', CheckboxType::class, ['label' => 'Members can see amounts on their own entries', 'required' => false])
            ->add('managersSeeRates', CheckboxType::class, ['label' => 'Managers can see rates on the projects they manage', 'required' => false])
            ->add('membersCreateTags', CheckboxType::class, ['label' => 'Members can create tags', 'required' => false])
            ->add('managersHandOff', CheckboxType::class, ['label' => 'Managers can hand off to SolidInvoice', 'required' => false])
            ->add('policyRequireProject', CheckboxType::class, ['label' => 'Require a project', 'required' => false])
            ->add('policyRequireTask', CheckboxType::class, ['label' => 'Require a task', 'required' => false])
            ->add('policyRequireDescription', CheckboxType::class, ['label' => 'Require a description', 'required' => false])
            ->add('policyRequireTag', CheckboxType::class, ['label' => 'Require a tag', 'required' => false])
            ->add('policyOverlap', EnumType::class, [
                'label' => 'Overlapping entries',
                'class' => OverlapPolicy::class,
                'choice_label' => static fn (OverlapPolicy $policy): string => ucfirst($policy->value),
            ])
            ->add('policyFutureDays', IntegerType::class, ['label' => 'Days ahead entries may be logged', 'required' => false])
            ->add('policyMinSeconds', DurationType::class, ['label' => 'Shortest entry', 'help' => 'h:mm'])
            ->add('policyMaxDailySeconds', DurationType::class, ['label' => 'Longest total per day', 'help' => 'h:mm'])
            ->add('timerMaxSeconds', DurationType::class, ['label' => 'Longest running timer', 'help' => 'h:mm', 'nullable' => true, 'required' => false])
            ->add('defaultRateMinor', MoneyType::class, [
                'label' => 'Default hourly rate',
                'required' => false,
                'currency' => $currency,
                'divisor' => 100,
                'input' => 'integer',
                'help' => 'The rate used when neither the member, the project nor the client sets one.',
            ])
            ->add('rounding', RoundingPolicyType::class, ['label' => false])
            ->add('lockDate', DateType::class, [
                'label' => 'Lock entries up to',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('autoLockAfterDays', IntegerType::class, ['label' => 'Lock automatically after (days)', 'required' => false]);

        $builder->get('defaultTasks')->addModelTransformer(new CallbackTransformer(
            static fn (mixed $names): string => is_array($names) ? implode("\n", array_map(static fn (mixed $name): string => is_string($name) ? $name : '', $names)) : '',
            static fn (?string $text): array => $text === null ? [] : array_values(array_filter(array_map(trim(...), explode("\n", str_replace("\r", '', $text))), static fn (string $line): bool => $line !== '')),
        ));
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => WorkspaceSettings::class, 'workspace_name' => '']);
        $resolver->setAllowedTypes('workspace_name', 'string');
    }
}
