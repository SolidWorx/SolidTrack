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
use App\Domain\Workspace\WorkspaceSettingsService;
use App\Entity\WorkspaceSettings;
use App\Form\WorkspaceSettingsType;
use App\Security\WorkspaceVoter;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;
use function is_string;

#[Route(path: '/settings/workspace', name: 'app_workspace_settings', methods: ['GET', 'POST'])]
#[IsGranted(attribute: WorkspaceVoter::SETTINGS)]
final class WorkspaceSettingsController extends BaseController
{
    public function __invoke(
        Request $request,
        TenantContext $tenantContext,
        TenantRepository $tenants,
        WorkspaceContext $workspace,
        WorkspaceSettingsService $service,
    ): Response {
        $tenantId = $tenantContext->getTenantId();
        $tenant = $tenantId instanceof Ulid ? $tenants->find($tenantId) : null;
        $settings = $workspace->settings();
        if (! $tenant instanceof Tenant || ! $settings instanceof WorkspaceSettings) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(WorkspaceSettingsType::class, $settings, ['workspace_name' => $tenant->getName()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $name = $form->get('name')->getData();
            if (is_string($name)) {
                $tenant->setName($name);
            }

            $service->save($tenant, $settings);
            $this->addFlash('success', 'Workspace settings saved.');

            return $this->redirectToRoute('app_workspace_settings', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('settings/workspace.html.twig', [
            'form' => $form,
            'settings' => $settings,
            'tenant' => $tenant,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
