# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project overview

SolidTrack is a Symfony 8.1 / PHP 8.4 time-tracking app built on top of the **SolidWorx Platform** (`solidworx/platform`, `dev-main`, installed by Composer from GitHub).
The platform supplies authentication, a User model, console scaffolding, base controllers, base repositories, Doctrine types, UI templates (Tabler/Bootstrap 5), menu wiring, and a unified `platform.yaml` configuration system. SolidTrack should consume those building blocks rather than reimplement them.

Frontend is Webpack Encore + Stimulus + Symfony UX (Turbo, LiveComponent, Chart.js). API surface is API Platform 4. Persistence is Doctrine ORM 3 with migrations and must run on PostgreSQL 15+, MySQL 8 / MariaDB 10.11+ and SQLite, so repositories use DQL / QueryBuilder and no vendor-specific SQL. Everything is multi-tenant:
data belongs to a workspace (platform tenant) and tests build workspaces with `App\Tests\Support\WorkspaceTestCase`.

What belongs in the platform and what belongs here is written down in `docs/platform-boundary.md`: read it before building anything that looks generic, and do not build it in the app, not even temporarily.

## Common commands

Backend (PHP / Symfony):

- `composer install` — install PHP deps (`solidworx/platform` comes from GitHub)
- `bin/console` — Symfony console
- `bin/console doctrine:migrations:migrate` — apply migrations
- `bin/console app:create-user <email> [--workspace=<name>] [--password-stdin]` — create a user (prompts for the password) as owner of a workspace
- `bin/console app:dev:seed [--members=5] [--weeks=12]` — create the "Demo Agency" workspace (dev and test only); features that add new fields extend it through `App\Domain\Seed\DemoSeedContributor`
- `bin/console --env=test doctrine:migrations:migrate` — prepare the test database before `phpunit`
- `vendor/bin/phpunit [--filter|<file>]` — run tests
- `vendor/bin/phpstan analyse` — static analysis
- `vendor/bin/ecs check [--fix]` — code style (ECS) — required for the standard file header
- `vendor/bin/rector process [--dry-run]` — automated refactors

Frontend (Webpack Encore via Bun):

- `bun install` — install JS deps
- `bun run dev` / `bun run watch` / `bun run dev-server` / `bun run build`

Bun is the package manager / script runner only — the actual bundler is **Webpack Encore** (see `webpack.config.js`) and tests run under **PHPUnit**. Do not substitute `bun build` or `bun test`. The global Bun-first guidance in the user's profile does not apply here.

## Platform integration — load-bearing rules

**Always reuse platform building blocks** instead of re-rolling local equivalents. Specifically:

- **`platform.yaml`** at the repo root is the unified config. It is parsed by `SolidWorx\Platform\PlatformBundle\Kernel` (which `App\Kernel` extends) and fans out config into the `platform:`, `ui:`, and (when used) `saas:` sections. The IDE schema is `vendor/solidworx/platform/platform-schema.json` (referenced from the first line of `platform.yaml`).
- **`config/bundles.php`** must NOT list `SolidWorxPlatformBundle`, `TwigExtraBundle`, `KnpMenuBundle`, or `UXIconsBundle` — the platform `Kernel::registerBundles()` yields them automatically (deduped by name in `initializeBundles`). The bundle file at the top of `bundles.php` documents this.
- **User model**: `App\Entity\User` extends `SolidWorx\Platform\PlatformBundle\Model\User` (abstract; provides id/email/password/roles/firstName/lastName/enabled/verified/lastLogin/mobile/googleId, plus 2FA trait). The concrete class only adds `#[ORM\Entity]`, table name, and app-specific relations (e.g. `timeEntries`).
  The model is declared as `platform.models.user` in `platform.yaml` so the `platform_user` security provider resolves to it.
- **Repositories**: extend `SolidWorx\Platform\PlatformBundle\Repository\EntityRepository` (provides `save()`/`remove()` with entity-class guard). `UserRepository` extends the platform's `UserRepository` which already implements `UserLoaderInterface` and `loadUserByIdentifier` (queries `enabled = true`).
  Controllers should call `$repo->save($entity)` / `$repo->remove($entity)` rather than injecting `EntityManagerInterface`.
