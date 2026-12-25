# Changelog

All notable changes to this project will be documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [2.12.1] - 2026-12-25
### Changed
- The explanation of **Demonstrable** is shown once, in the help box of the Standards screen, instead of repeating it in
  every standard card. The per-card line with the counts stays. No behavior, API or data changes.

## [2.12.0] - 2026-12-25
### Added
- **Evidence indicator per area in the Standards screen.** Each covered area shows **Demonstrable** (every treated risk
  is supported: closed, accepted with a current acceptance, or in treatment with a recorded review whose next date has
  not passed and at least one non-cancelled action with a started or closed linked ticket or project task) or
  **Without support**, and under the risk it says what is missing (**Missing review** or **Missing registered work**).
  A line above the table adds up both, with a short help text. It is a guide for the audit, not a compliance measure.
- **API fields** on `GET /Standards/{key}/Coverage`: `evidence` per area, `gaps` per risk and `evidence_summary`.
- The coverage states and the figures of 2.11.0 do not change. ISO 27001 stays managed in GRC Manager, which is not
  touched. No database changes and no new rights.

## [2.11.0] - 2026-12-23
### Added
- **Dashboard block "Coverage by standard".** One bar per active standard with how many areas or controls are fully
  covered, partially covered or not covered, linked to the detail in the Standards screen.
- **ISO 27001 coverage by Annex A theme.** Calculated from the effectiveness tests of GRC Manager (full: the last test of
  the control was effective; partial: it has tests but the last was partial or ineffective; none: no test). It appears in
  the Standards screen and in the dashboard only when GRC Manager is active and the user can read it; otherwise the
  ISO 27001 row is simply absent. GRC Manager stays the source of truth: ERM reads, never writes, and does not compete
  with it. "By effectiveness tests" is not a compliance or implementation measure.
- **API route** `GET /ERM/Standards/Overview` (filter `entities_id`): one row per active standard with `full`, `partial`,
  `none` and `total`, and `themes` only for the GRC row.
- No database changes and no new rights.

## [2.10.1] - 2026-12-23
### Changed
- **Standards screen with no active standard.** Instead of a single grey line, it shows a highlighted notice that explains
  that standards start switched off in every entity, with an **Activate standards** button that opens the Corporate risks
  tab of the entity (or, without the configuration right, who to ask).
- Corrected the 2.10.0 entry below: linking a risk to standard areas needs the right to edit the risk's assessment, not
  only to accept it (the check was already enforced in 2.10.0).

## [2.10.0] - 2026-12-21
### Added
- **Standards catalogue.** New screen **Corporate risks (ERM) > Standards**: for each standard active in the entity, a card
  with the number of areas uncovered, at risk and covered, and a table of areas with their linked risks and how many are
  treated, untreated or pending. It answers which areas of ISO 9001, 37001, 37301 and 26000 (and your own standards) are
  covered by treated risks and which are left uncovered. Only risks the user can read are counted or listed. Filter by
  entity.
- **Shipped content** in Spanish, English and Brazilian Portuguese: 10 to 11 thematic areas for each of the four standards,
  with summaries in our own wording. **ERM stores no text of any standard**: only the number and public title are quoted,
  no clause numbering is used (an automated test enforces it) and the screens and documentation say that the content is a
  draft to be validated by someone who knows the standard and a guide that does not replace it. ISO/IEC 27001 appears as
  a card **Managed in GRC Manager**, with no areas of its own and a link to GRC Manager only if it is active and the user
  may view it.
- **Standards tab in each risk.** Linked areas (removable), areas suggested from the category of the risk (a proposal:
  nothing is linked until the person confirms it) and a manual picker. Changing links needs the right to edit the risk's assessment (a profile that can only accept risks cannot change them).
- **Activation by entity** in the "Corporate risks (ERM)" tab of the entity, with inheritance (Inherit, On, Off): a
  sub-entity can switch off a standard its parent switched on. Standards start inactive. Same right as the review policy
  (no new right); each change is logged in the entity history.
- **Own standards** (for example occupational safety): key, name, comment and up to 40 areas with a summary of up to 280
  characters and suggested categories, shared with sub-entities if wished; the key is unique along the entity tree.
  Deleting one removes its areas, activations and risk links, after a confirmation.
- Coverage rules: a risk is treated when it is closed, accepted with a valid acceptance, or in treatment with at least one
  action; untreated when it is in treatment without actions, has an expired acceptance, or is identified or assessed with a
  high or critical level; otherwise pending. An area is uncovered (no risks), at risk (some untreated) or covered.
