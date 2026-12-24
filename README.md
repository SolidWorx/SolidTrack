# SolidTrack

A modern, self-hostable time-tracking application for freelancers, consultants, and small teams. Track time against clients and projects, tag work for context, mark entries as billable, and generate reports you can hand to a client or feed into invoicing.

SolidTrack is built on Symfony 8.1 (PHP 8.4) and the [SolidWorx Platform](https://github.com/solidworx/platform), and ships with a Tabler/Bootstrap UI powered by Symfony UX (Turbo, Live Components, Stimulus).

## Features

- **Time tracking** — one-click start/stop timer and manual entry. Only one active timer per user at a time.
- **Clients & projects** — organise work in a Client → Project → TimeEntry hierarchy with cascade-aware deletes.
- **Tags** — colour-coded tags for cross-cutting context (e.g. `meeting`, `bugfix`, `internal`).
- **Billable flag** — mark entries as billable/non-billable and filter reports accordingly.
- **Dashboard** — at-a-glance KPIs, weekly chart, and top-projects breakdown.
- **Reports** — Summary and Detailed views with filtering by date range, client, project, and tag.
- **API** — clients, projects, tags and time entries are exposed as default [API Platform 4](https://api-platform.com/) resources. They are not yet a documented, supported integration surface.
- **Authentication** — email/password login with two-factor authentication (enabled in `platform.yaml`).
- **Workspaces** — all data belongs to a workspace; every user works inside one, and data from other workspaces is never visible.
- **Modern UX** — Turbo navigation, Live Components, and Stimulus controllers for a SPA-feel without the SPA.

## Tech stack

- **Backend:** PHP 8.4, Symfony 8.1, Doctrine ORM 3, API Platform 4
- **Frontend:** Webpack Encore, Stimulus, Symfony UX (Turbo, LiveComponent, Chart.js), Tabler / Bootstrap 5, Tom Select, Pickr
- **Database:** PostgreSQL 15+, MySQL 8 / MariaDB 10.11+ and SQLite are all supported. The test suite runs against all three in CI; local `.env` defaults to SQLite
- **Tooling:** PHPUnit 13, PHPStan, Rector, ECS, Bun (package manager)

## Requirements

- PHP **8.4+** with `ext-ctype` and `ext-iconv`
- [Composer](https://getcomposer.org/) 2.x
- [Bun](https://bun.com) (used as the JS package manager / script runner — Webpack Encore is the actual bundler)
- Optional: PostgreSQL 15+ or MySQL 8 / MariaDB 10.11+ (or Docker, see below). Without one, the default SQLite database in `var/` is used

## Getting started

### 1. Clone the repository

```bash
git clone https://github.com/SolidWorx/SolidTrack.git
cd SolidTrack
```

[`solidworx/platform`](https://github.com/SolidWorx/platform) is installed by Composer from GitHub (`dev-main`); you do not need a local checkout.

### 2. Install dependencies

```bash
composer install
bun install
```

### 3. Configure the database

`.env` points at a SQLite file (`var/data.db`), which needs no setup. To use another database, set `DATABASE_URL` in `.env.local`. For PostgreSQL the bundled Docker Compose stack works:

```bash
docker compose up -d
docker compose port database 5432   # shows the host port to put in DATABASE_URL
```

Example URLs for each supported database are in `.env`.

Set `DEFAULT_URI` in `.env.local` to the URL the app is served from (for example `https://time.example.com`). Links in emails, such as invitations, are built on it. It defaults to `http://localhost`.

### 4. Run migrations and create a user

```bash
bin/console doctrine:migrations:migrate
bin/console app:create-user you@example.com --workspace="My Workspace"
```

The command asks for the password without echoing it. In scripts, pipe it in with `--password-stdin`:

```bash
printf '%s' "$PASSWORD" | bin/console app:create-user you@example.com --workspace="My Workspace" --password-stdin
```

The user becomes the owner of the workspace; if a workspace with that name already exists, the user joins it. Without `--workspace`, a personal workspace is created.

To explore with realistic data instead, create the demo workspace (dev and test environments only):

```bash
bin/console app:dev:seed              # --members=5 --weeks=12
```

This creates "Demo Agency" with six clients in two currencies, fifteen projects, tags and twelve weeks of time entries, plus a running timer. Sign in as `owner@demo-agency.test` with the password `demo-password`.

### 5. Build assets and start the dev server

In one terminal:

```bash
bun run watch
```

In another:

```bash
symfony serve            # or: php -S 127.0.0.1:8000 -t public
```

Open <http://127.0.0.1:8000>, log in, and start tracking time.

## Common commands

### Backend (Symfony / PHP)

| Command | Purpose |
| --- | --- |
| `bin/console` | List all Symfony console commands |
| `bin/console doctrine:migrations:migrate` | Apply pending migrations |
| `bin/console app:create-user <email> [--workspace=<name>] [--password-stdin]` | Create a user and make them the owner of a workspace |
| `bin/console app:dev:seed [--members=5] [--weeks=12]` | Create the demo workspace (dev and test only) |
| `vendor/bin/phpunit` | Run the test suite |
| `vendor/bin/phpstan analyse` | Static analysis |
| `vendor/bin/ecs check --fix` | Code style (required for the file header) |
| `vendor/bin/rector process --dry-run` | Preview automated refactors |

### Frontend (Webpack Encore via Bun)

| Command | Purpose |
| --- | --- |
| `bun run dev` | One-off development build |
| `bun run watch` | Rebuild on file changes |
| `bun run dev-server` | Encore dev server with HMR |
| `bun run build` | Production build |

> Bun is used only as the package manager and script runner. The bundler is **Webpack Encore** (`webpack.config.js`); do not substitute `bun build`. Tests run under **PHPUnit**, not `bun test`.

## Configuration

SolidTrack uses a unified configuration file, `platform.yaml`, parsed by the platform bundle. The most common things you'll change:

```yaml
platform:
  name: 'SolidTrack'
  version: !php/const App\Kernel::APP_VERSION

  security:
    two_factor:
      enabled: true    # two-factor authentication

  models:
    user: App\Entity\User

ui:
  icon_pack: tabler
  templates:
    base: 'layouts/base.html.twig'
    login: '@Ui/Security/login.html.twig'
```

Standard Symfony environment variables (database URL, mailer DSN, app secret, etc.) live in `.env` / `.env.local`. See the [Symfony configuration docs](https://symfony.com/doc/current/configuration.html) for the full picture.

## Project structure

```text
src/
├── ApiResource/    # API Platform resource definitions
├── Command/        # Console commands (extend Platform\Console\Command)
├── Controller/     # HTTP controllers (extend Platform\Controller\BaseController)
├── Domain/         # Business rules as services (workspaces, demo seed)
├── Entity/         # Doctrine entities (Client, Project, TimeEntry, Tag, User)
├── Enum/           # PHP enums
├── Form/           # Symfony form types
├── Menu/           # KnpMenu builders
├── Repository/     # Doctrine repositories (extend Platform\Repository\EntityRepository)
└── Twig/           # Twig extensions and components

assets/             # Stimulus controllers and Encore entrypoints
config/             # Symfony bundle and service config
migrations/         # Doctrine migrations (schema-builder API — see CLAUDE.md)
templates/          # Twig templates (layouts/base.html.twig extends @Ui/Layout/base.html.twig)
tests/              # PHPUnit tests
```

See [`docs/platform-boundary.md`](./docs/platform-boundary.md) for what belongs in the platform rather than this app, and [`CLAUDE.md`](./CLAUDE.md) for the platform integration rules and migration conventions that contributors are expected to follow.

## Testing

```bash
vendor/bin/phpunit
vendor/bin/phpunit --filter SomeTest
vendor/bin/phpunit tests/Path/To/SomeTest.php
```

Run the migrations against the test database first (`bin/console --env=test doctrine:migrations:migrate`). Tests that need a workspace extend `App\Tests\Support\WorkspaceTestCase`. They run inside a rolled-back transaction via [`dama/doctrine-test-bundle`](https://github.com/dmaicher/doctrine-test-bundle), so each test sees a clean database.
New test classes must declare `#[CoversClass]` (enforced by `requireCoverageMetadata="true"` in `phpunit.xml.dist`).

## Contributing

Contributions are welcome! Please:

1. Fork the repo and create a feature branch.
2. Add tests for your change where reasonable.
3. Run `vendor/bin/ecs check --fix`, `vendor/bin/phpstan analyse`, and `vendor/bin/phpunit` before opening a PR.
4. Open a pull request describing the change and its motivation.

See [`.github/CONTRIBUTING.md`](./.github/CONTRIBUTING.md) and [`.github/CODE_OF_CONDUCT.md`](./.github/CODE_OF_CONDUCT.md) for the full guidelines.

## Security

If you discover a security vulnerability, please follow the responsible disclosure process in [`.github/SECURITY.md`](./.github/SECURITY.md) rather than opening a public issue.

## License

SolidTrack is released under the [MIT License](./LICENSE).
