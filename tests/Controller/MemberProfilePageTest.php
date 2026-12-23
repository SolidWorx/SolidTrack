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

use App\Controller\MemberProfileController;
use App\Entity\MemberProfile;
use App\Repository\MemberProfileRepository;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;

#[CoversClass(MemberProfileController::class)]
final class MemberProfilePageTest extends WorkspaceTestCase
{
    public function testAnAdminEditsAMembersProfile(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $admin = $this->createMember($workspace, workspaceRole: 'admin');
        $member = $this->createMember($workspace);
        $this->loginAs($browser, $admin);

        $browser->request('GET', '/settings/members');
        self::assertResponseIsSuccessful();

        $browser->request('GET', '/settings/members/' . $this->profileOf($member)->getId()->toBase58());
        self::assertResponseIsSuccessful();
        $browser->submitForm('Save', [
            'member_profile[capacitySecondsPerWeek]' => '32:30',
            'member_profile[defaultRateMinor]' => '70.25',
            'member_profile[startedOn]' => '2026-01-05',
        ]);
        $browser->request('GET', '/settings/members');
        self::assertResponseIsSuccessful();

        $this->entityManager()
            ->clear();
        $profile = $this->profileOf($member);
        self::assertSame(117_000, $profile->getCapacitySecondsPerWeek());
        self::assertSame(7025, $profile->getDefaultRateMinor());
        self::assertSame('2026-01-05', $profile->getStartedOn()?->format('Y-m-d'));
    }

    public function testTheWorkingDaysAreSaved(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $owner = $this->createMember($workspace, workspaceRole: 'owner');
        $this->loginAs($browser, $owner);

        $browser->request('GET', '/settings/members/' . $this->profileOf($owner)->getId()->toBase58());
        $browser->request('POST', '/settings/members/' . $this->profileOf($owner)->getId()->toBase58(), ['member_profile' => [
            'capacitySecondsPerWeek' => '20:00',
            'workingDayList' => ['1', '3', '6'],
            '_token' => $browser->getCrawler()->filter('input[name="member_profile[_token]"]')->attr('value'),
        ]]);
        self::assertResponseRedirects('/settings/members');

        $this->entityManager()
            ->clear();
        self::assertSame([1, 3, 6], $this->profileOf($owner)->getWorkingDayList());
    }

    public function testInvalidValuesAreRefused(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $owner = $this->createMember($workspace, workspaceRole: 'owner');
        $this->loginAs($browser, $owner);

        $browser->request('GET', '/settings/members/' . $this->profileOf($owner)->getId()->toBase58());
        $browser->submitForm('Save', [
            'member_profile[capacitySecondsPerWeek]' => 'forty',
            'member_profile[startedOn]' => '2026-03-01',
            'member_profile[endedOn]' => '2026-02-01',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'hours and minutes');
        self::assertSelectorTextContains('body', 'end date cannot be before');
    }

    public function testManagersAndMembersAreRefused(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $target = $this->createMember($workspace);
        $targetUrl = '/settings/members/' . $this->profileOf($target)->getId()->toBase58();
        $people = ['manager' => $this->createMember($workspace, workspaceRole: 'manager'), 'member' => $this->createMember($workspace)];

        foreach ($people as $person) {
            $this->loginAs($browser, $person);
            $browser->request('GET', '/settings/members');
            self::assertResponseStatusCodeSame(403);
            $browser->request('POST', $targetUrl);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testAnAdminCannotReachAProfileOfAnotherWorkspace(): void
    {
        $browser = static::createClient();
        $workspaceA = $this->createWorkspace('A');
        $workspaceB = $this->createWorkspace('B');
        $victim = $this->createMember($workspaceA);
        $url = '/settings/members/' . $this->profileOf($victim)->getId()->toBase58();
        $this->loginAs($browser, $this->createMember($workspaceB, workspaceRole: 'admin'));
        $browser->request('GET', $url);
        self::assertResponseStatusCodeSame(404);

        $browser->request('POST', $url, ['member_profile' => ['capacitySecondsPerWeek' => '1:00']]);
        self::assertResponseStatusCodeSame(404);

        $browser->request('GET', '/settings/members');
        self::assertStringNotContainsString($victim->getEmail() ?? '', (string) $browser->getResponse()->getContent());
    }

    private function profileOf(\App\Entity\User $user): MemberProfile
    {
        $membership = $this->entityManager()
            ->getRepository(UserTenant::class)
            ->findOneBy(['user' => $user]);
        self::assertInstanceOf(UserTenant::class, $membership);

        $profile = self::getContainer()->get(MemberProfileRepository::class)
            ->findForMembership($membership);
        self::assertInstanceOf(MemberProfile::class, $profile);

        return $profile;
    }
}