- High-level API: `GET /Standards`, `GET /Standards/{key}/Coverage`, `GET`/`PUT /Risk/{id}/StandardAreas` (replaces the
  set; a simulation by default) and `GET`/`PUT /Entity/{id}/Standards`. Own standards are not managed through the API.
- Four new tables: `glpi_plugin_erm_standards`, `glpi_plugin_erm_standardareas`, `glpi_plugin_erm_standardsactive` and
  `glpi_plugin_erm_risks_standardareas`. The update creates them and changes nothing existing.
- Contextual help and documentation (user manual, administration guide, API guide, quick guides, change control,
  security review) in Spanish and English; user manual, administration guide and quick guides also in Brazilian Portuguese.

### Security
- No new profile right: seeing the screen needs to read risks, linking a risk needs the right to edit its assessment, activating
  standards and defining own ones needs the ERM configuration right on the entity. Service and AI accounts are not given
  anything to accept risks through these routes.

## [2.9.1] - 2026-12-21
### Added
- **Type of risk in the self-service report.** The "Report a risk or an incident" form has a new optional list "Type
  of risk" (the taxonomy roots and the operational categories, "I don't know" first). It is stored with the report,
  shown to the reviewers in the inbox and pre-fills the category when the report is registered as a corporate risk.
  When GLPI GRC Manager is active, "Technology and information security" is not offered and the form shows the link
  "Is this an information security issue? Report it here" to GRC Manager's own self-service report, only to users who
  hold its report-risk right. Without GRC Manager every category is offered and there is no link. A value that is not
  offered is stored as empty. New nullable column `glpi_plugin_erm_concerns.category_key`, added by the plugin update.

## [2.9.0] - 2026-12-21
### Added
- **Neglected risks.** New screen **Corporate risks (ERM) > Neglected risks** with the risks nobody is treating, most
  urgent first, with the reason in plain language, the days, the deadline and the escalation level reached, and filters
  by entity, level and reason. Four reasons: stuck in the current status, review overdue, treatment action overdue or
  without a responsible, and high or critical impact in "Assessed" status with no action. Closed and accepted risks
  never count. Nothing is stored per risk: the age is computed on every query (the status entry comes from the GLPI
  history, in one query for all the risks).
- **Deadlines matrix** in the "Corporate risks (ERM)" tab of each entity: days by residual level (else inherent, else
  medium) and root category, with a general row, inheritance between entities and a range of 1 to 365. Starter values:
  Critical 7, High 15, Medium 45, Low 90 days. Same right as the review policy; each change is logged in the entity
  history. Levels 1, 2 and 3 are reached at 1, 2 and 3 times the deadline, counted from the start of each reason.
- **Escalation.** Level 1 tells the owner; level 2 the owner and the responsible group, else the owner's supervisor,
  else the Committee; level 3 the Committee (users holding the accept right through a non-Super-Admin profile). Nobody
  is notified of a risk they cannot see. The same level and reason is not repeated within 7 days and a lower level is
  never sent after a higher one in the same episode. Each notice is recorded in the new table
  `glpi_plugin_erm_escalations` and in the history of the risk. New daily automatic action `ermescalate` and new
  notification event `erm_escalation`.
- The screen shows, to whoever holds the configuration right, a preview of the notices the next run would send.
- High-level API: `GET /Risk/Neglected`, `POST /Risk/Neglected/Escalate` (a simulation by default; the real run needs the
  ERM configuration right on every entity that would be notified, never the accept right), and `GET`/`PUT
  /Entity/{id}/NeglectPolicy`. New table `glpi_plugin_erm_neglectpolicies`.
- Contextual help (guides, glossary and FAQ) and documentation (user manual, administration guide, API guide, quick
  guides, change control, security review) in Spanish, English and Brazilian Portuguese.

### Changed
- **Administrator step.** The escalation notification is created **inactive**: for e-mails to leave, enable it in
  Setup > Notifications > Notifications (and GLPI notifications and e-mail). While it is inactive nothing is sent and
  nothing is recorded as sent. Because ages count from the start of each reason, the first run after enabling it can
  notify the whole backlog at the level each risk has already reached: enable it deliberately, after checking the
  preview. An update of the plugin creates the tables, the automatic action and the notification, and never touches an
  existing notification.

### Security
- A real escalation through the API never uses the right to accept risks, so service and AI accounts, which must not
  have it, cannot be given a way to accept anything through it. Service and AI accounts are never part of the Committee
  as long as they are not granted that right; Super-Admin profiles are not used as a Committee fallback.

