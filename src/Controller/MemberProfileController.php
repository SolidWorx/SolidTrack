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

use App\Domain\Workspace\WorkspaceContext;
use App\Entity\MemberProfile;
use App\Form\MemberProfileType;
use App\Repository\MemberProfileRepository;
use App\Security\WorkspaceVoter;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The members page: the platform's members table (roles, invitations, deactivation) with SolidTrack's
 * columns, and the profile of each member: capacity, working days, rate and dates.
 */
#[Route(path: '/settings/members')]
#[IsGranted(attribute: WorkspaceVoter::MANAGE_MEMBERS)]
final class MemberProfileController extends BaseController
{
    #[Route(path: '', name: 'app_member_profile_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('settings/members.html.twig');
    }

    #[Route(path: '/{id}', name: 'app_member_profile_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, MemberProfile $profile, MemberProfileRepository $profiles, WorkspaceContext $workspace): Response
    {
        $form = $this->createForm(MemberProfileType::class, $profile, [
            'currency' => $workspace->settings()?->getCurrency() ?? 'USD',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $profiles->save($profile);
            $this->addFlash('success', 'Member profile saved.');

            return $this->redirectToRoute('app_member_profile_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('settings/member_edit.html.twig', [
            'form' => $form,
            'profile' => $profile,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
