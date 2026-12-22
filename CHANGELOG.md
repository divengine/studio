# Changelog

All notable changes to Divengine Studio are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Version
numbers follow the policy in [docs/releasing.md](docs/releasing.md#versioning-and-compatibility).
No release has been published yet; everything below is on `main`. The first pre-release
is planned as `0.1.0-alpha1`, with its functional scope frozen to what is listed under
**Unreleased** (see the milestone and [docs/releasing.md](docs/releasing.md)).

## Conventions

- Add an entry under **Unreleased** in the same pull request as a user-visible change.
- Group entries under **Added**, **Changed**, **Deprecated**, **Removed**, **Fixed** and
  **Security**. List upgrade steps under **Upgrade notes** and open problems under
  **Known limitations**.
- Write for site operators and users: what changed and what they need to do, with the
  issue or pull request number.
- When a release is approved, the **Unreleased** section becomes
  `## [x.y.z-stage] - YYYY-MM-DD` and a new empty **Unreleased** section is started.

## [Unreleased]

### Added

- Distribution on Drupal 11 with PostgreSQL: artifacts with revisions, moderation and
  per-type permissions; configurable trace link types and trace links between
  artifacts, diagrams and content.
- Diagram modeler platform with BPMN 2.0 (bpmn-js) and UML (PlantUML in the browser)
  notations, safe SVG previews, element links to Drupal entities, and diagrams embedded
  in formatted text through a CKEditor 5 button.
- Unified Process (`divengine_process`): Developments with phases, iterations,
  milestones, roles, business and system model, activities, work products, change
  requests, readiness, baselines and **My work**.
- Test management (`divengine_qa`): plans, suites, cases, steps, runs with frozen
  snapshots, results, evidence, QA Issues, dashboard and reports.
- Project management and time tracking: projects, subprojects, tasks on Kanban boards,
  timesheets, timer and weekly grid.
- Discussions with attachments on every record, a knowledge base with `[[CODE]]` links,
  Code Source (Git repositories), database schema snapshots and evolution, and
  language-neutral code documentation with a publishing API.
- Studio workspace theme and the **Studio Manager** role.
- Optional MCP server (`recipes/divengine_studio_mcp`) with token authentication and
  `drush divengine:mcp-setup`. The token's service account only reads.
- OAuth 2.1 for MCP clients (`divengine_mcp_oauth`, ADR-0017): claude.ai, Claude Desktop,
  ChatGPT and other clients connect by URL, register themselves and act as the person who
  authorizes them. They read only, unless that person is an MCP writer (see the
  engineering writes and configured content below). Adds `drupal/simple_oauth`, the
  **MCP user** role and `drush divengine:mcp-oauth-setup`.
- Native web installer: the `divengine_studio_installer` profile is selected
  automatically by `/core/install.php`, has a branded installer theme, an optional
  MCP integration step and finishes at `/studio`; also usable with
  `drush site:install divengine_studio_installer` (#24, #52, ADR-0014).
- `recipes/divengine_studio_base`, re-applied to update existing sites (#53, #54,
  ADR-0015).
- `scripts/check-install-paths.sh`, which verifies the profile with and without MCP and
  the base recipe on a Standard site, each in a new database (#26, #52).
- Community documents, issue forms, pull request template, security policy and pull
  request CI (#34, #35, #36, #37).

- External references (`divengine_external`, ADR-0018, #69): GitHub issues, pull requests
  and commits, or any web link, registered once per Development and traced to
  requirements, decisions and evidence with **Link external work** in a record's Traces.
  Links are read without network access; references follow the visibility of their
  Development and are readable through JSON:API and the MCP `jsonapi_read` tool.

- Optional, read-only GitHub state for external references (#70): with the setting on,
  **Refresh from GitHub** reads the title and state of public issues, pull requests,
  commits, Actions runs and repositories from `api.github.com`, shown as GitHub's state
  on a date. It is off by default and never runs in the background.

- MCP engineering writes (#71, ADR-0019): the AI client of a person with the new **MCP
  writer** role, connected with OAuth and the new `mcp_write` scope, can create and revise
  requirements, decisions and evidence, register external work and link them through
  seven `engineering_*` tools. Writes are revisions by that person, are logged without
  their content, never approve, and stay inside the Developments the person may change.
- External references have a code (`EXT-0001`) that MCP tools and `[[EXT-0001]]` use.
- Administrator-configured content through MCP (#86, ADR-0020): at **Configuration › Web
  services › MCP content**, enable read, create, update and (separately) delete per content
  bundle and choose its writable fields. Clients read with `records_*` tools and MCP writers
  write with `records-write_*` tools; new records are unpublished, owned by the person and
  placed in a Development given by code. Nothing is exposed until configured.

- `THIRD-PARTY-NOTICES.md` and a `PROVENANCE.md` for every bundled browser library, with
  the upstream package, integrity hash and license (#89).

### Changed

- The PlantUML and bpmn-js diagram engines are no longer part of the repository (#89).
  Their licenses (Graphviz code under EPL-1.0 inside PlantUML, and the bpmn.io watermark
  clause) have not been determined compatible with GPL-3.0-or-later. Sites that use UML
  or BPMN diagrams install them with `php scripts/install-engines.php`, which downloads
  the pinned npm packages and verifies every file; see `docs/engines.md`. Without them,
  stored diagram previews are still shown, and the status report says what to install.
- Taking part in a Development is separate from managing it (#84, ADR-0021). Members add
  records, but only the creator, the Responsible and Process Managers edit the Development
  (details, members, Responsible) and its phases, iterations, milestones, role assignments
  and baselines. Starting a Development needs the new **Create Developments** permission;
  changing its creator, Process Manager.
- Drupal core 11.4.10, Gin 5.0.16 and Drush 13.8.0 (#53, #54).
- `recipes/divengine_studio` is now Drupal's Standard recipe followed by
  `divengine_studio_base`, and is only applied to new sites (#54).
- Applying the recipe keeps the site's name (#52).
- Saving an existing trace link always creates a new revision (#21).
- Development, iteration, milestone, activity and change request states change only
  through declared transitions; moderated artifacts follow their workflow (#33).
- Artifact codes are permanent once assigned (#33).
- Deleting a Development that still has dependent records is refused (#33).
- Creating a trace link requires view access to both ends and refuses duplicates,
  cycles in `includes`/`generalizes` and links across Developments (#33).
- QA runs record when their snapshot was taken. A Draft run whose plan has no Ready
  cases says it cannot start until a QA Lead generates its executions (#9).
- Correcting a result of an older QA run keeps its execution date and tester; the
  correction record holds who corrected it, when and why, and the newer run stays the
  case's last result (#9).
- Copying run evidence into a QA Issue is now opt-in, and the form warns that copies are
  shared with the QA users of the Development (#9).

### Fixed

- The first page after installing through the browser could fail with an error 500 on
  PostgreSQL: two requests created the same cache table at once. The installer now creates
  the cache tables before it finishes.
- MCP `engineering_update_artifact` can submit a decision or evidence for review with only
  the Draft and Submit for review transitions: access is checked on the revision as it
  was, and the transition by moderation validation (#83).
- Trace links no longer reveal private endpoints through access checks, queries,
  listings, labels or cached collections (#21).
- Captured baseline content and revisions can no longer be changed or deleted (#21).
- Milestone transitions and baseline capture are committed or rolled back together
  (#33).
- Clean installations: missing Gin blocks and views, the missing Project task form
  display and invalid knowledge article configuration (#25, #52).
- New installations on Drupal 11.4, whose Standard recipe no longer provides the
  configuration Studio's knowledge articles relied on (#54).
- Cron no longer logs `ServiceNotFoundException: mcp.client_message.storage` on every run
  when the MCP integration is installed: Divengine MCP removes the MCP module's cron
  hook, which still calls the message storage that MCP removed with its SSE transport.
- MCP `records_list` accepts an offset of at most 1000. A larger offset made one request
  read and check most records of a configured content type (#86).

### Security

- Gin updated from 5.0.15 to 5.0.16 for SA-CONTRIB-2026-219 (#54).
- Trace endpoint privacy fixes (#21).
- symfony/mime updated from 7.4.19 to 7.4.22 for CVE-2026-45070, email header injection
  through MIME parameter names (#81).
- MCP engineering writes require explicit membership in the **MCP writer** role, also for
  user 1 and administrator roles, which have every permission (#79). The role is read
  from the account on every request.
- Simple OAuth updated from 6.1.3 to 6.1.4 for SA-CONTRIB-2026-296 (CVE-2026-122058), an
  access bypass through consumer settings. The client registration of MCP clients sets no
  privileged consumer setting, so it keeps working without the new **Administer consumer
  access settings** permission. Grant that permission to nobody but trusted administrators.
- Drupal core updated from 11.4.10 to 11.4.12, which brings the Symfony 7.4.23 security
  updates (among them symfony/http-foundation, http-kernel, routing, serializer, validator
  and yaml) and masterminds/html5 2.12.0.
- Drupal core updated from 11.4.12 to 11.4.14 for SA-CORE-2026-017 (remote code execution
  through the installer), SA-CORE-2026-018 (gadget chain) and SA-CORE-2026-019 (site
  takeover through the installer). Twig and twig/html-extra are updated to 3.31.1, and
  symfony/http-foundation, http-kernel, mailer, mime, routing and serializer to 7.4.24 or
  later, for their November 2026 advisories. Run `drush updatedb`: core 11.4.14 has an
  update that fixes sites left in an incomplete installation state. The Drupal Security
  Team also recommends securing the installer on every site, as its advisories describe;
  the README's web server section shows how for Caddy, nginx and Apache.
- Drupal core updated from 11.4.14 to 11.4.15 for SA-CORE-2026-020 (CVE-2026-154269), an
  information disclosure in JSON:API that is being exploited. The MCP integration enables
  JSON:API, so sites with it must update. JSON:API filters and sorts now respect access to
  the entities they reach, and responses no longer list the resources left out for access
  reasons. Symfony is updated to 7.4.27, Guzzle to 7.19.1, guzzlehttp/psr7 to 2.13.8,
  lcobucci/jwt to 5.7.0 and composer/installers to 2.4.0 for their December 2026 advisories.
- Twig updated from 3.31.1 to 3.32.1 for CVE-2026-156285, CVE-2026-156286,
  CVE-2026-156287 and CVE-2026-156288. The most severe, rated high, is a sandbox bypass when
  renders that use the sandbox interleave. Drupal renders every template in a sandbox.
- Knowledge article grants are built when the module is installed, also by the recipes and
  the installation profile, and `drush updatedb` builds them on sites installed before:
  until then, node listings were not filtered by Development. After the update,
  unpublished nodes no longer appear in node listings for people without the bypass
  permission, as with any node access module (GHSA-hmqr-h8vm-v438).

### Upgrade notes

Existing sites are updated with:

```bash
composer install
php scripts/install-engines.php            # if UML or BPMN diagrams are used
vendor/bin/drush updatedb --yes
vendor/bin/drush recipe $PWD/recipes/divengine_studio_base
vendor/bin/drush recipe $PWD/recipes/divengine_studio_mcp   # if MCP is installed
vendor/bin/drush cache:rebuild
```

Sites with MCP get OAuth on that update. Run
`vendor/bin/drush divengine:mcp-oauth-setup --uri=https://your-studio-address` once
afterwards, and give the **MCP user** role to the people who will connect AI clients.

Re-applying `divengine_studio_base` installs External references and grants **Link
external work** to the roles that create trace links (#69).

Re-applying `divengine_studio_mcp` installs MCP engineering writes (#71) with nobody
allowed to write. `drush updatedb` numbers existing external references (`EXT-0001`,
without new revisions). To let someone write from an AI client, give them the **MCP
writer** role; clients they connected before must connect again to get the `mcp_write`
scope.

Re-applying `divengine_studio_mcp` also enables the configured-content MCP plugins (#86),
which expose nothing until an administrator adds a content type at **Configuration › Web
services › MCP content**.

Re-applying `divengine_studio_base` grants **Create Developments** to Content editor
(#84). Members who are neither creator nor Responsible no longer edit a Development, its
members or its process structure, and roles without Content editor (QA-only and custom
roles) no longer start Developments: give the Responsible role, **Create Developments** or
**Administer the Unified Process** where that is wanted. There is no database update.

Do not re-apply `recipes/divengine_studio` to an existing site (ADR-0015).

### Known limitations

The functional scope of `0.1.0-alpha1` is frozen; the items below are known and are not
fixed in it.

- **Diagram engines.** UML and BPMN diagrams need engines that Studio does not include
  (`docs/engines.md`). Operators who serve them to other people should assess the
  engines' licenses for their case; it is not resolved by Studio (#89).
- **Alpha quality.** There is no published release and no compatibility promise between
  commits on `main` yet.
- Only PHP 8.4 and PostgreSQL 16 or later are tested. PHP 8.3 is accepted by Drupal
  but not tested; Studio requires PostgreSQL and other databases are not tested.
- Sites installed before Drupal 11.4 and new sites differ in what Drupal's Standard
  recipe provided (toolbar, Article and Basic page, History). `divengine_studio_base`
  cannot be applied to a site installed with the Minimal profile.
- **Approval is role-based.** Approving a requirement, decision or other moderated record
  needs the workflow's *Approve* transition permission (granted to Content editor and
  Studio Manager) and the right to take part in its Development. Being a Development's
  Responsible does **not** grant approval, and independent approval is **not** enforced:
  a member with an approving role can approve a record they wrote. Development-specific
  approval authority and independent approval are planned for beta (#90).
- **MCP writes are new and security-sensitive.** MCP writers (an explicit role, OAuth
  with the `mcp_write` scope) can create and revise engineering records, register
  external work, link records and write the content bundles an administrator enables at
  **MCP content**. MCP never approves: engineering tools only set Draft, Proposed or
  Review, and configured content is created unpublished. Workflow approval is not an MCP
  action. Nobody is an MCP writer and no content bundle is exposed after installing or
  updating.
- **Not yet tested:** allowed Git roots, pinned references and semantic diffs in Code
  Source, and rollback of PostgreSQL schema imports in Database (#11).
- **CodeDocs at scale:** the documentation browser loads the full unit and symbol lists of
  a snapshot, and MCP CodeDocs output is raw (#22).
- **Concurrency guarantees are partial (#23).** Transitions, baseline capture and trace
  writes take locks inside their transactions, and Development deletion checks dependents
  inside the delete transaction. Not guaranteed: a baseline reads its items in several
  queries under `READ COMMITTED`, so a concurrent publication can produce a mixed-time
  set; a dependent record inserted while a Development is being deleted; trace integrity
  under every concurrent schedule; and anything written with direct SQL.
- **Unresolved third-party licenses (#89):** Graphviz (EPL-1.0), shipped inside
  PlantUML's `viz-global.js`, and the bpmn.io watermark clause of bpmn-js. Their
  compatibility with GPL-3.0-or-later has not been determined. See
  `THIRD-PARTY-NOTICES.md`.
- Trace visibility checks grow with the size of the graph; scaling is to be measured
  in #17.
- CodeDocs publisher permissions and documentation browser queries need bounds (#22).
- Deprecation notices appear in test output: from contributed modules (`jsonrpc`, `key`,
  `simple_oauth`, `consumers`, `mcp`), from core services, and from five places in
  Studio's own code that are to be fixed for beta (#18).
- `scripts/check-install.sh` and `scripts/check.sh` empty the test database they are
  given (#14); use a dedicated database or `scripts/check-install-paths.sh`.
- Mermaid, DMN, CMMN, IFML, ArchiMate and Excalidraw notations are planned, not
  implemented.
- The nginx example in the README has not been verified on a running nginx server.

[Unreleased]: https://github.com/divengine/studio/commits/main