## [2.8.0] - 2026-12-20
### Changed
- ERM now reads GRC Manager only through its documented integration surface (its classes, `canView()` and
  `can(READ)`, `Control::getLinkedRisks()` and `ControlTest::getForControl()`), never through its tables. The
  controls of each risk need **GRC Manager 2.113.0 or later**; with an earlier version those controls are hidden, while
  the integrated map and the GRC Manager risks keep working.
- The owner of supplier risks is no longer shown in the integrated map (it is not a stable GRC Manager field).
- The e-mail alert about failed controls runs with the session of the corporate risk's owner. Risks without an owner
  no longer raise the `control_failed` alert, and neither do risks whose owner cannot see the controls in GRC Manager. The alert depends on the owner's default profile (the one that is
  active in that session) giving access to the controls, in any of the entities of its rights.
- The contract test checks the documented surface (classes, rights, stable fields, values and read methods) instead of
  tables and columns.

### Added
- Links to a GRC Manager business process show its category and its RTO, RPO and MTPD in hours (omitted when 0;
  "Not set" when none is defined). Nothing new is stored in ERM.

## [2.7.0] - 2026-12-18
### Added
- Contextual help on the associated-work screens, the verified-execution card and the FAQ.
- **Work associated to actions.** An action can be linked to GLPI tickets and project tasks (tasks, not whole
  projects) in a new **Associated work** tab; tickets and tasks get an **ERM actions** tab. Links have their own table
  and are listed with their status (not started, in progress, closed, in the trash, deleted from GLPI), due date and
  closing date.
- **Verified execution.** From the linked work ERM computes an execution status (no evidence, planned, in progress,
  delayed, done), five warnings (three of them discrepancies between declared and real work) and whether the work was
  closed on time. It is informational only: it never changes the declared status, writes nothing and leaves no history,
  and the overdue action reminders do not change. It is shown on the action, in the treatment plan, in the action list,
  in the risk's plan summary and in My ERM workspace.
- **Create a ticket from the action**: requester is the creator, assignee the action's owner (dropped with a warning
  if it cannot be assigned), entity of the action, no due date. The ticket and the link are created together or not at
  all. GLPI does not enforce ticket template mandatory fields when the ticket is created by code, and ticket business
  rules can still move it to another entity.
- Dashboard card **Verified execution** (actions with evidence, done on time, discrepancies) with three drill-down
  filters, and a line in the Board report.
- High-level API: `execution` in `GET /Action` and `GET /Action/{id}`, `GET`/`POST /Action/{id}/Item` and
  `DELETE /Action/{id}/Item/{linkId}` (with `dry_run`; `hiddenCount`); new error codes `invalid_itemtype`,
  `invalid_target` and `already_linked`. No route creates tickets.
- Documentation (user manual, administration guide, API guide, quick guides, security review) in Spanish, English and
  Brazilian Portuguese.
- Change control document (`docs/*/change-control.md`): classification of changes, checks before publishing, release, rollback, upgrade guide and compatibility.

### Changed
- Purging a ticket or a project task removes its links to actions and leaves a history line (`<Type> #id`, no title)
  in the action.

### Security
- Who sees what: the computed status and the counters are shown to anyone who sees the action, even if they cannot see
  the linked work; type, title, status and due date of each link only for work they can see, and the high-level API
  hides the rest (it only counts it). The legacy GLPI REST API does the same: its list only has links to work the user can read
  (the others are neither listed nor counted, so they cannot be probed by filtering or sorting), and a link read directly
  omits `itemtype`, `items_id` and the comment of work that is not readable.

### Upgrade notes
- New table `glpi_plugin_erm_actions_items`: run `plugin:install --force erm` after replacing the folder. No data
  migration. It is dropped on uninstall.

## [2.6.1] - 2026-12-17
### Security
- The integrated risk map, the Board report and the control feed on the risk form now follow the section rights of GLPI
  GRC Manager: each source (ISMS risks, supplier risks, controls) is read only when GRC Manager itself lets the user
  view that class. Before, a single GRC Manager right was checked, so a user could see data that GRC Manager protects
  with another right, or lose data they were entitled to. ERM no longer names GRC Manager rights, so sections that
  GRC Manager splits later are followed without a change in ERM. No schema change.

### Fixed
- If a table or column of GRC Manager that ERM reads is missing, that source is left out instead of raising an error.
- The integrated map says when only some GRC Manager sources are available to the user.

### Added
- Contract test of what ERM assumes about GRC Manager (plugin key, classes, tables, columns, test results, level
  names, rights); it runs only when GRC Manager is installed in the test instance.

