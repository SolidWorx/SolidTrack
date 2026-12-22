# Platform boundary

SolidTrack is built on [`solidworx/platform`](https://github.com/SolidWorx/platform). The platform owns everything that is not specific to tracking time; SolidTrack owns the time-tracking domain on top of it.

## The rule

If a capability in the table below is needed, it is **built in the platform and consumed here**. It is never built in this app, not even as a temporary stand-in. If the platform piece is missing, stop and raise it with the platform maintainers; do not work around it in SolidTrack.

A quick test for new work: would a second product on the platform want this too? If yes, it belongs in the platform.

## What SolidTrack features depend on

| Platform capability | SolidTrack features that depend on it |
| --- | --- |
| Roles and invitations (per-workspace roles, inviting people by email) | Owner, admin, manager and member permissions; inviting teammates; seeding members with roles in the demo workspace |
| User preferences (timezone, locale, week start, time format) | Day and week boundaries in reports and timesheets, display formats, default billable flag |
| Notifications (in-app and email, per-user settings) | Timer reminders, weekly summary emails, approval and invitation notices |
| Audit log | Who changed an entry, rate or project, and when; locked-period history |
| Soft delete and restore | Archiving and restoring clients, projects and time entries |
| API tokens | Personal and workspace tokens for the public API and integrations |
| Exports | CSV, Excel and PDF report and timesheet exports |
| Imports | Importing time entries and projects from other tools or CSV files |
| UI components (Tabler/Bootstrap components, modals, alerts, tables, forms) | Every page and Live Component; use `<twig:Ui:...>` components before writing markup |
| Money (minor-unit amounts with ISO currency, formatting, conversion) | Hourly rates, budgets, invoices and earnings in reports |
| Releases and Docker base | Versioned releases, container images and the production runtime image |
| Sign-up and billing UI (registration, plans, subscriptions, invoices) | Hosted sign-up and subscription management |
| Privacy tooling (data export and erasure, consent) | Personal data export and account deletion |
| App connections (OAuth and third-party accounts) | Calendar, issue tracker, chat and accounting integrations |
| Setup and health (install checks, health endpoint) | First-run setup, deployment health checks and status page |
| File storage (storage adapters, uploads) | Attachments, logos and generated export files |

Already provided by the platform and in use today: authentication and login, the user model, two-factor authentication, multi-tenancy (workspaces, membership, tenant filter and tenant-aware entities), console scaffolding, base controllers and repositories, Doctrine types, the unified `platform.yaml` configuration and the UI bundle. See `CLAUDE.md` for how each is consumed.

## What stays in SolidTrack

- The time-tracking domain: clients, projects, tasks, tags, time entries, timers, timesheets, rates, budgets and reports, with their business rules as services under `src/Domain/`.
- SolidTrack-specific screens, menus, forms and Live Components that compose platform UI components.
- The API resources that expose the time-tracking domain.
- The demo seed (`app:dev:seed`) and the console commands that are specific to this app.

## In practice

- Need a role, a notification, an export, a stored file or a money value? Use the platform's service. If it does not exist yet, the feature waits for it.
- Do not add a local table, trait or service that copies a platform concept (for example an `Invitation` entity, an audit trail table or a currency formatter).
- Keep persistence portable: PostgreSQL, MySQL/MariaDB and SQLite all have to work.
