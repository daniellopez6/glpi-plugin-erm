# Security review - ERM

Self-review of 2.0.2 (2026-11-22) and external review of 2.3.2 carried out by the GLPI catalog team
([issue #1](https://github.com/daniellopez6/glpi-plugin-erm/issues/1)), with its fixes in 2.4.0. Last updated:
2026-12-17 (work associated to actions, 2.7.0). Scope: all of the plugin's code (`setup.php`, `hook.php`, `src/`, `front/`,
`templates/`).

## Method

1. **Search for risk patterns**: hand-built SQL, unescaped output, dangerous functions (`eval`, `exec`, `unserialize`,
   dynamic `include`), file and network handling, use of request global variables.
2. **Authorization review** of the 17 web controllers and of each class when used through **GLPI's REST API** (which
   does not go through the controllers): create, read, list, update and delete.
3. **Review of business rules with security impact**: segregation of duties (risk acceptance, approval of AI
   assessments), scope by entity and by "see only own", automatic tasks that switch session.
4. **Dependencies**: `composer audit` and the contents of the installed package.
5. **Verification on a real instance** (GLPI 12.0.2) with users of different profiles.

## Overall result

| Area | Result |
|---|---|
| SQL injection | No findings. All queries use GLPI's query builder (escaped parameters); the only literal SQL is the fixed installation DDL. |
| XSS | No findings. Twig templates escape by default; every `\|raw` receives HTML generated with escaping (GLPI badges, links and dropdowns). E-mails are escaped by GLPI's notification engine. The PDF escapes every value. |
| CSRF | No findings. All actions are POST and GLPI 12 validates the CSRF token of every request on its own (GLPI 12 no longer uses the `csrf_compliant` declaration). GETs only read. |
| Dangerous functions, files, network | Not used. There is no file upload of its own (GLPI's documents are used). |
| Authorization in the web interface | Correct: each controller checks the right and the entity before acting. |
| Authorization through the REST API | **Findings fixed in 2.0.2** (see below). |
| Segregation of duties | Correct and tested: nobody linked to the risk (owner, responsible group, people responsible for its actions and KRIs) accepts it, and a change to what was accepted voids the acceptance; whoever writes or edits an AI assessment does not approve it; submitted or approved assessments and reviews are not modified. |
| Dependencies | No runtime dependencies. `composer audit`: no known vulnerabilities in the development ones, which are not included in the package. |
| Secrets | The repository is checked before every release (passwords, tokens, internal addresses). |

## Fixed findings

| # | Finding | Severity | Fix |
|---|---|---|---|
| 1 | Through the API, the lists of indicators, measurements, reviews and links (tables without their own entity) showed records from all entities and from risks outside the reach of "see only own" profiles. | Medium | Visibility filter by visible risk or event, applied by GLPI to the API and the search engine (2.0.2). |
| 2 | Through the API, links of risks and events could be created, modified or deleted without permission on the risk or the event, and the risk a link pointed to could be changed. | Medium | Per-record rights delegated to the risk or event; only the comment of a link can be modified (2.0.2). |
| 3 | Through the API, an indicator or a measurement could be moved to another risk, and a risk, event, AI system or configuration to an entity without access. | Medium | The risk of an indicator and the indicator of a measurement do not change; moving to another entity requires access to it (2.0.2). |
| 4 | Staff reports could be created or have their status changed through the API without going through their workflow. | Low | They are only created and reviewed through their workflow (2.0.2). |
| 5 | The automatic KRI task ran the search with its owner's permissions even if the owner was deactivated. | Low | It does not run for deactivated or deleted users (2.0.2). |
| 6 | Findings of earlier versions, already fixed: actions moved between risks (1.4.1), statistics with events from other entities (1.5.1), scope of the quarterly snapshots (1.8.1), KRIs with other people's searches (1.9.1 and 1.9.2), AI assessments editable after submission and a truncatable list of editors (2.0.0 and 2.0.1). | Medium | See CHANGELOG. |

## External review of 2.3.2 (fixed in 2.4.0)

The GLPI catalog team found 8 low-severity findings and nothing more serious. All of them are fixed and verified on a
real GLPI 12.0.2 instance with users of different profiles.

| # | Finding | Fix |
|---|---|---|
| 1 | The codes and test results of GRC Manager controls were displayed (and sent by e-mail) without requiring the GRC Manager right. | The right GRC Manager itself requires for controls and the visibility of each control are required (since 2.6.1 ERM asks GRC Manager for every section instead of checking one right); e-mails carry only a count. |
| 2 | The new AI assessment form showed the names of systems from other entities. | It is shown only if the user can see the system. |
| 3 | Uninstalling left notes, history and profiles behind, and the documentation said it deleted everything. | Notes, history, documents and preferences of all items are deleted; the role profiles are deliberately kept, are documented and recover their rights on reinstalling. |
| 4 | A migration used hand-written SQL. | It uses GLPI's query builder. |
| 5 | An accepted risk could change (assessment, treatment, owner) while keeping the acceptance. | A change to what was accepted voids the acceptance and the Committee must accept again. |
| 6 | Segregation of duties only excluded the owner. | It also excludes the responsible group and the people responsible for actions and KRIs, before and after the change. |
| 7 | A "see own" profile with trash or purge rights could delete risks it could not see. | Moving to the trash and purging require being able to see the risk. |
| 8 | The "Related items" tab showed names of objects from other entities. | It lists only objects the user can see (right of the type and visibility). |

In addition, all the quality notes of the report were applied (untranslated texts, validation of values received as an
array, recognizing Super-Admin by right and not by name, cleaning up alerts on purge, business rules repeated on the
server, appetite and report-review history, comments in English).

## Review policy rights (2.5.0)

The review policy (matrix of months by risk type and level, days for events and bulk advance of dates) does not add a
new right: it uses the existing ones.

| Operation | Who can do it |
|---|---|
| View the policy and its preview | Whoever sees the entity's configuration ("Corporate risks (ERM)" tab). |
| **Save the policy** (matrix and days for events) | The **Categories, appetite and tolerance** right (`plugin_erm_config`) with **Update** and access to the entity. It is checked on the server, not only on the screen. Each cell is validated (whole number from 1 to 36; days from 1 to 365) and, if any is invalid, nothing is saved. Each change is recorded in the entity's history. |
| **Bring dates forward in bulk** ("Bring those dates forward") | The same configuration right **and** being able to update each risk. Risks the person cannot update are skipped and the count is reported; closed and deleted ones are left out. It asks for confirmation, has a dry run, only brings forward and leaves one history line per risk. |
| Automatic advances (level that gets worse, linked event) | Done by the system when the risk is saved or the event is linked; they require no extra right from whoever triggers the change, they only bring forward (never lengthen) and are recorded in the history. |

**Operation through the API and service accounts.** The review rules live in the object itself (risk, event, review),
so they are enforced equally when the change arrives through GLPI's API. Service accounts and AI agents that load risks
or events through the API **must not be given the "Accept risks" right**: formal acceptance is a human decision of the
Committee and segregation of duties depends on it (see findings 5 and 6 of the external review). The "Reviews up to
date" statistics respect the user's visibility, like the rest of the dashboard.

## High-level API (2.6.0)

The plugin adds routes under `/ERM` to GLPI's high-level API (see the [API guide](api-guide.md)). What was checked:

- **Same rights as the screen.** Reads go through the schemas' row conditions ("see own" and entities, also in
  GraphQL); a record that cannot be seen is answered like one that does not exist, and no response carries ids of risks
  the user cannot see (lists of risks moved or skipped by "bring forward" are filtered; only totals remain).
