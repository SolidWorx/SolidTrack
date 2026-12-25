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
use App\Domain\Workspace\WorkspaceContext;
use App\Entity\Client;
use App\Form\ClientType;
use App\Repository\ClientRepository;
use App\Security\ClientVoter;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/clients')]
final class ClientController extends BaseController
{
    public function __construct(
        private readonly ArchiveService $archiveService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: '/', name: 'app_client_index', methods: ['GET'])]
    #[IsGranted(attribute: ClientVoter::VIEW)]
    public function index(): Response
    {
        return $this->render('client/index.html.twig');
    }

    #[Route(path: '/new', name: 'app_client_new', methods: ['GET', 'POST'])]
    #[IsGranted(attribute: ClientVoter::CREATE)]
    public function new(Request $request, ClientRepository $clientRepository, WorkspaceContext $workspace): Response
    {
        $client = new Client();
        $client->setCurrency($workspace->settings()?->getCurrency() ?? $client->getCurrency());
        $form = $this->createForm(ClientType::class, $client);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $clientRepository->save($client);

            return $this->redirectToRoute('app_client_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('client/new.html.twig', [
            'client' => $client,
            'form' => $form,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_client_edit', methods: ['GET', 'POST'])]
    #[IsGranted(attribute: ClientVoter::EDIT, subject: 'client')]
    public function edit(Request $request, Client $client, ClientRepository $clientRepository): Response
    {
        $form = $this->createForm(ClientType::class, $client);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $clientRepository->save($client);

            return $this->redirectToRoute('app_client_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('client/edit.html.twig', [
            'client' => $client,
            'form' => $form,
        ]);
    }

    #[Route(path: '/{id}/archive', name: 'app_client_archive', methods: ['POST'])]
    #[IsGranted(attribute: ClientVoter::ARCHIVE, subject: 'client')]
    public function archive(Request $request, Client $client): RedirectResponse
    {
        if ($this->isCsrfTokenValid('archive' . $client->getId(), $request->getPayload()->getString('_token'))) {
            $this->archiveService->archiveClient($client);
            $this->addFlash('success', $this->translator->trans('%name% was archived.', ['%name%' => (string) $client]));
        }

        return $this->redirectToRoute('app_client_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/{id}/restore', name: 'app_client_restore', methods: ['POST'])]
    #[IsGranted(attribute: ClientVoter::ARCHIVE, subject: 'client')]
    public function restore(Request $request, Client $client): RedirectResponse
    {
        if ($this->isCsrfTokenValid('restore' . $client->getId(), $request->getPayload()->getString('_token'))) {
            $this->archiveService->restoreClient($client);
            $this->addFlash('success', $this->translator->trans('%name% was restored.', ['%name%' => (string) $client]));
        }

        return $this->redirectToRoute('app_client_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/{id}/delete', name: 'app_client_delete', methods: ['POST'])]
    #[IsGranted(attribute: ClientVoter::DELETE, subject: 'client')]
    public function delete(Request $request, Client $client): RedirectResponse
    {
        if ($this->isCsrfTokenValid('delete' . $client->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $this->archiveService->deleteClient($client);
            } catch (ArchiveException) {
                $this->addFlash('danger', $this->translator->trans('%name% has time entries, so it cannot be deleted. Archive it instead.', ['%name%' => (string) $client]));
            }
        }

        return $this->redirectToRoute('app_client_index', [], Response::HTTP_SEE_OTHER);
    }
}
