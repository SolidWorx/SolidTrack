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

namespace App\Tests\Form;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Form\ManualTimeEntryType;
use App\Form\ProjectType;
use App\Form\TimeTrackerType;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Archived clients, projects and tags are not offered by the pickers, except where a record already uses them.
 */
#[CoversClass(TimeTrackerType::class)]
#[CoversClass(ManualTimeEntryType::class)]
#[CoversClass(ProjectType::class)]
final class ArchivedPickersTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private Tenant $workspace;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workspace = $this->createWorkspace();
        $this->enterWorkspace($this->workspace);
    }

    /**
     * @return iterable<string, array{class-string<AbstractType<covariant mixed>>}>
     */
    public static function entryForms(): iterable
    {
        yield 'timer' => [TimeTrackerType::class];
        yield 'manual entry' => [ManualTimeEntryType::class];
    }

    /**
     * @param class-string<AbstractType<covariant mixed>> $type
     */
    #[DataProvider('entryForms')]
    public function testANewEntryOnlyOffersActiveProjectsAndTags(string $type): void
    {
        $live = $this->createProjectIn($this->workspace, 'Live project');
        $old = $this->createProjectIn($this->workspace, 'Old project', $this->createClientIn($this->workspace, 'Gone Ltd'));
        $old->archive();
        $this->createTagIn($this->workspace, 'live-tag');
        $this->createTagIn($this->workspace, 'old-tag')
            ->archive(CarbonImmutable::now());
        $this->entityManager()
            ->flush();

        $form = $this->form($type, new TimeEntry());

        self::assertSame([(string) $live->getId()], $this->offered($form, 'project'));
        self::assertCount(1, $this->offered($form, 'tags'));
        self::assertSame([], $this->offered($form, 'tags', 'old-tag'));
    }

    public function testAnOpenEntryKeepsItsArchivedProjectAndTags(): void
    {
        $old = $this->createProjectIn($this->workspace, 'Old project');
        $tag = $this->createTagIn($this->workspace, 'old-tag');
        $entry = (new TimeEntry())->setProject($old)
            ->addTag($tag);
        $old->archive();
        $tag->archive(CarbonImmutable::now());
        $this->entityManager()
            ->flush();

        $form = $this->form(TimeTrackerType::class, $entry);

        self::assertSame([(string) $old->getId()], $this->offered($form, 'project'));
        self::assertSame([(string) $tag->getId()], $this->offered($form, 'tags'));
    }

    public function testSubmittingAnArchivedProjectIsInvalid(): void
    {
        $old = $this->createProjectIn($this->workspace, 'Old project');
        $old->archive();
        $this->entityManager()
            ->flush();

        $entry = new TimeEntry();
        $form = $this->form(TimeTrackerType::class, $entry);
        $form->submit([
            'project' => (string) $old->getId(),
        ]);

        self::assertFalse($form->isValid());
        self::assertNotInstanceOf(Project::class, $entry->getProject());
    }

    public function testTheProjectFormOffersOnlyActiveClientsAndKeepsItsOwn(): void
    {
        $active = $this->createClientIn($this->workspace, 'Active Co');
        $archived = $this->createClientIn($this->workspace, 'Archived Co');
        $archived->archive(CarbonImmutable::now());
        $this->entityManager()
            ->flush();

        $new = $this->form(ProjectType::class, new Project());
        self::assertSame([(string) $active->getId()], $this->offered($new, 'client'));

        $existing = (new Project())->setClient($archived);
        $edit = $this->form(ProjectType::class, $existing);
        self::assertEqualsCanonicalizing([(string) $active->getId(), (string) $archived->getId()], $this->offered($edit, 'client'));
        self::assertInstanceOf(Client::class, $existing->getClient());
    }

    /**
     * @param class-string<AbstractType<covariant mixed>> $type
     * @param array<string, mixed>                   $options
     *
     * @return FormInterface<mixed>
     */
    private function form(string $type, object $data, array $options = []): FormInterface
    {
        $factory = static::getContainer()->get(FormFactoryInterface::class);

        return $factory->create($type, $data, $options + ['csrf_protection' => false]);
    }

    /**
     * Values of the choices a field offers; with a name, only those whose label mentions it.
     *
     * @param FormInterface<mixed> $form
     *
     * @return list<string>
     */
    private function offered(FormInterface $form, string $field, ?string $labelContains = null): array
    {
        $values = [];
        $choices = $form->createView()->children[$field]->vars['choices'];
        \assert(\is_iterable($choices));
        foreach ($choices as $choice) {
            // Grouped choices nest one level deeper.
            $items = $choice instanceof ChoiceGroupView ? $choice->choices : [$choice];
            foreach ($items as $item) {
                if (! $item instanceof ChoiceView) {
                    continue;
                }

                if ($labelContains === null || (\is_string($item->label) && str_contains($item->label, $labelContains))) {
                    $values[] = $item->value;
                }
            }
        }

        return $values;
    }
}