- **Risk acceptance through an API is off by default.** Any request that comes in through the legacy API, the
  high-level API or GraphQL is refused when it puts or takes away the status "Accepted" or changes its validity, unless
  the option "Allow accepting risks through the API" has been turned on. The option is stored in a table of its own, can
  only be changed on screen with the configuration right on the root entity, and every change is logged; no API can write
  it. This **changes the behaviour of the legacy API**, which could accept before. The request path is normalised before
  it is compared.
- **Writes** are validated strictly (unknown and read-only fields, values out of list, related records that the screen
  would not offer) and can be simulated: the real operation runs in a transaction that is rolled back.
- Fixed on the way: the categories of other entities were shown in the review policy screen and in its messages; now
  only those the entity can use are.
- Remaining recommendation: do not give service or AI accounts the "Accept risks" right, and know that the Risk
  Committee profile can turn the option on.

## Work associated to actions (2.7.0)

Each action can be linked to tickets and project tasks (own table `glpi_plugin_erm_actions_items`). What was checked:

- **Linking, unlinking and creating tickets** require the treatment update right, being able to update the action (which
  requires seeing the risk) and, to link, seeing the work. Targets that do not exist, are hidden or are templates give
  the same answer (`invalid_target`), without revealing whether they exist. Creating a ticket uses GLPI's own check
  (create right and entity) and is all or nothing.
