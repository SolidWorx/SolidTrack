# Roles and permissions

Every page, Live Component action and menu item asks a voter. The voters live in `src/Security/` and
read the person's role in the workspace in scope. Someone who is not an active member of the
workspace, including a deactivated member, is refused everything.

The workspace roles are `owner`, `admin`, `manager` and `member` (`platform.multi_tenancy.roles`).
Each role includes everything the roles below it can do.

## The matrix

| Capability | owner | admin | manager | member |
|---|---|---|---|---|
| Track and edit their own open time | yes | yes | yes | yes |
| See their own reports | yes | yes | yes | yes |
| See and edit other people's time | all | all | projects they manage | no |
| Team reports | all | all | projects they manage | no |
| See rates | yes | yes | projects they manage (setting, on by default) | no |
| See amounts | yes | yes | projects they manage (setting, on by default) | own entries (setting, off by default) |
| Clients and projects: create, edit, archive, delete | yes | yes | no | no |
| Tasks | yes | yes | tasks on projects they manage | no |
| Tags: create | yes | yes | no | setting, on by default |
| Tags: edit, archive, delete | yes | yes | no | no |
| Members, roles and member rates | yes | yes, never owners | no | no |
| Lock date, edit locked entries | yes | yes | no | no |
| Hand off to SolidInvoice, un-invoice | yes | yes | projects they manage (setting, off by default) | no |
| Workspace settings, integrations, the workspace's API tokens | yes | yes | no | no |
| Billing and plan, delete the workspace, transfer ownership | yes | no | no | no |

Everyone in the workspace can see clients, public projects and tags (the pickers and lists need them).

### Private projects

A project is `public` or `private`. A private project is visible to, pickable by and loggable by only
its project members (people on `ProjectMember`, with the role `member` or `manager`) and owners and
admins. For everyone else it is not in lists or pickers, and `PROJECT_VIEW` and `PROJECT_TRACK` are
refused. `ProjectVisibilityFilter` applies the same rule to the repository queries that feed pickers
and lists, so the two cannot drift apart. With nobody signed in (a console command, the demo seed)
nothing is hidden.

### Projects someone manages

The "manager" column applies to a person on the projects they manage, whatever their role in the
workspace: a workspace `member` who manages a project gets the manager column on that project. Which
projects someone manages comes from `App\Security\ProjectManagerLookup`, answered by
`DoctrineProjectManagers`: whoever has the `manager` role on the project's member list manages it. The
workspace `manager` role adds nothing on its own; it matters on the projects the person is a manager of.

## The workspace toggles

They are on the workspace settings page (owners and admins) and stored in `workspace_settings`.

| Toggle | Default | Effect |
|---|---|---|
| Members can see amounts on their own entries | off | A person below admin sees the amounts earned on their own time. Never a rate, never someone else's amounts. |
| Managers can see rates on the projects they manage | on | Whoever manages a project sees its rates and the amounts on its time. |
| Members can create tags | on | Members and managers can create a tag. With it off, only owners and admins can. |
| Managers can hand off to SolidInvoice | off | Whoever manages a project can hand its time off to invoicing. |

Owners and admins always see every rate and amount.

## The voters

| Voter | Attributes | Subject |
|---|---|---|
| `WorkspaceVoter` | `WORKSPACE_SETTINGS`, `WORKSPACE_MANAGE_MEMBERS`, `WORKSPACE_LOCK`, `WORKSPACE_HAND_OFF`, `WORKSPACE_BILLING`, `WORKSPACE_DELETE`, `WORKSPACE_TRANSFER_OWNERSHIP` | none; a project for `WORKSPACE_HAND_OFF` |
| `ClientVoter` | `CLIENT_VIEW`, `CLIENT_CREATE`, `CLIENT_EDIT`, `CLIENT_ARCHIVE`, `CLIENT_DELETE` | a client; none for create |
| `ProjectVoter` | `PROJECT_VIEW`, `PROJECT_TRACK`, `PROJECT_CREATE`, `PROJECT_EDIT`, `PROJECT_ARCHIVE`, `PROJECT_DELETE`, `PROJECT_MANAGE_TASKS` | a project; none for create |
| `TagVoter` | `TAG_VIEW`, `TAG_CREATE`, `TAG_EDIT`, `TAG_ARCHIVE`, `TAG_DELETE` | a tag; none for create |
| `TimeEntryVoter` | `TIME_ENTRY_VIEW`, `TIME_ENTRY_EDIT`, `TIME_ENTRY_EDIT_LOCKED` | a time entry |
| `ReportVoter` | `REPORT_VIEW_OWN`, `REPORT_VIEW_TEAM` | none; a project for a report about one project |
| `RateVisibilityVoter` | `RATE_VIEW`, `AMOUNT_VIEW` | a project or none for rates; a time entry, a project or none for amounts |

For `AMOUNT_VIEW`, a project or no subject means the person's own time on it. Totals on the
personal pages use no subject.

Templates hide what the voters deny (`is_granted('RATE_VIEW', project)` and so on), menu items are
added only when the voter grants them, and every controller and Live action asks the voter again.

### Members page

The members page (`/settings/members`) is the platform's members table with SolidTrack's columns:
capacity, hours tracked this week (in the workspace's week) and the date of the last entry, and an
action to edit the member's profile. Managing members, inviting and the rule that an admin never
acts on an owner are the platform's (`TENANT_MEMBERS_MANAGE`, `TENANT_INVITE`), and they follow the
same rows as `WORKSPACE_MANAGE_MEMBERS`: owners and admins. An invitation is refused with an
explanation when the plan has no seat left (`FeatureGate::canUse('members', ...)`); self-hosted
installs have no limit.
