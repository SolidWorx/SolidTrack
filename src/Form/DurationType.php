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

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use function intdiv;
use function is_int;
use function is_string;
use function preg_match;
use function sprintf;
use function trim;

/**
 * A length of time typed as `h:mm` (or whole hours, `8`) and kept as whole seconds.
 *
 * @extends AbstractType<int|null>
 */
final class DurationType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $nullable = $options['nullable'] === true;

        $builder->addModelTransformer(new readonly class($nullable) implements DataTransformerInterface {
            public function __construct(
                private bool $nullable
            ) {
            }

            public function transform(mixed $value): string
            {
                if ($value === null || $value === '') {
                    return '';
                }

                if (! is_int($value)) {
                    return '';
                }

                $minutes = intdiv($value, 60);

                return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
            }

            public function reverseTransform(mixed $value): ?int
            {
                $value = is_string($value) ? trim($value) : '';
                if ($value === '') {
                    return $this->nullable ? null : 0;
                }

                if (preg_match('/^(\d{1,4})(?::([0-5]\d))?$/', $value, $parts) !== 1) {
                    throw new TransformationFailedException('Write the time as hours and minutes, for example 7:30.');
                }

                return ((int) $parts[1] * 60 + (int) ($parts[2] ?? 0)) * 60;
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'nullable' => false,
            'compound' => false,
            'invalid_message' => 'Write the time as hours and minutes, for example 7:30.',
            'attr' => ['placeholder' => 'h:mm', 'inputmode' => 'numeric'],
        ]);
        $resolver->setAllowedTypes('nullable', 'bool');
    }

    #[Override]
    public function getParent(): string
    {
        return TextType::class;
    }
}