## [2.6.0] - 2026-12-16
### Added
- ERM in GLPI's **high-level API** (prefix `/ERM`, OAuth scope `api`, OpenAPI generated by GLPI): lists and items of
  risks, actions, KRIs, loss events and categories, reviews of a risk, measurements of a KRI, `ReviewCompliance`
  (reviewed, on time, `lateReviewIds`, `notCurrentIds`) and the review policy (matrix, starting points).
- Writes through the API: create and change risks and actions, record reviews and KRI measurements, save the review
  policy and bring reviews forward. Every write can be simulated with `dry_run` (in `BringForward` the default is a
  simulation) and answers `{ok, dryRun, id, errors[{code, field, message}], warnings}` with stable error codes.
- The API follows the rights of the screen: "see own", entities, and the `GLPI-Profile` / `GLPI-Entity` headers. Nobody
  sees or changes through it what they could not on screen; no response carries ids of risks the user cannot see.
- Setting **Allow accepting risks through the API** (root entity ERM tab, off by default, logged in the entity history,
  stored in its own table so that no API can change it).
- API guide in Spanish, English and Brazilian Portuguese (OAuth client, service accounts, routes, `dry_run`, error code
  table, examples).

### Changed
- **Behaviour change of the legacy API (`apirest.php`) and the high-level API (GraphQL only reads): accepting a risk (putting
  or taking away the status "Accepted") or changing the validity of an acceptance is refused with the code
  `acceptance_not_allowed` unless "Allow accepting risks through the API" is on.** The screen is not affected. The
  automatic revocation of an acceptance still applies and is reported as the warning `acceptance_revoked`.
- **`event_review_days` is validated (1 to 365) whoever writes it**, so the legacy API rejects out-of-range values too.
- Strict validation (unknown or read-only fields, values out of list, related records the screen would not offer) only
  applies to the `/ERM` routes; screen and legacy API keep their behaviour otherwise.
- A review can only be recorded on a risk the user can see (also through the model, not only the screen).

### Fixed
- The review policy screen, its starting points and its messages showed categories of other entities (names and ids
  outside the entity); only the categories the entity can use are listed now.

### Security
- Risk acceptance through any API is off by default (see Changed); the option can only be changed on screen with the
  configuration right on the root entity. The Risk Committee profile has that right.
- Service and AI accounts must not be given the "Accept risks" right (documented in the API guide).

### Upgrade notes
- New table `glpi_plugin_erm_settings`: run `plugin:install --force erm` after replacing the folder.
- The option to accept through the API starts **off**, on a new installation and on an upgrade: integrations that
  accepted risks through the legacy API will start receiving `acceptance_not_allowed`.
- Known limits of the API: parameters repeated in the URL are not detected; a simulation does not undo calls that other
  plugins make from their hooks and it consumes ids.

## [2.5.0] - 2026-12-16
### Added
- Review policy: months between reviews (1 to 36) per root risk type and level, set in the entity's ERM tab and inherited
  down the entity tree (closest category, then closest entity, then the general row, then the starter values). Starter
  values, for low/medium/high/critical: Financial 12/6/3/3; Operational 12/12/6/3; Compliance and Fraud 12/6/3/3;
  others 12/12/6/6. Needs the ERM configuration right; changes are logged in the entity history.
- Three-step wizard with the starting points Standard, Demanding (half, rounded down, at least 1 month) and Annual.
- "Bring those dates forward": preview, confirm, entity and sub-entities; risks the user cannot update are skipped and
  reported.
- "Why this date" explanation on the risk form and the Reviews tab.
- Quality warning "review date beyond the policy", shown only after the entity or a parent saved a policy.
- Dashboard card "Reviews up to date" (current review date; reviews done on time in the last 12 months), both numbers
  with drill-down; onboarding step "Set the review policy".
- CI: integration job on a real GLPI 12 and MySQL, with an uninstall/reinstall check; every Twig template is compiled;
  documentation must exist in all languages.

### Changed
- **Automatic review dates, also without a saved policy (the starter values apply).** A new risk with a level gets a
  date; a worse level or the first evaluation brings it forward; linking a loss or near-miss event that happened on or
  after the last review brings it forward to at most today plus N days (per entity, default 30). Gains never do.
  Automatic changes only move dates earlier and each one is written to the risk history with the rule applied.
- Recording a review proposes the next date from the policy; left empty, the policy date is used.
- Documentation reorganised into `docs/es`, `docs/en` (full) and `docs/pt_BR` (manual, administration and quick guides).

### Upgrade notes
- New table `glpi_plugin_erm_reviewpolicies`; new columns `entityconfigs.event_review_days` and `reviews.due_date`.
- The upgrade changes no existing review date and raises no new warning until a policy is saved.
- Reviews recorded before 2.5.0 have no stored due date: the previous review's next date is used instead, and a risk's
  first review counts as on time.

