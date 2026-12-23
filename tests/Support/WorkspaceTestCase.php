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

namespace App\Tests\Support;

use App\Domain\Workspace\WorkspaceSetup;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\Test\Traits\InteractsWithTenantsTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base class for tests that need a tenant-enabled application.
 *
 * Every page, Live Component and API call in SolidTrack runs inside a workspace, so a test
 * has to build one, add a member to it and log in with the workspace selected in the session
 * (the way the platform's session tenant resolver reads it). Fixtures belonging to a workspace
 * are persisted with {@see self::inWorkspace()}, which makes it the current tenant for the
 * duration of the callback.
 */
abstract class WorkspaceTestCase extends WebTestCase
{
    use InteractsWithTenantsTrait;
    use AssertsTenantIsolation;

    /**
     * The workspace each created member belongs to, keyed by user id.
     *
     * @var array<string, Tenant>
     */
    private array $memberships = [];

    private int $sequence = 0;

    protected function entityManager(): EntityManagerInterface
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        \assert($em instanceof EntityManagerInterface);

        return $em;
    }

    protected function createWorkspace(string $name = 'Test Workspace'): Tenant
    {
        $em = $this->entityManager();

        // The platform's tenant filter inlines the binary workspace id into SQL, and PDO's SQLite
        // quoting cuts a value at its first NUL byte. A workspace id containing one (roughly one
        // in twenty-five) would silently match nothing, so such ids are discarded here to keep the
        // suite deterministic. This is a platform issue, not something tests should depend on.
        do {
            $workspace = $this->createTenant($name);
            $em->persist($workspace);
            $em->flush();

            $usable = ! str_contains($workspace->getId()->toBinary(), "\0");
            if (! $usable) {
                $em->remove($workspace);
                $em->flush();
            }
        } while (! $usable);

        $this->withoutTenantScope(function () use ($workspace, $em): void {
            $setup = static::getContainer()->get(WorkspaceSetup::class);
            \assert($setup instanceof WorkspaceSetup);
            $setup->ensureSettings($workspace);
            $em->flush();
        });

        return $workspace;
    }

    /**
     * Creates an enabled, verified user and makes them a member of the workspace.
     *
     * `$role` is the Symfony security role the member signs in with (for example ROLE_USER or
     * ROLE_ADMIN); `$workspaceRole` is their role in the workspace (owner, admin, manager or member).
     * The member gets a profile with the defaults.
     */
    protected function createMember(Tenant $workspace, string $role = 'ROLE_USER', string $workspaceRole = 'member'): User
    {
        ++$this->sequence;

        $user = new User();
        $user->setEmail(sprintf('member%d-%s@example.test', $this->sequence, bin2hex(random_bytes(3))))
            ->setEnabled(true)
            ->setVerified(true)
            ->setRoles([$role]);
        $user->setPassword('hashed');

        $em = $this->entityManager();
        $em->persist($user);
        $membership = new UserTenant($user, $workspace, $workspaceRole);
        $em->persist($membership);
        $em->flush();

        $this->withoutTenantScope(function () use ($membership, $em): void {
            $setup = static::getContainer()->get(WorkspaceSetup::class);
            \assert($setup instanceof WorkspaceSetup);
            $setup->ensureProfile($membership);
            $em->flush();
        });

        $this->memberships[(string) $user->getId()] = $workspace;

        return $user;
    }

    /**
     * Logs the member in with their workspace selected in the session.
     */
    protected function loginAs(KernelBrowser $browser, User $member): void
    {
        $workspace = $this->memberships[(string) $member->getId()] ?? throw new LogicException('Create the member with createMember() before logging in.');

        $browser->loginUser($member);

        $session = $browser->getSession() ?? throw new LogicException('The test client has no session.');
        $session->set($this->tenantSessionKey(), $workspace->getId()->toBase58());
        $session->save();
    }

    /**
     * Runs the callback with the workspace as the current tenant, so entities persisted inside
     * it are stamped with the workspace id.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    protected function inWorkspace(Tenant $workspace, callable $callback): mixed
    {
        $context = static::getContainer()->get(TenantContext::class);
        \assert($context instanceof TenantContext);

        $context->push($workspace);

        try {
            return $callback();
        } finally {
            $context->pop();
        }
    }

    /**
     * Makes the workspace the current tenant for the rest of the test, for tests that call services
     * directly instead of going through a request. The context goes away with the kernel.
     */
    protected function enterWorkspace(Tenant $workspace): void
    {
        $context = static::getContainer()->get(TenantContext::class);
        \assert($context instanceof TenantContext);

        $context->push($workspace);
    }

    /**
     * Runs the callback with no workspace in scope, so data for any workspace can be written
     * whatever the test has entered.
     */
    private function withoutTenantScope(callable $callback): void
    {
        $context = static::getContainer()->get(TenantContext::class);
        \assert($context instanceof TenantContext);

        $context->push(null);

        try {
            $callback();
        } finally {
            $context->pop();
        }
    }

    private function tenantSessionKey(): string
    {
        $key = static::getContainer()->getParameter('solidworx_platform.multi_tenancy.session_key');
        \assert(is_string($key));

        return $key;
    }
}
