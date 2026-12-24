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

use App\Entity\Project;
use App\Form\InlineRateType;
use App\Repository\ProjectRepository;
use App\Security\ProjectVoter;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * @see \App\Tests\Twig\Components\InlineRateEditTest
 */
#[AsLiveComponent]
final class InlineRateEdit extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public Project $project;

    #[LiveProp(writable: true)]
    public bool $editing = false;

    #[LiveProp(writable: true)]
    public string $rate = '';

    /**
     * @var list<string>
     */
    #[LiveProp]
    public array $formErrors = [];

    public function __construct(
        private readonly ProjectRepository $projectRepository,
    ) {
    }

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->rate = $this->currentAmount();
    }

    /**
     * The step of the amount input: one minor unit of the project's currency.
     */
    public function getStep(): string
    {
        $digits = $this->project->getCurrency()->getMinorDigits();

        return $digits === 0 ? '1' : '0.' . str_repeat('0', $digits - 1) . '1';
    }

    #[LiveAction]
    public function startEdit(): void
    {
        $this->denyAccessUnlessGranted(ProjectVoter::EDIT, $this->project);

        $this->editing = true;
        $this->formErrors = [];
    }

    #[LiveAction]
    public function save(): void
    {
        $this->denyAccessUnlessGranted(ProjectVoter::EDIT, $this->project);

        $form = $this->createForm(InlineRateType::class, data: null, options: ['currency' => $this->project->getCurrency()]);
        $form->submit(['rate' => ['amount' => $this->rate]]);

        if (! $form->isValid()) {
            $this->formErrors = array_values(array_map(
                static fn (FormError $e): string => $e->getMessage(),
                iterator_to_array($form->getErrors(deep: true)),
            ));

            return;
        }

        /** @var array{rate: Money|null} $data */
        $data = $form->getData();
        $this->project->setRate($data['rate']);
        $this->projectRepository->save($this->project);

        $this->rate = $this->currentAmount();
        $this->editing = false;
        $this->formErrors = [];
    }

    #[LiveAction]
    public function cancel(): void
    {
        $this->denyAccessUnlessGranted(ProjectVoter::EDIT, $this->project);

        $this->rate = $this->currentAmount();
        $this->editing = false;
        $this->formErrors = [];
    }

    private function currentAmount(): string
    {
        return $this->project->getRate()?->getAmount() ?? '';
    }
}