## [2.4.0] - 2026-12-16
### Added
- CI: `tools/check_mo.py` verifies that each compiled `.mo` catalogue matches its `.po`; Dependabot for GitHub Actions and Composer; `CODEOWNERS`.
- Portuguese (Brazil) translation: `locales/pt_BR.po`/`.mo` (from `tools/translations_pt.py`), help content and risk
  library (`data/help/pt.json`, `data/risk-library/pt.json`), selected for any `pt_*` GLPI language.
### Security
Fixes for the external security review (issue #1), access control and cross-entity disclosure:
- Linked GRC Manager control codes and test results are shown only to users with the GRC Manager read right and
  only for controls they can see; the daily alert e-mails carry a count, not control codes (finding 1).
- The new AI assessment form no longer shows the name of an AI system the user cannot see (finding 2).
- Trashing and purging a risk requires being able to see it, so "See own" cannot delete risks it cannot see (finding 7).
- The "Related items" tab of a risk lists only objects the viewer can see (finding 8).
- Linked objects (risk and event links, loss-event sources, GRC controls, AI systems) are checked with the type
  right as well as item visibility (`can(READ)`), not only `canViewItem()`.
- An accepted risk whose assessment, economic impact, treatment decision or owner changes loses its formal
  acceptance (back to "Assessed") and must be accepted again by the Risk Committee (finding 5).
- Segregation of duties on acceptance now excludes everyone the risk is "own" for: owner, members of the responsible
  group and responsibles of its actions and KRIs, on the values after the update; the list of possible acceptors
  excludes them too (finding 6).
- Uninstalling also deletes the notes (`glpi_notepads`) of risks, events and AI systems and the history, document
  links and display preferences of indicators, AI assessments, reviews and concerns, so an id reused after a
  reinstall cannot inherit them (finding 3). The role profiles are kept on purpose and now get their default rights
  back on reinstall when they have no plugin right rows left.
- The 1.9.0 migration back-fill uses `$DB->update()` instead of raw SQL (finding 4).
### Quality
Notes of the external review: short labels of the rights matrix through gettext; request values posted as arrays no
longer raise a TypeError in risk and review validation (`Validator::inSet`); Super-Admin acceptors are identified by
right, not by profile name; purging a risk removes its alert throttling rows and those of its actions and
indicators; creating a risk from an AI assessment re-checks "approved with a medium or higher impact" on the server;
appetite changes and report reviews leave an entry in the history; comments in English.
### Fixed
- pt_BR catalogue regenerated for 2.3.3 and with the Portuguese plural rule (`n > 1`); other `pt_*` locales no longer get Portuguese help content without a catalogue.
### Planned
- Notifications (review due, KRI alert, overdue actions) and PDF report for the Board.

## [2.3.3] - 2026-12-11
### Changed
- The plugin always has its own top-level menu, "Corporate risks (ERM)", even when GLPI GRC Manager is active; it no
  longer shares GRC Manager's menu, so it is clear they are different profiles. Without GRC Manager the menu was
  called "Corporate GRC"; it now uses the same name.

## [2.3.2] - 2026-11-22
### Fixed
- Section titles of the risk, loss event, AI system and AI assessment forms were placed next to the previous field
  (for example "Existing controls and residual risk" in the right column); each title now takes its own line.

## [2.3.1] - 2026-11-22
### Changed
- Risk form, "Treatment and acceptance": new "Who does what" summary (the risk owner accountable for the treatment and
  each action with its responsible, due date and status, with a link to the treatment plan).
- Formal acceptance in plain words: who accepted and until when; "does not apply" when the decision is not "Accept";
  when pending, who can accept it (users with the "Accept risks" right in the entity, never the risk owner).

## [2.3.0] - 2026-11-22
### Added
- "Getting started" checklist on the dashboard for ERM administrators (impact criteria, appetite, profiles assigned,
  first risks, assessments, KRIs, first review, first snapshot, notifications), computed from the data; it disappears
  when complete (pure Onboarding class).
- Risk management methodology PDF generated from the configuration in force (scales with the economic criteria,
  matrix, appetite and tolerance by category, roles, acceptance, monitoring, reporting, quality criteria), from the
  dashboard, Reports and Help.
- "Help and glossary" page: what to do by role (the active ERM role profile is highlighted, "Guide for my role" in
  My ERM workspace), glossary in plain language with examples and FAQ; content in data/help/{es,en}.json.
- Documentation: quick guides by role, end-to-end case and FAQ in the user manual.
- 96 unit tests.
### Fixed
- Board report and staff reports failed when the active entity was a sub-entity (recursive entity restriction on
  tables without is_recursive).

## [2.2.0] - 2026-11-22
### Added
- Risk wizard: guided registration in five plain-language steps (what could happen, why and what it would cause, how
  likely and how serious without controls, what protects us today, what we are going to do), with the economic
  criteria of the entity in the impact answers; it creates the risk and its first treatment action.
- Risk library: 25 ready-to-adapt templates of a contact center with financial clients and AI services (operations,
  people, suppliers, continuity, data protection, consumer protection, fraud, reputation, finance, strategy, AI and
  climate), with causes, consequences, usual controls and KRIs, in English and Spanish (data/risk-library).
- Access to the wizard and the library from the dashboard, the new risk form and "My ERM workspace".
- Internal keys for the standard risk categories (set on creation, recognised by name on existing installations).
- Unit tests for the wizard mapping and the library content (91 tests).

## [2.1.0] - 2026-11-22
### Added
- Guidance for users who do not know the methodology:
  - plain-language help with examples on every field of the risk form; the impact help shows the economic criteria
    of the entity;
  - collapsible "What is this for?" boxes on the risk form, treatment plan, KRIs, loss events, reviews, related
    items, AI impact assessments and dashboard;
  - empty states that explain what to add.
- Methodology quality checks (13 rules, ISO 31000): suggestions on the risk form (risk not written as an event,
  missing causes or consequences, no owner, not assessed, residual above inherent, residual reduced without
  controls, target above residual, mitigation without actions, acceptance without justification, outside appetite
  without decision, review missing or overdue) and "With quality suggestions" on the dashboard with drill-down.
- Unit tests for the quality checks (89 tests).

### Changed
- The AI root category is identified by an internal key instead of a marker in its comment (which was visible to
  users); existing installations are migrated.

## [2.0.3] - 2026-11-22
### Changed
- Without GLPI GRC Manager, the plugin's own top-level menu is called "Corporate GRC"; its first entry opens the
  dashboard.

## [2.0.2] - 2026-11-22
### Security
- REST API lists of KRIs, measurements, reviews and links (tables without their own entity) only return the rows of
  the risks and events the user can see, also for "see own" profiles.
- Links between risks or loss events and other items: item-level rights follow the risk or the event (view, create,
  update, delete) and only their comment can be changed.
- A KRI or a measurement cannot be moved to another risk or KRI; risks, loss events, AI systems and entity settings
  cannot be moved to an entity the user has no access to.
- Staff risk reports can only be created and reviewed through their workflow (not with a generic API add/update).
- The automatic KRI action never runs a saved search of a disabled or deleted user.
- Security review document: docs/revision-seguridad.md.

### Changed
- Without GLPI GRC Manager, ERM has its own top-level menu "Corporate risks (ERM)" instead of adding its entries to
  "Management".

## [2.0.1] - 2026-11-22
### Security
- The list of editors of an AI impact assessment is stored in a TEXT column and an update that would exceed it is
  refused, so it can never be truncated (which could allow an editor to approve).

## [2.0.0] - 2026-11-22
### Added
- AI governance (ISO/IEC 42001, EU AI Act):
  - AI system inventory: purpose, type, deployment, provider and model, owner, personal and sensitive data, affected
    people, human oversight, AI Act role and class, lifecycle status; documents, notes, history and corporate risks.
  - AI impact assessment (42001 6.1.4 / 8.4, ISO/IEC 42005 criteria): nine dimensions (bias, privacy, transparency,
    security, reliability and hallucinations, human oversight, misuse, societal impact, legal) with score and
    rationale, overall level, mitigations and residual impact, next assessment. Draft, submitted, approved or
    rejected; submitted and approved assessments are read only, and nobody who wrote or edited an assessment may
    approve it (editors are recorded). A corporate risk can be
    created from an approved assessment.
  - Governance gaps: systems in development or production of limited or high AI Act class without a current
    approved assessment, and prohibited practices; AI governance card on the dashboard.
  - "Artificial intelligence" risk category branch (created on update).
  - New right "AI systems and impact assessments" (`plugin_erm_ai`) with "Approve assessments", and new role profile
    "ERM - AI officer"; existing role profiles get the AI right of their role.
- Risk reports from the staff: any user, also from the simplified interface (new menu entry), reports an incident, a
  near miss or a risk; the risk team turns it into a loss event or a corporate risk, or closes it with a comment;
  the reporter follows the status in "My reports". Pending reports are shown on the dashboard.
- Unit tests for the AI impact rules (86 tests).

### Fixed
- Purging a risk or a loss event left its links in the database (and a warning in the GLPI log); purging a linked
  GLPI object (ticket, problem, change, supplier...) now removes its links to risks and loss events.

## [1.9.2] - 2026-11-21
### Security
- The saved search of an automatic KRI is also validated when only the saved search is changed (for example through
  the API).

## [1.9.1] - 2026-11-21
### Security
- An automatic KRI can only use the user's own saved searches (users with the ERM configuration right can use any
  visible one): the automatic action runs the search with the rights of its owner.

