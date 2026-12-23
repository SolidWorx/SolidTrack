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

namespace App\Tests\Controller;

use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Nothing in the app is reachable without signing in; the login page itself is.
 */
#[CoversNothing]
final class AnonymousAccessTest extends WorkspaceTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function protectedRoutes(): iterable
    {
        yield 'home' => ['GET', '/'];
        yield 'dashboard' => ['GET', '/dashboard'];
        yield 'reports' => ['GET', '/reports'];
        yield 'clients' => ['GET', '/clients/'];
        yield 'new client' => ['GET', '/clients/new'];
        yield 'edit client' => ['GET', '/clients/01J0000000000000000000000A/edit'];
        yield 'delete client' => ['POST', '/clients/01J0000000000000000000000A/delete'];
        yield 'archive client' => ['POST', '/clients/01J0000000000000000000000A/archive'];
        yield 'restore client' => ['POST', '/clients/01J0000000000000000000000A/restore'];
        yield 'projects' => ['GET', '/projects/'];
        yield 'new project' => ['GET', '/projects/new'];
        yield 'show project' => ['GET', '/projects/01J0000000000000000000000A'];
        yield 'edit project' => ['GET', '/projects/01J0000000000000000000000A/edit'];
        yield 'delete project' => ['POST', '/projects/01J0000000000000000000000A/delete'];
        yield 'archive project' => ['POST', '/projects/01J0000000000000000000000A/archive'];
        yield 'restore project' => ['POST', '/projects/01J0000000000000000000000A/restore'];
        yield 'tags' => ['GET', '/tags/'];
        yield 'new tag' => ['GET', '/tags/new'];
        yield 'edit tag' => ['GET', '/tags/01J0000000000000000000000A/edit'];
        yield 'delete tag' => ['POST', '/tags/01J0000000000000000000000A/delete'];
        yield 'archive tag' => ['POST', '/tags/01J0000000000000000000000A/archive'];
        yield 'restore tag' => ['POST', '/tags/01J0000000000000000000000A/restore'];
        yield 'entity autocomplete' => ['GET', '/autocomplete/anything'];
        yield 'live component action' => ['POST', '/_components/UserActivity/removeItem'];
        yield 'profile' => ['GET', '/profile'];
        yield 'workspace selection' => ['GET', '/tenant/select'];
    }

    #[DataProvider('protectedRoutes')]
    public function testAnonymousVisitorIsSentToTheLoginPage(string $method, string $url): void
    {
        $browser = static::createClient();
        $browser->request($method, $url);

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testTheLoginPageIsPublic(): void
    {
        $browser = static::createClient();
        $browser->request('GET', '/login');

        self::assertResponseIsSuccessful();
    }

    public function testAMemberWhoSignedInIsNotSentToTheLoginPage(): void
    {
        $browser = static::createClient();
        $this->loginAs($browser, $this->createMember($this->createWorkspace()));

        $browser->request('GET', '/clients/');

        self::assertResponseIsSuccessful();
    }
}