- **Controllers**: extend `SolidWorx\Platform\PlatformBundle\Controller\BaseController` (overrides `redirect()` to return the platform's `RedirectResponse`). Invokable controllers without `redirect`/`render` needs (e.g. pure `#[Template]` ones) can stay POPO.
- **Commands**: extend `SolidWorx\Platform\PlatformBundle\Console\Command`. The base finalises `run()`/`execute()` — implement `handle(): int` instead. A `ConsoleCommandEventSubscriber` injects `$this->io` (a `Console\IO` extending `SymfonyStyle` with `getOption()`/`getArgument()`). Do not override `execute()`.
- **Security/login**: the platform ships `Controller\Security\Login` and a `LoginPageRouteLoader` (imported by the platform Kernel) that auto-generates the login route at the firewall's `form_login.login_path` with route name `_login_<firewall>`. The login view is whatever `ui.templates.login` points to in `platform.yaml` (defaults to `@Ui/Security/login.html.twig`).
  Use `form_login` + `provider: platform_user` in `security.yaml`; do not write a custom `AbstractLoginFormAuthenticator`.
- **Templates**: `templates/layouts/base.html.twig` extends `@Ui/Layout/base.html.twig` and overrides `block body` to inject the page wrapper / menus / footer. App page templates extend `layouts/base.html.twig` and override `block content` (NOT `block body` — that block now contains the wrapper). UI components `<twig:Ui:Alert>`, `<twig:Ui:Card>`, `<twig:Ui:Modal>` ship from the UiBundle.
- **2FA**: enabled in `platform.yaml` (`platform.security.two_factor.enabled: true`), so the platform Kernel yields `SchebTwoFactorBundle` and registers the 2FA routes/services. The base 2FA template comes from `platform.security.two_factor.base_template`.

## Migrations

Every Doctrine migration in `migrations/` mutates the `Schema` object via the DBAL schema builder API (`$schema->getTable()`, `createTable()`, `addColumn()`, `addForeignKeyConstraint()`, `removeForeignKey()`, etc.) — **never** call `$this->addSql()` with hand-written DDL.
`doctrine:migrations:diff` will auto-generate raw `addSql()` blocks (especially for SQLite FK/column changes that require table rebuilds); rewrite those blocks with the equivalent schema-builder mutations before committing, and let Doctrine emit the platform-specific DDL. Reference table names through entity constants (`Project::TABLE_NAME`).
Both `up()` and `down()` follow this rule. Every migration class is `final`, declares `strict_types`, carries the ECS file header, marks `getDescription`/`up`/`down` with `#[Override]`, and is verified by running it down then up against a populated DB before committing.

## Architecture map

- `src/Domain/` — business rules as services (workspace provisioning, settings and member profiles, deactivation, demo seed); controllers, Live Components and API processors stay thin and call these
- `src/Entity/` — Doctrine entities (`Client`, `Project`, `Task`, `ProjectMember`, `Tag`, `TimeEntry`, `User`, `WorkspaceSettings`, `MemberProfile`).
- `src/Repository/` — Doctrine repositories extending `Platform\Repository\EntityRepository`.
- `src/Controller/` — HTTP controllers extending `Platform\Controller\BaseController`. Mix of multi-action and invokable + `#[Template]` styles.
- `src/Command/` — console commands extending `Platform\Console\Command`.
- `src/ApiResource/` — API Platform resource definitions.
- `src/Form/`, `src/Menu/`, `src/Twig/`, `src/Enum/` — typical layering.
- `migrations/` — Doctrine migrations (committed).
- `templates/layouts/base.html.twig` — extends `@Ui/Layout/base.html.twig`. Page templates override `block content`.
- `assets/` — Stimulus controllers and Encore entrypoints (AssetMapper is not used); `assets/controllers.json` registers UX packages (including `@solidworx/platform` controllers like `password-visibility` used by the platform login form).
- `platform.yaml` — unified platform configuration.

## Conventions worth knowing

- Only one active (status `running`) `TimeEntry` is allowed per user (`TimeEntryRepository::findActiveTrackersForUser`).
- A time entry stores its duration in whole seconds (`duration_seconds`, null while running). Change the times only through `TimeEntry::complete()` / `reschedule()` (or the date setters, which keep it in step); never write the duration by hand.
- Clients, projects, tasks and tags are soft-deletable (platform `SoftDeletableTrait`, registered in `platform.soft_delete.types`): `remove()` moves them to the trash, never deletes the row. `ArchiveService::delete*()` is the soft delete and refuses when time entries exist or `EntryLocks` says an entry is locked or invoiced; `undelete*()` restores with the children that were deleted together. Do not put `cascade: ['remove']` on a relation to them.
- A project without a client is internal (not billable by default). A private project is for its `ProjectMember`s, its managers and admins only: lists and pickers go through `ProjectVisibilityFilter`, single checks through `ProjectVoter` (`PROJECT_VIEW`, `PROJECT_TRACK`). New projects are created with `ProjectCreator`, which adds the workspace's default tasks.
- A task belongs to one project, and a time entry's task must be on the entry's project (an entity constraint on `TimeEntry`).
- Clients, projects and tags are archived, never deleted while time refers to them (`App\Domain\Archive\ArchiveService`). Archived items stay out of pickers and default lists but remain in reports; new entries cannot use them. No ORM cascade reaches time entries, and the foreign keys are `ON DELETE RESTRICT`.
- Totals are computed in SQL by `App\Domain\Report\ReportQuery`, never by loading entries and adding them up in PHP. Every group is split by rate and currency, so amounts are kept per currency and never summed across currencies. Running entries have no duration, so they are only added in PHP for the present period (`livePeriodTotals()`).
  Bind ULIDs with `UlidType::NAME`, one parameter each, never as a raw array.
- Storage is UTC; every day, week, month or report range comes from `App\Domain\Time\PeriodResolver`, reached through `App\Domain\Time\TimeContext` (personal views: the user's timezone, falling back to the workspace's; team views: `TimeContext::workspace()`). Periods are half-open `[start, end)` in UTC, and so is `ReportScope`.
  Never call `startOfDay()`/`startOfWeek()`/`endOfDay()` or Twig's `|date` on stored times; templates use the platform `|user_datetime`/`|user_date`/`|user_time` filters and SolidTrack's `|duration` (`h:mm`). The workspace timezone and week start come from `WorkspaceTimeSettings`, read from the workspace's `WorkspaceSettings` row (`DoctrineWorkspaceTimeSettings`);
  a workspace without one (or no workspace in scope) gets UTC and Monday.
- PHPUnit 13 with `dama/doctrine-test-bundle`: each test runs in a rolled-back transaction. `phpunit.xml.dist` sets `requireCoverageMetadata="true"` — new test classes need `#[CoversClass]`.
- ECS enforces PSR-12 + Symplify sets and a **mandatory file header** (template in `ecs.php`). Every PHP file in `src/`, `tests/`, `migrations/` must start with `declare(strict_types=1);` and the header. Run `vendor/bin/ecs check --fix` before committing new files.
- The platform UiBundle Twig globals: `ui_base_template` (the value of `ui.templates.base`) and `ui_app_name` (the value of `platform.name`). Security layouts (`@Ui/Layout/security.html.twig`) extend `ui_base_template` — so configuring `ui.templates.base: 'layouts/base.html.twig'` makes the login page inherit the app shell.

## Workspace settings and members

- Every workspace has one `WorkspaceSettings` row and every membership one `MemberProfile` row; `App\Domain\Workspace\WorkspaceSetup` creates both and every way into a workspace (onboarding, an accepted invitation, `WorkspaceProvisioner`) goes through it. Whether a member is deactivated is the platform membership's `deactivated_at`; the profile reads it rather than copying it.
- Roles are `owner`, `admin`, `manager`, `member` (`platform.multi_tenancy.roles`). Access is decided by the voters in `src/Security/` (matrix and toggles in `docs/permissions.md`): controllers use `#[IsGranted]`, Live actions `denyAccessUnlessGranted()`, templates `is_granted()`. Never check a role by hand, and keep `docs/permissions.md` in step with the voters.
  Rates and amounts are hidden with `RATE_VIEW` / `AMOUNT_VIEW`. Project manager elevation goes through `ProjectManagerLookup`.
- Deactivating a member keeps all their time; `MemberDeactivation` stops their running timer at the deactivation time. Users are never deleted while time refers to them (`time_entries.user_id` is `ON DELETE RESTRICT`). Show people with the `|member_label` filter so deactivated members read "(deactivated)".
- Every change to a time entry goes through `App\Domain\TimeTracking\EntryService` (create, update, delete, duplicate, split) or, for running timers, `TimeTracker` (start, stop, continue, update, discard). Both check `TimeEntryVoter` and `EntryPolicy`, so never save or remove an entry through the repository from a controller, Live Component or API processor.
  `EntryPolicy` asks the `LockGuard` first, then the integrity rules (end after start, at most 24 h except a stopped timer, active items from this workspace, an active member), then the workspace policies from `WorkspaceSettings`. A rule about one part of an entry applies only when that part changes. Each `Violation` has a stable code (`entry.overlap`, …); errors throw `EntryRejected` and save nothing, warnings are returned in `EntryOutcome`.
- Typed durations are read by `App\Domain\Time\DurationParser`; `assets/lib/duration_parser.ts` is its browser copy for instant feedback. Both run against `tests/fixtures/duration-cases.json` (`bun run test:js` for the TypeScript side); change the two together.
- Rounding and locking are stored but not enforced yet (`OpenLockGuard` lets every change through).
- `WorkspaceContext::isSolo()` is true when exactly one member is active; team UI hides itself then.
- Tenant data is written with the workspace in scope (the platform's write guard); outside a request, persist it under `TenantManager::runAs()` or with no workspace in scope.