## [1.9.0] - 2026-11-21 (not released, superseded by 1.9.1)
### Added
- Formal acceptance with validity: "Acceptance valid until" (12 months by default), set only by the acceptance right;
  extending it records a new acceptance (who and when, never the risk owner). Alerts when it expires within 30 days
  or has expired; "Acceptances to renew" on the dashboard with drill-down. Existing acceptances are migrated.
- Tests of the ISMS controls (GLPI GRC Manager, read only): the risk form summarises the last test of the controls
  linked to the risk or to its linked ISMS risks (effective, partial, ineffective, not tested); daily alert when a
  control failed its last test.
- Automatic KRIs: a KRI can take its value from a GLPI saved search (number of results), measured by the automatic
  action "ermkri" according to its frequency (with the rights of the saved search owner) or on demand.
- Quantitative analysis: expected annual loss according to the assessment and to the loss history, and Monte Carlo
  simulation of the annual loss (median, P90, P99) on the loss events tab; portfolio expected annual loss on the
  dashboard.
- Unit tests for acceptance validity, control evaluation and quantitative analysis (82 tests).

## [1.8.1] - 2026-11-21
### Security
- A manual snapshot only replaces the snapshot of the user's active entities (the automatic action still covers all
  entities).
- Users who only see own risks only see the number of their own risks in the list of snapshots.

