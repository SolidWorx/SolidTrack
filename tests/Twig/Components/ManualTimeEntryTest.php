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
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use App\Enum\OverlapPolicy;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Form\AbstractTimeEntryType;
use App\Repository\TimeEntryRepository;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Components\ManualTimeEntry;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Component\Form\FormErrorIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Covers capturing a time entry by hand, for work that was not timed live.
 *
 * Driven through the component object so the save action and its validation can be
 * exercised directly; ManualEntryModalPageTest covers the rendered side over HTTP.
 */
#[CoversClass(ManualTimeEntry::class)]
final class ManualTimeEntryTest extends WorkspaceTestCase
{
    private EntityManagerInterface $em;

    private TimeEntryRepository $repository;

    private ManualTimeEntry $component;

    private Tenant $workspace;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $this->em = $this->entityManager();
        $this->repository = $this->em->getRepository(TimeEntry::class);
        $this->workspace = $this->createWorkspace();
        $this->enterWorkspace($this->workspace);

        // addFlash() and the session-backed CSRF token manager both need a session.
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = $container->get(RequestStack::class);
        \assert($requestStack instanceof RequestStack);
        $requestStack->push($request);

        $component = $container->get(ManualTimeEntry::class);
        \assert($component instanceof ManualTimeEntry);
        $this->component = $component;
    }

    public function testSaveCapturesACompletedManualEntryForTheCurrentUser(): void
    {
        $user = $this->createMember($this->workspace);
        $project = $this->createProject('Website');
        $tag = $this->createTag('manual-test-' . bin2hex(random_bytes(4)));
        $this->em->flush();

        $this->authenticate($user);
        $this->component->returnUrl = '/dashboard';
        $this->component->formValues = $this->formValues([
            'description' => 'Refactoring the invoice parser',
            'project' => (string) $project->getId(),
            'tags' => [(string) $tag->getId()],
            'billable' => '1',
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T11:30',
        ]);

        $response = $this->component->save();
        $this->em->flush();

        self::assertSame('/dashboard', $response->getTargetUrl());

        $entries = $this->repository->findBy(['user' => $user]);
        self::assertCount(1, $entries);

        $entry = $entries[0];
        self::assertSame('Refactoring the invoice parser', $entry->getDescription());
        self::assertSame($project->getId()?->toRfc4122(), $entry->getProject()?->getId()?->toRfc4122());
        self::assertTrue($entry->isBillable());
        self::assertSame(TimeEntryStatus::COMPLETED, $entry->getStatus());
        self::assertSame(TimeEntrySource::Manual, $entry->getSource());
        self::assertSame('2026-09-01 09:00', $entry->getStartedAt()?->format('Y-m-d H:i'));
        self::assertSame('2026-09-01 11:30', $entry->getEndedAt()?->format('Y-m-d H:i'));
        self::assertSame(150.0, $entry->getDuration()?->totalMinutes);
        self::assertCount(1, $entry->getTags());
        $firstTag = $entry->getTags()
            ->first();
        self::assertInstanceOf(Tag::class, $firstTag);
        self::assertSame($tag->getName(), $firstTag->getName());
    }

    public function testSaveRejectsAnArchivedProjectAndTag(): void
    {
        $user = $this->createMember($this->workspace);
        $project = $this->createProject('Old site');
        $project->archive();
        $tag = $this->createTag('manual-archived-' . bin2hex(random_bytes(4)));
        $tag->archive(CarbonImmutable::now());
        $this->em->flush();

        $this->authenticate($user);
        $this->component->formValues = $this->formValues([
            'project' => (string) $project->getId(),
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T11:30',
        ]);

        try {
            $this->component->save();
            self::fail('An archived project must be refused.');
        } catch (UnprocessableEntityHttpException) {
            self::assertSame([], $this->repository->findBy(['user' => $user]));
        }

        $this->component->formValues = $this->formValues([
            'tags' => [(string) $tag->getId()],
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T11:30',
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->component->save();
    }

    public function testSaveGoesThroughTheWorkspacesEntryRules(): void
    {
        $user = $this->createMember($this->workspace);
        $this->workspaceSettings()
            ->setPolicyMinSeconds(3600);
        $this->em->flush();

        $this->authenticate($user);
        $this->component->formValues = $this->formValues([
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T09:30',
        ]);

        try {
            $this->component->save();
            self::fail('An entry shorter than the workspace minimum must be refused.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertSame('This workspace does not accept entries shorter than 1:00.', $exception->getMessage());
        }

        self::assertSame([], $this->repository->findBy(['user' => $user]));
        $errors = $this->component->getFormView()['endedAt']->vars['errors'];
        self::assertInstanceOf(FormErrorIterator::class, $errors);
        self::assertStringContainsString('This workspace does not accept entries shorter than 1:00.', (string) $errors);
    }

    public function testSaveIsRefusedWhenItOverlapsAndTheWorkspaceBlocksOverlaps(): void
    {
        $user = $this->createMember($this->workspace);
        $this->workspaceSettings()
            ->setPolicyOverlap(OverlapPolicy::Block);
        $this->em->flush();

        $this->authenticate($user);
        $this->component->formValues = $this->formValues([
            'description' => 'First',
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T10:00',
        ]);
        $this->component->save();

        $component = self::getContainer()->get(ManualTimeEntry::class);
        \assert($component instanceof ManualTimeEntry);
        $component->formValues = $this->formValues([
            'startedAt' => '2026-09-01T09:30',
            'endedAt' => '2026-09-01T10:30',
        ]);

        try {
            $component->save();
            self::fail('An overlapping entry must be refused.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertSame('This entry overlaps "First".', $exception->getMessage());
        }

        self::assertCount(1, $this->repository->findBy(['user' => $user]));
    }

    public function testSaveCapturesAnEntryWithoutAProjectOrDescription(): void
    {
        $user = $this->createMember($this->workspace);

        $this->authenticate($user);
        $this->component->formValues = $this->formValues([
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T09:45',
        ]);

        $this->component->save();
        $this->em->flush();

        $entries = $this->repository->findBy(['user' => $user]);
        self::assertCount(1, $entries);
        self::assertNull($entries[0]->getProject());
        self::assertFalse($entries[0]->isBillable());
    }

    public function testSaveRejectsAnEndBeforeTheStart(): void
    {
        $user = $this->createMember($this->workspace);

        $this->authenticate($user);
        $this->component->formValues = $this->formValues([
            'startedAt' => '2026-09-01T11:30',
            'endedAt' => '2026-09-01T09:00',
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessageMatches('/end time must be after the start time/');

        $this->component->save();
    }

    public function testSaveRejectsAnEndEqualToTheStart(): void
    {
        $user = $this->createMember($this->workspace);

        $this->authenticate($user);
        $this->component->formValues = $this->formValues([
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T09:00',
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);

        $this->component->save();
    }

    public function testSaveRequiresBothEndsOfThePeriod(): void
    {
        $user = $this->createMember($this->workspace);

        $this->authenticate($user);
        $this->component->formValues = $this->formValues([
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '',
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessageMatches('/when the work ended/');

        $this->component->save();
    }

    public function testSaveRejectsAForgedCsrfToken(): void
    {
        $user = $this->createMember($this->workspace);

        $this->authenticate($user);
        $values = $this->formValues([
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T11:30',
        ]);
        $values['_token'] = 'forged';
        $this->component->formValues = $values;

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessageMatches('/CSRF token is invalid/');

        $this->component->save();
    }

    public function testSaveWithoutAnAuthenticatedUserIsRefused(): void
    {
        $this->component->formValues = $this->formValues([
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T11:30',
        ]);

        $this->expectException(LogicException::class);

        $this->component->save();
    }

    /**
     * People type times on their own clock: 09:00 in New York is 13:00 UTC in September (EDT) and
     * 14:00 UTC in January (EST).
     */
    public function testTimesAreEnteredOnTheUsersOwnClockAndStoredInUtc(): void
    {
        $user = $this->createMember($this->workspace);
        $user->setTimezone('America/New_York');
        $this->em->flush();
        $this->authenticate($user);

        foreach (['2026-09-01' => '13:00', '2026-01-15' => '14:00'] as $date => $utcStart) {
            $this->component->formValues = $this->formValues([
                'startedAt' => $date . 'T09:00',
                'endedAt' => $date . 'T11:30',
            ]);
            $this->component->save();
        }

        $this->em->flush();
        $this->em->clear();

        $stored = [];
        foreach ($this->repository->findBy(['user' => $user->getId()]) as $entry) {
            $stored[] = $entry->getStartedAt()?->utc()->format('Y-m-d H:i') . '–' . $entry->getEndedAt()?->utc()->format('H:i') . ' ' . $entry->getDurationSeconds();
        }
        sort($stored);

        self::assertSame(['2026-01-15 14:00–16:30 9000', '2026-09-01 13:00–15:30 9000'], $stored);
    }

    public function testTheFormOpensOnTheLastHourOnTheUsersOwnClock(): void
    {
        $user = $this->createMember($this->workspace);
        $user->setTimezone('Pacific/Auckland');
        $this->em->flush();
        $this->authenticate($user);

        $before = CarbonImmutable::now('Pacific/Auckland');
        $form = $this->component->getFormView();
        $after = CarbonImmutable::now('Pacific/Auckland');

        $ended = $form['endedAt']->vars['value'];
        $started = $form['startedAt']->vars['value'];
        self::assertIsString($ended);
        self::assertIsString($started);
        self::assertContains($ended, [$before->format('Y-m-d\TH:i'), $after->format('Y-m-d\TH:i')]);

        $end = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $ended, 'Pacific/Auckland');
        $start = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $started, 'Pacific/Auckland');
        self::assertNotNull($end);
        self::assertNotNull($start);
        // An hour, or less when the hour would reach back into yesterday.
        self::assertSame($end->format('Y-m-d'), $start->format('Y-m-d'));
        self::assertLessThanOrEqual(3600, $end->getTimestamp() - $start->getTimestamp());
    }

    public function testSaveRefusesAProjectFromAnotherWorkspace(): void
    {
        $user = $this->createMember($this->workspace);
        $otherWorkspace = $this->createWorkspace('Other Workspace');
        $foreignProject = $this->inWorkspace($otherWorkspace, function (): Project {
            $project = $this->createProject('Their project');
            $this->em->flush();

            return $project;
        });
        $this->enterWorkspace($this->workspace);
        $this->authenticate($user);

        $this->component->formValues = $this->formValues([
            'project' => (string) $foreignProject->getId(),
            'startedAt' => '2026-09-01T09:00',
            'endedAt' => '2026-09-01T11:30',
        ]);

        try {
            $this->component->save();
            self::fail('A project from another workspace must be refused.');
        } catch (UnprocessableEntityHttpException) {
            self::assertSame([], $this->repository->findBy(['user' => $user]));
        }
    }

    /**
     * Mirrors what the browser posts back: every field the form renders, plus a
     * real CSRF token for the entry forms' own (session-backed) token id.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function formValues(array $overrides = []): array
    {
        $csrf = self::getContainer()->get(CsrfTokenManagerInterface::class);
        \assert($csrf instanceof CsrfTokenManagerInterface);

        return array_merge([
            'description' => '',
            'project' => '',
            'tags' => [],
            'billable' => null,
            'startedAt' => '',
            'endedAt' => '',
            '_token' => $csrf->getToken(AbstractTimeEntryType::CSRF_TOKEN_ID)->getValue(),
        ], $overrides);
    }

    private function workspaceSettings(): WorkspaceSettings
    {
        $settings = $this->em->getRepository(WorkspaceSettings::class)
            ->findOneBy([]);
        self::assertInstanceOf(WorkspaceSettings::class, $settings);

        return $settings;
    }

    private function authenticate(User $user): void
    {
        $tokenStorage = self::getContainer()->get(TokenStorageInterface::class);
        \assert($tokenStorage instanceof TokenStorageInterface);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function createProject(string $name): Project
    {
        $client = new Client();
        $client->setName('Acme')
            ->setCurrency('USD');
        $this->em->persist($client);

        $project = new Project();
        $project->setName($name);
        $project->setClient($client);
        $this->em->persist($project);

        return $project;
    }

    private function createTag(string $name): Tag
    {
        $tag = new Tag();
        $tag->setName($name);
        $this->em->persist($tag);

        return $tag;
    }
}
