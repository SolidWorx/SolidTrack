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

use App\Domain\Archive\ArchiveException;
use App\Domain\Archive\ArchiveService;
use App\Domain\Project\ProjectCreator;
use App\Domain\Report\ReportQuery;
use App\Entity\Project;
use App\Entity\User;
use App\Form\ProjectType;
use App\Repository\ProjectRepository;
use App\Repository\TimeEntryRepository;
use App\Security\ProjectVoter;
use App\Time\Duration;
use LogicException;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/projects')]
final class ProjectController extends BaseController
{
    public function __construct(
        private readonly ArchiveService $archiveService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: '/', name: 'app_project_index', methods: ['GET'])]
    #[IsGranted(attribute: ProjectVoter::VIEW)]
    public function index(): Response
    {
        return $this->render('project/index.html.twig');
    }

    #[Route(path: '/new', name: 'app_project_new', methods: ['GET', 'POST'])]
    #[IsGranted(attribute: ProjectVoter::CREATE)]
    public function new(Request $request, ProjectCreator $projectCreator): Response
    {
        $project = new Project();
        $form = $this->createForm(ProjectType::class, $project);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $projectCreator->create($project);
            $this->addFlash('success', 'Project added successfully');

            return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/new.html.twig', [
            'project' => $project,
            'form' => $form,
        ]);
    }

    #[Route(path: '/{id}', name: 'app_project_show', methods: ['GET'])]
    #[IsGranted(attribute: ProjectVoter::VIEW, subject: 'project')]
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
    #[IsGranted(attribute: ProjectVoter::EDIT, subject: 'project')]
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

    #[Route(path: '/{id}/archive', name: 'app_project_archive', methods: ['POST'])]
    #[IsGranted(attribute: ProjectVoter::ARCHIVE, subject: 'project')]
    public function archive(Request $request, Project $project): RedirectResponse
    {
        if ($this->isCsrfTokenValid('archive' . $project->getId(), $request->getPayload()->getString('_token'))) {
            $this->archiveService->archiveProject($project);
            $this->addFlash('success', $this->translator->trans('%name% was archived.', ['%name%' => (string) $project]));
        }

        return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/{id}/restore', name: 'app_project_restore', methods: ['POST'])]
    #[IsGranted(attribute: ProjectVoter::ARCHIVE, subject: 'project')]
    public function restore(Request $request, Project $project): RedirectResponse
    {
        if ($this->isCsrfTokenValid('restore' . $project->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $this->archiveService->restoreProject($project);
                $this->addFlash('success', $this->translator->trans('%name% was restored.', ['%name%' => (string) $project]));
            } catch (ArchiveException) {
                $this->addFlash('danger', $this->translator->trans('Restore the client of %name% first.', ['%name%' => (string) $project]));
            }
        }

        return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/{id}/delete', name: 'app_project_delete', methods: ['POST'])]
    #[IsGranted(attribute: ProjectVoter::DELETE, subject: 'project')]
    public function delete(Request $request, Project $project): RedirectResponse
    {
        if ($this->isCsrfTokenValid('delete' . $project->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $this->archiveService->deleteProject($project);
            } catch (ArchiveException) {
                $this->addFlash('danger', $this->translator->trans('%name% has time entries, so it cannot be deleted. Archive it instead.', ['%name%' => (string) $project]));
            }
        }

        return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
    }
}