## [1.8.0] - 2026-11-21 (not released, superseded by 1.8.1)
### Added
- Board report (ISO 31000 6.7) as PDF: executive summary with the variation against a previous quarter, changes
  (risks that increased, decreased, are new, went outside or came back within the appetite, closed), residual heat
  map, risks outside the appetite, top 10, treatment, losses and the integrated view.
- Quarterly snapshots of the risk profile: automatic action "ermsnapshot" (first run of each quarter) or manual
  snapshot from the report page.
- Integrated risk map: corporate risks together with the ISMS and supplier risks of GLPI GRC Manager by level, the
  high and critical risks of all sources, and a coherence check (corporate risks assessed below their linked
  risks). GRC Manager data is only read, when the plugin is active and the user may see it.
- Unit tests for periods, snapshot comparison and consolidation (77 tests).

## [1.7.1] - 2026-11-21
### Added
- Notice to the risk owner when a treatment action is completed (not when the owners completes it); when it was the
  last open action, it also says whether the risk reached its target. New notification "A treatment action of your
  risk has been completed".

## [1.7.0] - 2026-11-21
### Added
- Ready-to-assign role profiles created at installation: Risk manager, Risk owner, Treatment responsible, Risk
  Committee and Internal audit. They use the standard interface without any inventory right (risk management only)
  plus the minimum GLPI rights each role needs (documents, knowledge base, and tickets/problems/changes read access
  to link incidents for the manager, owners and audit). Each profile is created once, recognised by a marker in its
  comment, and never modified afterwards.

### Changed
- When installed from the command line, texts (taxonomy, profiles, notifications) are created in the default
  language of GLPI.

## [1.6.0] - 2026-11-21
### Added
- Target risk (probability, impact, level and date to reach with the treatment).
- Risk reviews (ISO 31000 6.6): each review keeps a snapshot of the assessment, conclusion, participants (6.2
  consultation) and next review date; reviews cannot be modified. "Evolution of the risk" chart (inherent, residual
  and target over time).
- Treatment effectiveness (6.5): plan progress and residual vs. target (target reached, in progress, plan completed
  without reaching the target, above target without plan), on the treatment tab, the dashboard and the drill-down.
- E-mail notifications (GLPI notifications, "Corporate risk" type):
  - immediate notice when a risk is assigned to its owner and when a treatment action is assigned;
  - daily digest per risk (automatic action "ermalerts"): actions overdue or due within 7 days, review overdue or due
    within 14 days, residual above appetite or tolerance, KRIs in alert or with a pending measurement, treatment
    completed without reaching the target and assessment below the loss history. Each alert is repeated at most
    once a week. Recipients: risk owner, responsible group, action and KRI responsibles (configurable).