- **What someone who cannot see the work gets**: the computed execution status and the counters (owner's decision: they
  are computed with all the real data, otherwise the same action would have different statuses depending on who looks).
  Never titles of the work (on screen, history, dashboard, report, high-level API or GLPI's legacy API). Ids appear only
  in the history line `<Type> #id` and for work that was deleted from GLPI (nothing left to protect). GLPI's legacy REST
  API lists only the links to work the user can read: links to work they cannot see (and to templates or work that no
  longer exists) are neither listed nor counted, so filtering or sorting that list cannot reveal them. As defense in
  depth, a single link read directly also omits `itemtype`, `items_id` and the comment when the work is not readable. The list mirrors GLPI's core visibility rules only: restrictions that other plugins add
  through the item-can hook are not mirrored in it (a link read directly is still not disclosed, because that check uses `can()`).
- The computed status is informational only: it writes nothing, leaves no history and does not change the overdue
  action reminders.
- The dashboard and the API count only the actions of risks the user sees.
- GLPI does not enforce the mandatory fields of ticket templates when a ticket is created by code, and its business
  rules may move the ticket to another entity; this is documented in the administration guide.

## Neglected risks (2.9.0)

The neglected risks screen, the escalation and their API routes add no profile right. What was designed and tested:

- **The list and the simulation** use the rules of the register (rights, entities, "See own"): a user never sees a risk
  they could not see in the register, on screen or through the API.
- **A real escalation through the API** needs the right to change the ERM settings (`plugin_erm_config` with Update) on
  every entity that would be notified, and never the right to accept risks, so service and AI accounts, which must not
  have the latter, cannot be given a way to accept anything through it. The simulation needs only read access and sends
  and writes nothing.
- **Recipients**: nobody receives a notice about a risk they cannot see (each candidate is checked in their own session).
  The Committee comes only from non-Super-Admin profiles that hold the accept right; there is no Super-Admin fallback.
- **The daily action** reads all the entities with no user and notifies only the people above; the notification is
  created inactive so that enabling it is an administrator's decision.
- The notices record only ids, level, reason and date (no free text of the risk beyond what the e-mail shows its
  recipients).

## Standards catalogue (2.10.0)

The standards screen, the tab of the risk and their API routes add no profile right. What was designed and tested:

- **Only readable risks are counted.** The coverage (screen and API) and the tab of the risk use the same visibility rules
  as the register (rights, entities, "See own"): a risk the user cannot read is neither listed nor counted, and a link to
  it is not shown. The reads do not run a query per risk.
- **Rights.** Seeing = reading risks. Linking a risk to areas = the right to update that risk (also as an API
  simulation). Activating standards and defining own standards = the ERM configuration right (`plugin_erm_config` with
  Update) on the entity. Nothing uses the right to accept risks.
- **Entities.** Activation is inherited down the entity tree and a sub-entity can switch a standard off; a custom
  standard is visible only in its entity and, if shared, its sub-entities, and its key is unique along the tree. An
  entity out of reach is refused (403), the same answer as one that does not exist.
- **No standard text is stored.** The shipped files hold only the number and public title of each standard and area names
  and summaries written in our own words, with no clause numbering; an automated test fails if a name or summary shows a
  numbering pattern, is empty or exceeds 280 characters. The summaries of own standards are written by the organization
  and are limited to 280 characters.
- **The content is a draft** to be validated by someone who knows the standard before relying on it, and a guide that does
  not replace the standard; the screens and the documentation say so. ERM shows how risks cover themes: it certifies no
  compliance.
- **Clause-numbering rule.** The shipped content never uses clause or annex numbers ("4.1", "Annex", "Clause" and their
  translations); it is enforced by the automated tests and must be kept in any change to the content.
- **Suggestions never write.** A suggestion is calculated on reading; only an explicit confirmation (or a `PUT` with
  `dry_run=false`) creates a link, and it leaves a line in the history of the risk. The API lists the pairs that a `PUT` removes or would remove.
- **Output.** Names and summaries are escaped by the templates; data of the ISO 27001 card comes from GRC Manager only
  through its documented surface and only if the user may view it.

## Automated controls

Every change goes in through a pull request and the main branch is protected: nothing is published with continuous
integration red (syntax, PHPUnit, PSR-12 style, PHPStan, language catalogs up to date and `.mo` binaries identical to
their `.po`). SonarQube Cloud analyzes each change, the continuous integration actions are pinned by commit, and GitHub
scans for secrets and dependencies.

## Residual risks and operating recommendations

- **GLPI rights**: security depends on assigning profiles correctly by entity. Use the "ERM - ..." profiles as a base
  and periodically review who has "Approve assessments", "Accept risks" and "Configuration".
- **REST API**: enable it only if it is used, with API clients restricted by IP and personal tokens.
- **Notifications**: e-mails include the names of the risks; use an SMTP server with TLS.
- **Uninstallation**: deletes the plugin's tables and the rows GLPI keeps for its items (notes, history, linked
  documents, preferences, rights and notifications); deliberately keeps the "ERM - ..." role profiles (see the
  administration guide); back up first.
- **History**: GLPI records changes, but its history is not immutable at the database level; if required, send the logs
  to a SIEM.

To report a vulnerability, see [SECURITY.md](../../SECURITY.md).
