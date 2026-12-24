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
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * For components using {@see \Symfony\UX\LiveComponent\ComponentWithFormTrait}.
 *
 * Shows the rules a change broke as errors on the component's form, next to the field they are
 * about, and answers the request the way a failed form submission does, so Live re-renders the form
 * with them.
 */
trait ShowsEntryViolations
{
    private function showViolations(EntryRejected $rejected, TranslatorInterface $translator): never
    {
        $form = $this->getForm();
        foreach ($rejected->errors() as $violation) {
            $message = $violation->trans($translator);
            $target = $violation->field !== null && $form->has($violation->field) ? $form->get($violation->field) : $form;
            $target->addError(new FormError($message, $violation->message, $violation->parameters));
        }

        // The view was built when the form was submitted; build it again with the new errors.
        $this->formView = null;

        throw new UnprocessableEntityHttpException($rejected->getMessage(), $rejected);
    }
}