- Unit tests for treatment evaluation and alert rules (74 tests).

## [1.5.1] - 2026-11-21
### Security
- The loss history statistics of a risk only use events of the entities visible to the user.

## [1.5.0] - 2026-11-21
### Added
- Loss event database (ISO 31000 6.4.3, Basel / BCRA operational loss data): losses, near misses and unexpected
  gains with occurrence and detection dates, root cause, gross loss, recoveries and net loss; documents, notes and
  history. New right "Loss events and incidents" (`plugin_erm_event`).
- Events are linked with corporate risks and with GLPI tickets, problems and changes; an event can be recorded
  directly from a ticket, problem, change or risk (prefilled).
- Economic impact criteria per entity (minimum net loss of each impact level), inherited by sub-entities.
- "Assessment vs. loss history" on each risk: annual frequency of loss events over the last 3 years, annual
  probability (Poisson) and largest loss, compared with the assessed probability and impact.
- Dashboard card with the risks underestimated according to their history (drill-down) and net losses of the last
  12 months.
- Unit tests for loss statistics (69 tests).

## [1.4.1] - 2026-11-21
### Security
- Treatment actions can no longer be moved to another risk or entity through a crafted request; their entity is
  always taken from the risk, and adding an action to a risk that cannot be viewed is rejected.
- The drill-down list ignores an entity filter for entities the user has no access to.

## [1.4.0] - 2026-11-21
### Added
- Dashboard drill-down: every figure (level cards, heat map cells, categories, per entity counters, outside
  appetite, KRIs in alert) opens the list of the risks behind it.
- Action plan register: all treatment actions of the visible risks in the GLPI search engine (filters, export,
  saved searches) with their own form and history; "See all action plans" from the dashboard.
- "My ERM workspace": my pending actions (quick status update), the KRIs I measure (next measurement and quick
  value entry) and the risks I own with their next review.
- Unit tests for drill-down filters and measurement schedule (57 tests).

### Changed
- Treatment actions store the entity of their risk (migrated automatically).

## [1.3.0] - 2026-11-20
### Added
- Multi-company support: "Corporate risks (ERM)" tab on entities with a risk code prefix and appetite/tolerance
  overrides per category; both are inherited by sub-entities.
- Risk codes numbered per entity (`PREFIX-001`), unique within the entity.
- Dashboard "Risks by entity" breakdown when several entities are visible (consultant view), with links to the
  filtered register.
- PHPUnit unit tests (numbering, appetite resolution, scales, validation) run in CI.

## [1.2.0] - 2026-11-20
### Added
- Internationalization: English source strings through gettext (`erm` domain), `locales/erm.pot` template and
  Spanish translations (`es_AR`, `es_ES`). Tools `tools/extract_locales.py` and `tools/build_po.py`.
- Continuous integration (GitHub Actions): PHP syntax, PSR-12 (phpcs), PHPStan level 5 against GLPI 12, locales check.
### Changed
- Default taxonomy is generic (not industry specific) and created in the language of the installing user.
- Impact scale and amounts no longer hard-code a currency; numbers use the user number format.
- Code style aligned with PSR-12; code comments in English.
### Removed
- Legacy `front/category*.php` files: GLPI 12 serves plugin dropdowns through its generic controllers
  (removes the "Unexpected output detected" warnings).
### Fixed
- Tab handlers check the item type before using it (PHPStan findings).

## [1.1.1] - 2026-11-20
### Security
- Input validation for dates, decimals, scale ranges and mandatory fields (risks, actions, KRIs, measurements).
- Linked items must exist and be visible to the current user.
- Table removal on uninstall through the native `DBmysql::dropTable()` API.
- Marketplace auto-install disabled (`plugin_erm_options`).
### Changed
- GPL-3.0-or-later license headers in every source file.

## [1.1.0] - 2026-11-20
### Added
- Role based access model: `plugin_erm` (read all / read own, update / update own), `plugin_erm_treatment`,
  `plugin_erm_config` and `plugin_erm_accept`. Search, dashboard and selectors filtered for "own only" profiles.
- Formal risk acceptance with segregation of duties (the risk owner cannot accept their own risk).

## [1.0.0] - 2026-11-20
### Added
- Enterprise risk register with configurable category tree, 5x5 inherent/residual assessment, economic impact,
  velocity, trend, appetite and tolerance per category.
- Treatment plans, key risk indicators with history, related items (GLPI and GRC Manager objects).
- Dashboard with inherent/residual heat maps, exposure per category, out-of-appetite risks, overdue actions and KRI alerts.
