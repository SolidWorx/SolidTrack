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

namespace App\Controller;

use App\Domain\Report\ReportQuery;
use App\Entity\Project;
use App\Entity\User;
use App\Form\ProjectType;
use App\Repository\ProjectRepository;
use App\Repository\TimeEntryRepository;
use App\Time\Duration;
use LogicException;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/projects')]
final class ProjectController extends BaseController
{
    #[Route(path: '/', name: 'app_project_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('project/index.html.twig');
    }

    #[Route(path: '/new', name: 'app_project_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ProjectRepository $projectRepository): Response
    {
        $project = new Project();
        $form = $this->createForm(ProjectType::class, $project);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $projectRepository->save($project);
            $this->addFlash('success', 'Project added successfully');

            return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/new.html.twig', [
            'project' => $project,
            'form' => $form,
        ]);
    }

    #[Route(path: '/{id}', name: 'app_project_show', methods: ['GET'])]
    public function show(Project $project, TimeEntryRepository $timeEntryRepository, ReportQuery $reportQuery): Response
    {
        $user = $this->getUser();
        if (! $user instanceof User) {
            throw new LogicException('Viewing a project requires an authenticated User.');
        }

        $summary = $reportQuery->usageForProject($user, $project);
        $nonBillable = Duration::fromHours(
            max(0.0, $summary->totalDuration->totalHours - $summary->billableDuration->totalHours),
        );

        return $this->render('project/show.html.twig', [
            'project' => $project,
            'summary' => $summary,
            'nonBillable' => $nonBillable,
            'entryCount' => $timeEntryRepository->countCompletedForProjectAndUser($user, $project),
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_project_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Project $project, ProjectRepository $projectRepository): Response
    {
        $form = $this->createForm(ProjectType::class, $project);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $projectRepository->save($project);

            return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/edit.html.twig', [
            'project' => $project,
            'form' => $form,
        ]);
    }

    #[Route(path: '/{id}/delete', name: 'app_project_delete', methods: ['POST'])]
    public function delete(Request $request, Project $project, ProjectRepository $projectRepository): RedirectResponse
    {
        if ($this->isCsrfTokenValid('delete' . $project->getId(), $request->getPayload()->getString('_token'))) {
            $projectRepository->remove($project);
        }

        return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
    }
}
