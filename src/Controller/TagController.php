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
use App\Domain\Archive\ItemUsage;
use App\Entity\Tag;
use App\Form\TagType;
use App\Repository\TagRepository;
use App\Security\TagVoter;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/tags')]
final class TagController extends BaseController
{
    public function __construct(
        private readonly ArchiveService $archiveService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: '/', name: 'app_tag_index', methods: ['GET'])]
    #[IsGranted(attribute: TagVoter::VIEW)]
    public function index(Request $request, TagRepository $tagRepository): Response
    {
        $showArchived = $request->query->getBoolean('archived');
        $tags = $tagRepository->listing($showArchived);
        $counted = $this->archiveService->usageByTag();

        $usage = [];
        foreach ($tags as $tag) {
            $usage[(string) $tag->getId()] = $counted[(string) $tag->getId()] ?? new ItemUsage();
        }

        return $this->render('tag/index.html.twig', [
            'tags' => $tags,
            'usage' => $usage,
            'showArchived' => $showArchived,
        ]);
    }

    #[Route(path: '/new', name: 'app_tag_new', methods: ['GET', 'POST'])]
    #[IsGranted(attribute: TagVoter::CREATE)]
    public function new(Request $request, TagRepository $tagRepository): Response
    {
        $tag = new Tag();
        $form = $this->createForm(TagType::class, $tag);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $tagRepository->save($tag);
            $this->addFlash('success', 'Tag added successfully');

            return $this->redirectToRoute('app_tag_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('tag/new.html.twig', [
            'tag' => $tag,
            'form' => $form,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_tag_edit', methods: ['GET', 'POST'])]
    #[IsGranted(attribute: TagVoter::EDIT, subject: 'tag')]
    public function edit(Request $request, Tag $tag, TagRepository $tagRepository): Response
    {
        $form = $this->createForm(TagType::class, $tag);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $tagRepository->save($tag);
            $this->addFlash('success', 'Tag updated successfully');

            return $this->redirectToRoute('app_tag_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('tag/edit.html.twig', [
            'tag' => $tag,
            'form' => $form,
        ]);
    }

    #[Route(path: '/{id}/archive', name: 'app_tag_archive', methods: ['POST'])]
    #[IsGranted(attribute: TagVoter::ARCHIVE, subject: 'tag')]
    public function archive(Request $request, Tag $tag): RedirectResponse
    {
        if ($this->isCsrfTokenValid('archive' . $tag->getId(), $request->getPayload()->getString('_token'))) {
            $this->archiveService->archiveTag($tag);
            $this->addFlash('success', $this->translator->trans('%name% was archived.', ['%name%' => (string) $tag]));
        }

        return $this->redirectToRoute('app_tag_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/{id}/restore', name: 'app_tag_restore', methods: ['POST'])]
    #[IsGranted(attribute: TagVoter::ARCHIVE, subject: 'tag')]
    public function restore(Request $request, Tag $tag): RedirectResponse
    {
        if ($this->isCsrfTokenValid('restore' . $tag->getId(), $request->getPayload()->getString('_token'))) {
            $this->archiveService->restoreTag($tag);
            $this->addFlash('success', $this->translator->trans('%name% was restored.', ['%name%' => (string) $tag]));
        }

        return $this->redirectToRoute('app_tag_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/{id}/delete', name: 'app_tag_delete', methods: ['POST'])]
    #[IsGranted(attribute: TagVoter::DELETE, subject: 'tag')]
    public function delete(Request $request, Tag $tag): RedirectResponse
    {
        if ($this->isCsrfTokenValid('delete' . $tag->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $this->archiveService->deleteTag($tag);
            } catch (ArchiveException) {
                $this->addFlash('danger', $this->translator->trans('%name% has time entries, so it cannot be deleted. Archive it instead.', ['%name%' => (string) $tag]));
            }
        }

        return $this->redirectToRoute('app_tag_index', [], Response::HTTP_SEE_OTHER);
    }
}
