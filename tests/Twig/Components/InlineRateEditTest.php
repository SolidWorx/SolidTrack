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

namespace App\Tests\Twig\Components;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\User;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Components\InlineRateEdit;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

#[CoversClass(InlineRateEdit::class)]
final class InlineRateEditTest extends WorkspaceTestCase
{
    use InteractsWithLiveComponents;

    private EntityManagerInterface $em;

    private User $user;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $browser = static::createClient();
        $this->em = $this->entityManager();
        $this->workspace = $this->createWorkspace();
        $this->user = $this->createMember($this->workspace, workspaceRole: 'owner');

        // The live component test client is the same browser, so the workspace selected here
        // is the one its requests run in.
        $this->loginAs($browser, $this->user);
    }

    private function makeProject(?string $rate = null, string $currency = 'USD'): Project
    {
        $project = new Project();
        $this->inWorkspace($this->workspace, function () use ($rate, $currency, $project): void {
            $client = new Client();
            $client->setName('Acme ' . $currency . ' ' . $rate)
                ->setCurrency($currency);
            $this->em->persist($client);

            $project->setName('Test Project');
            $project->setClient($client);
            if ($rate !== null) {
                $project->setRate(Money::of($rate, $project->getCurrency()));
            }
            $this->em->persist($project);
            $this->em->flush();
        });

        return $project;
    }

    public function testRendersFormattedRateInReadMode(): void
    {
        $project = $this->makeProject('75', 'USD');

        $component = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user);

        $html = $component->render()
            ->toString();

        self::assertStringContainsString('$75.00', $html);
        self::assertStringContainsString('/ hour', $html);
        self::assertStringNotContainsString('<input', $html);
    }

    public function testRendersNoRateMessageWhenRateIsNull(): void
    {
        $project = $this->makeProject(null);

        $component = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user);

        $html = $component->render()
            ->toString();

        self::assertStringContainsString('No rate set', $html);
        self::assertStringNotContainsString('<input', $html);
    }

    public function testStartEditSwitchesToEditMode(): void
    {
        $project = $this->makeProject('50');

        $component = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user);

        $html = $component->call('startEdit')
            ->render()
            ->toString();

        self::assertStringContainsString('<input', $html);
        self::assertStringContainsString('value="50.00"', $html);
    }

    public function testSaveValidRatePersistsAndReturnsToReadMode(): void
    {
        $project = $this->makeProject('50');

        $component = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user);

        $html = $component
            ->call('startEdit')
            ->set('rate', '120')
            ->call('save')
            ->render()
            ->toString();

        self::assertStringContainsString('$120.00', $html);
        self::assertStringNotContainsString('<input', $html);

        $this->em->clear();
        $refreshed = $this->em->find(Project::class, $project->getId());
        self::assertNotNull($refreshed);
        self::assertSame(12000, $refreshed->getRateMinor());
    }

    public function testSaveZeroRateIsValidAndPersists(): void
    {
        $project = $this->makeProject('50');

        $component = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user);

        $html = $component
            ->call('startEdit')
            ->set('rate', '0')
            ->call('save')
            ->render()
            ->toString();

        self::assertStringContainsString('$0.00', $html);
        self::assertStringNotContainsString('<input', $html);

        $this->em->clear();
        $refreshed = $this->em->find(Project::class, $project->getId());
        self::assertSame(0, $refreshed?->getRateMinor());
    }

    public function testSaveEmptyRateClearsToNull(): void
    {
        $project = $this->makeProject('50');

        $component = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user);

        $html = $component
            ->call('startEdit')
            ->set('rate', '')
            ->call('save')
            ->render()
            ->toString();

        self::assertStringContainsString('No rate set', $html);
        self::assertStringNotContainsString('<input', $html);

        $this->em->clear();
        $refreshed = $this->em->find(Project::class, $project->getId());
        self::assertNotNull($refreshed);
        self::assertNull($refreshed->getRateMinor());
    }

    public function testSaveInvalidRateShowsErrorAndDoesNotPersist(): void
    {
        $project = $this->makeProject('50');

        $component = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user);

        $html = $component
            ->call('startEdit')
            ->set('rate', '-10')
            ->call('save')
            ->render()
            ->toString();

        self::assertStringContainsString('<input', $html);
        self::assertStringContainsString('Rate must be 0 or greater', $html);

        $this->em->clear();
        $refreshed = $this->em->find(Project::class, $project->getId());
        self::assertNotNull($refreshed);
        self::assertSame(5000, $refreshed->getRateMinor());
    }

    public function testCancelRevertsRateAndReturnsToReadMode(): void
    {
        $project = $this->makeProject('50');

        $component = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user);

        $html = $component
            ->call('startEdit')
            ->set('rate', '999')
            ->call('cancel')
            ->render()
            ->toString();

        self::assertStringContainsString('$50.00', $html);
        self::assertStringNotContainsString('<input', $html);

        $this->em->clear();
        $refreshed = $this->em->find(Project::class, $project->getId());
        self::assertNotNull($refreshed);
        self::assertSame(5000, $refreshed->getRateMinor());
    }

    public function testSaveRateWithMoreDecimalsThanTheCurrencyHasIsRejected(): void
    {
        $project = $this->makeProject('50');

        $html = $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($this->user)
            ->call('startEdit')
            ->set('rate', '85.555')
            ->call('save')
            ->render()
            ->toString();

        self::assertStringContainsString('<input', $html);
        self::assertStringContainsString('invalid-feedback', $html);

        $this->em->clear();
        self::assertSame(5000, $this->em->find(Project::class, $project->getId())?->getRateMinor());
    }

    public function testRateInYenIsStoredAsWholeYen(): void
    {
        $yen = $this->makeProject('1000', 'JPY');

        $this->createLiveComponent('InlineRateEdit', ['project' => $yen])
            ->actingAs($this->user)
            ->call('startEdit')
            ->set('rate', '1250')
            ->call('save');

        $this->em->clear();
        self::assertSame(1250, $this->em->find(Project::class, $yen->getId())?->getRateMinor());
    }

    public function testRateInDinarIsStoredInThousandths(): void
    {
        $dinar = $this->makeProject('1.5', 'KWD');

        $this->createLiveComponent('InlineRateEdit', ['project' => $dinar])
            ->actingAs($this->user)
            ->call('startEdit')
            ->set('rate', '2.125')
            ->call('save');

        $this->em->clear();
        self::assertSame(2125, $this->em->find(Project::class, $dinar->getId())?->getRateMinor());
    }
}
