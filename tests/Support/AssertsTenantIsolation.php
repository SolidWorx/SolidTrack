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

use Closure;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Assertions that data created in one workspace is unreachable from another.
 *
 * Meant to be used on {@see WorkspaceTestCase}: it signs the given browser in as a member of a
 * brand new workspace and then probes the URL that belongs to the original one.
 */
trait AssertsTenantIsolation
{
    /**
     * Asserts that a member of a different workspace cannot read the URL.
     *
     * The page may answer 403/404, or render without the data: pass a string that only the
     * original workspace's data contains (such as a client name) to accept the second case.
     */
    protected function assertNotVisibleFromOtherWorkspace(KernelBrowser $browser, string $url, ?string $secret = null): void
    {
        $this->loginAsOutsider($browser);
        $browser->request('GET', $url);

        $status = $browser->getResponse()
            ->getStatusCode();

        if (\in_array($status, [403, 404], true)) {
            self::assertContains($status, [403, 404]);

            return;
        }

        self::assertTrue(
            $status >= 200 && $status < 300 && $secret !== null,
            sprintf('GET %s answered %d for a member of another workspace; expected 403/404, or a page without the data.', $url, $status),
        );
        self::assertStringNotContainsString(
            $secret,
            (string) $browser->getResponse()
                ->getContent(),
            sprintf('GET %s leaked data from another workspace.', $url),
        );
    }

    /**
     * Asserts that a member of a different workspace cannot change data through the request.
     *
     * The request must be refused with 403/404. Pass a callback to assert that the stored data
     * is untouched (it runs after the request and should use its own assertions).
     *
     * @param array<string, mixed> $parameters
     * @param ?Closure(): void $assertUnchanged
     */
    protected function assertNotWritableFromOtherWorkspace(
        KernelBrowser $browser,
        string $method,
        string $url,
        array $parameters = [],
        ?Closure $assertUnchanged = null,
    ): void {
        $this->loginAsOutsider($browser);
        $browser->request($method, $url, $parameters);

        $status = $browser->getResponse()
            ->getStatusCode();

        self::assertContains(
            $status,
            [403, 404],
            sprintf('%s %s answered %d for a member of another workspace; expected 403 or 404.', $method, $url, $status),
        );

        if ($assertUnchanged instanceof Closure) {
            $this->entityManager()
                ->clear();
            $assertUnchanged();
        }
    }

    private function loginAsOutsider(KernelBrowser $browser): void
    {
        $browser->getCookieJar()
            ->clear();

        $outsider = $this->createMember($this->createWorkspace('Other Workspace'));
        $this->loginAs($browser, $outsider);
    }
}
