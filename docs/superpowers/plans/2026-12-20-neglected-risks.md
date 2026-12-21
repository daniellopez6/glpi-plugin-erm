# Neglected risks view (ERM 2.9.0) Implementation Plan

> For agentic workers: use superpowers:subagent-driven-development. One task at a time, review after each.

**Goal:** Detect risks that responsible people leave untreated (inaction or sensitive impact type), show them by urgency, escalate by levels, and expose the same through the API.

**Architecture:** Pure rule classes (no GLPI) decide reasons, deadlines and escalation level; a reader computes ageing at query time (state entry from `glpi_logs`, one query per batch); only a small `glpi_plugin_erm_escalations` table stores notices already sent; a per-entity deadlines matrix follows the `ReviewPolicyConfig` pattern.

**Tech Stack:** GLPI 12 plugin, PHP, PHPUnit (unit + integration on the lab), Twig, es/en/pt_BR docs and locales.

**Spec:** docs/superpowers/specs/2026-12-20-riesgos-desatendidos-design.md (binding; its "Decisiones tomadas por el constructor" section applies).

## Global Constraints

- Single deadlines matrix for all reasons: days by residual level (fallback inherent, then medium) and root category, wildcard `*`, inherited by entity; defaults critical 7, high 15, medium 45, low 90; valid range 1 to 365.
- Levels 2 and 3 are reached at 2x and 3x the deadline, counted from the start of the reason.
- Reasons: `stalled_state`, `overdue_review`, `overdue_action`, `no_treatment`. Closed and accepted risks never count.
- Recipients: owner (`users_id`); group or supervisor; Committee = `Rights::acceptorsOf`. No supervisor: straight to the Committee. Never grant or use the accept right for service/AI accounts.
- Respect rights and entities (`Rights::visibleRisksSubQuery`); no query per risk; notifications only if the administrator enabled them.
- Docs and strings in es, en, pt_BR; regenerate locales (`tools/extract_locales.py`, `build_po.py`, `check_mo.py`, `check_docs.py`); no lab address/credentials in the repo; commit trailer `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`; no push.
- Tests run on the lab (`source` lab env, rsync, `erm-it-run.sh`); there is no local PHP.

## Review Focus

- Risk with no level at all, no owner, no group, no supervisor, no history in `glpi_logs`.
- Reason disappears between runs: no further notices.
- Same level and reason inside 7 days: no repeat.
- User without rights to the risk never sees it in the list or API; dry-run sends nothing.
- Large number of risks: constant number of queries.

### Task 1: pure rules and deadlines

**Files:** Create `src/NeglectPolicy.php`, `src/NeglectRules.php`, `tests/Unit/NeglectPolicyTest.php`, `tests/Unit/NeglectRulesTest.php`.

**Interfaces:**
- Produces `NeglectPolicy::DEFAULT_DAYS` (level => days), `defaultDays(string $level): int`, `resolve(string $rootKey, string $level, array $overrides, array $entityChain = []): int` (override cell, else wildcard `*`, else default; mirror `ReviewPolicy::resolve` shape), `validDays(mixed): ?int` (1..365).
- Produces `NeglectRules::reasons(array $risk, array $actions, string $today, ?string $stateSince): array` returning a list of `['reason' => string, 'since' => 'Y-m-d', 'days' => int]`; `$risk` has `status`, `treatment`, `review_date`, `residual_level`, `inherent_level`, `date_creation`; each action has `status`, `due_date`, `users_id`.
- Produces `NeglectRules::level(int $daysSince, int $deadline): int` (0 below deadline, 1, 2 at 2x, 3 at 3x) and `NeglectRules::urgency(string $level, int $days, int $deadline): float` (higher first).
- Produces `NeglectRules::effectiveLevel(array $risk): string` (residual, else inherent, else `medium`).

- [ ] Write unit tests first: each reason, closed/accepted excluded, `no_treatment` only for high/critical in `assessed` without actions, overdue action by date and open action with no responsible, level thresholds at deadline-1, deadline, 2x, 3x, urgency ordering, valid range of days, no-level fallback to medium.
- [ ] Implement both classes (pure, no GLPI, no `__()` outside labels returned by a separate `reasonLabels()` that uses `__()` only there).
- [ ] Run the unit suite on the lab; commit.

### Task 2: data and reading

**Files:** Modify `hook.php` (install, update path if the plugin has one, uninstall list near line 672); create `src/NeglectConfig.php`, `src/NeglectedRisks.php`; tests `tests/Integration/NeglectSchemaTest.php`, `tests/Integration/NeglectedRisksTest.php`.

**Interfaces:**
- Consumes `NeglectPolicy::resolve(string $rootKey, string $level, array $overrides, array $entityChain = []): int` and `NeglectRules::reasons/level/urgency/effectiveLevel` from Task 1 (read their code).
- Tables (create the way `glpi_plugin_erm_reviewpolicies` and `glpi_plugin_erm_alerts` are created, with the same install/migration and uninstall handling): `glpi_plugin_erm_neglectpolicies` (id, entities_id, category_key varchar, level varchar, days int, unique on entity/category/level) and `glpi_plugin_erm_escalations` (id, plugin_erm_risks_id, level tinyint, reason varchar, date_sent datetime, recipients text JSON, indexes on risk+level+reason and date_sent).
- `NeglectConfig::overrides(): array` (cached per request like `ReviewPolicyConfig::overrides`, with `resetCache()`), `NeglectConfig::daysFor(array $risk): int` (uses the risk's root category key and `NeglectRules::effectiveLevel`, entity chain, `NeglectPolicy::resolve`), `NeglectConfig::saveMatrix(int $entityId, array $cells): array` returning `['saved' => int, 'errors' => list]` (validates level and 1..365 days via `NeglectPolicy::validDays`, transactional, same checks as `ReviewPolicyConfig::saveMatrix` incl. rights check via a `canConfigure(int $entityId): bool` that reuses the same admin right as the review policy).
- `NeglectedRisks::list(array $filters = [], ?string $today = null): array` returning rows `['risk_id' => int, 'name' => string, 'entities_id' => int, 'level' => string, 'owner_id' => int, 'reasons' => list of ['reason','since','days'], 'escalation_level' => int (max over reasons, 0 means below deadline and the row is omitted), 'deadline' => int, 'urgency' => float]` sorted by urgency desc; filters `entities_id`, `level`, `reason`. It only returns risks visible to the current session (`Rights::visibleRisksSubQuery`), skips closed/accepted, loads actions for all candidate risks in one query, and the state-entry date for all candidate risks from `glpi_logs` (itemtype Risk, the `status` field search option id, newest entry per risk) in ONE query; no query inside a per-risk loop. `NeglectedRisks::stateSince(array $riskIds): array` (riskId => 'Y-m-d'|null) is public for reuse.

- [ ] Integration tests first: schema created and removed on uninstall; saveMatrix valid/invalid/transactional; list excludes closed/accepted, respects entity visibility and an own-only user; reasons per case; state entry taken from the log and falling back to creation date; a counted-queries test showing the number of queries does not grow with the number of risks (20 vs 5 risks).
- [ ] Implement; run unit, integration (filter your new classes first, then all) and qa on the lab; commit.
- [ ] No new translatable strings except where unavoidable; if you add any, run the locale tools and add es/pt translations.

### Task 3: escalation and notice

**Files:** create `src/Escalation.php`, `tests/Unit/EscalationTest.php` (pure parts), `tests/Integration/EscalationTest.php`; modify `src/Notifier.php` (add `cronErmescalate` + `cronInfo` entry), `src/NotificationTargetRisk.php` (new event), `hook.php` (register cron `ermescalate`, daily, same options as `ermalerts`, and the notification template/event the way `ermalerts` is installed; also removal on uninstall), `src/Risk.php` only if a history line helper is needed.

**Interfaces:**
- Consumes `NeglectedRisks::list(array $filters = [], ?string $today = null): array` (rows with `risk_id, entities_id, level, owner_id, reasons[], escalation_level, deadline, urgency`), `NeglectRules`, `Rights::acceptorsOf(int $entityId, int|array $exclude = 0): array`, `Reminder::REPEAT_DAYS`, `Notifier::asOwner(int $userId, callable $fn)`, table `glpi_plugin_erm_escalations (plugin_erm_risks_id, level, reason, date_sent, recipients JSON)`.
- Produces pure `Escalation::recipientsFor(int $level, array $ctx): array` where `$ctx = ['owner' => int, 'group_members' => list<int>, 'supervisor' => int, 'committee' => list<int>]` returns user ids: level 1 owner; level 2 group members if any, else the supervisor if any, else the committee (owner stays in as well); level 3 the committee. De-duplicated, ints only, never 0.
- Produces pure `Escalation::due(array $row, array $sent, string $today): list<array>` returning the notices to send, each `['level' => int, 'reason' => string]`, from the row's reasons (the reason's own level via `NeglectRules::level(days, deadline)`), skipping any (level, reason) already in `$sent` (rows of the escalations table) sent less than `Reminder::REPEAT_DAYS` days ago, and never sending a lower level than one already sent for that reason in an active episode; one notice per reason at its highest due level.
- Produces `Escalation::plan(string $today, ?array $filters = null): array` (reads `NeglectedRisks::list`, the escalation history and the real recipients; no side effects; list of `['risk_id','level','reason','days','recipients' => list<int>']`) and `Escalation::run(string $today, bool $dryRun = true): array` returning the same plan plus `['sent' => int]` when not dry-run; real run raises the notification event, records one row in `glpi_plugin_erm_escalations` per notice, and adds a line to the risk history. Dry-run changes nothing and sends nothing.
- `Notifier::cronErmescalate($task): int` calls `Escalation::run(date('Y-m-d'), false)`, running each risk's notice inside `Notifier::asOwner` of the owner when the owner exists and is active (else no session switch, recipients computed without it), exception-safe per risk like `cronErmalerts`.
- Notification: new event constant in `NotificationTargetRisk` for escalation with its own label and template body (es/en/pt via translations), recipients taken from the plan (explicit user ids), nothing sent if the administrator has not enabled notifications (do not enable them yourself).

- [ ] Unit tests first for `recipientsFor` and `due`: each level, missing group/supervisor fallbacks, duplicates, owner 0, repeat window at 6/7 days, no lower level after a higher one, reason that disappeared yields nothing.
- [ ] Integration tests: dry-run sends and writes nothing; a real run writes exactly one row per notice and a history line; a second run the same day writes nothing; a user without read right on the risk is never in the recipients of level 1 or 2 nor shown in plan output they cannot see; closed/accepted risks produce nothing; with notifications disabled nothing is sent but the run does not fail.
- [ ] Implement; run unit, integration and qa on the lab; regenerate locales and add es/pt translations for new strings; commit.

### Task 4: screen and configuration

**Files:** create `src/Neglected.php` (menu/page class: `getTypeName`, `getMenuContent`/`canView`, `show()`), `front/neglected.php`, `front/neglectpolicy.form.php` (POST: save matrix, CSRF by GLPI), `templates/neglected.html.twig`, `templates/neglect_policy.html.twig`; modify `setup.php` (register the class and menu entry next to `MySpace`/`Dashboard`), `src/EntityConfig.php` and `templates/entity_config.html.twig` (a "Neglected risks deadlines" section in the entity tab, beside the review policy one), the help (`src/HelpContent.php`, `templates/help.html.twig`/`_help.html.twig`, help JSON in the three languages the way 2.7.0 added entries), tests `tests/Integration/NeglectedScreenTest.php` (also add the new templates to the compile test list in `TemplatesCompileTest.php`).

**Interfaces:**
- Consumes `NeglectedRisks::list(array $filters = [], ?string $today = null): array` (rows `risk_id, name, entities_id, level, owner_id, reasons[{reason,since,days}], escalation_level, deadline, urgency`), `NeglectRules::reasonLabels()`, `NeglectConfig::saveMatrix(int $entityId, array $cells): array` (`['saved','errors'=>[{code,cell}]]`) and `canConfigure(int $entityId): bool`, `NeglectConfig::overrides()`, `NeglectPolicy::DEFAULT_DAYS`, `Escalation::plan(string $today, ?array $filters = null)` (dry run, no side effects) for a "what would be notified" preview visible only to who can configure.
- `Neglected::canView(): bool` is `Rights::canReadSome()`. Screen: table sorted by urgency (already sorted by `list()`), columns risk (link to the risk, name escaped by Twig autoescape), entity, level badge (use `Scale::badge` as other screens), reasons in plain words with days ("Evaluated for 45 days", use the reason labels), escalation level shown as 1/2/3 with a text label (never colour only), owner; filters by entity, level and reason (GET, validated); empty state sentence; no inline script; labels tied to inputs; same look as `dashboard.html.twig`/`myspace.html.twig`.
- Deadlines form: matrix of root category (plus `*` "Any other") by the 4 levels, empty cell means inherit, shows the effective value and its source like the review policy matrix does, per-cell error messages from `saveMatrix`, a Save button, and the default values as placeholders.
- Contextual help entries (es/en/pt_BR): what neglected means, how levels work, who is notified, that notices need the administrator to enable the notification.

- [ ] Integration tests first: page renders for a user with rights and is denied (AccessDenied) without; risk names with HTML are escaped; filters reject unknown values; entity the user cannot see is not selectable/ignored; the deadlines POST requires `canConfigure` and surfaces `saveMatrix` errors; menu entry present only with the right; templates compile in `TemplatesCompileTest`.
- [ ] Implement; run unit, integration and qa on the lab (read the qa output, not only the exit code: phpcs errors have printed with exit 0 before); regenerate locales (new strings need es/pt translations; source-line refs after your final edit); commit.

### Task 5: API

**Files:** modify `src/Api/ReadController.php` (GET), `src/Api/PolicyController.php` or a new `src/Api/NeglectController.php` (follow how the review-policy endpoints are registered and documented; decide by reading both), `src/Api/Schemas.php` (OpenAPI schemas); tests `tests/Integration/ApiNeglectTest.php` (extend `ApiTestCase`), plus a contract/schema test following the existing ones (see `ApiPolicyTest.php`, `ApiReadTest.php`).

**Interfaces:**
- Consumes `NeglectedRisks::list(array $filters = [], ?string $today = null): array`, `Escalation::plan(string $today, ?array $filters = null, bool $system = false): array`, `Escalation::run(string $today, bool $dryRun = true, ?array $filters = null, bool $system = false): array`, `NeglectConfig::canConfigure(int $entityId): bool`, `NeglectConfig::saveMatrix`, `Neglected::filters()` validation rules (reuse, do not duplicate).
- `GET /Risk/Neglected` (also under the `/Administration/Plugin/...` prefix the other ERM routes use; mirror them): query `entities_id`, `level`, `reason`; response is the structured list: per risk `id`, `name`, `entities_id`, `level`, `owner_id`, `deadline_days`, `escalation_level`, `urgency`, `reasons` (list of `{reason, since, days}` with the machine key, not the label). Only risks readable by the token's user; same rights as the screen. Invalid filter values: 400/422 in the style the API already uses for invalid input, not silent.
- `POST /Risk/Neglected/Escalate`: body `dry_run` (default true when absent: the safe default) and optional filters. `dry_run=true` needs read access only and returns the plan (`risk_id, level, reason, days, recipients` as user ids) with `dry_run: true` and sends and writes nothing. `dry_run=false` needs the ERM configuration (UPDATE) right on the risk's entity (reuse the same check as the escalation preview in the screen, `canConfigure`), and NEVER the accept right; service/AI accounts keep not having it. It runs `Escalation::run` with the token user's scope (not the system flag) and returns what was sent. No new right is created. Document that the daily cron does this automatically and this call is for on-demand use.
- Optional but in scope if the existing policy endpoints have the equivalent: `GET`/`PUT` of the deadlines matrix per entity mirroring `PolicyController`'s review policy endpoints (`NeglectConfig::saveMatrix` errors returned as structured codes `{code, cell}`); if the review policy has no such endpoints, skip and say so.
- OpenAPI schemas registered the way `Schemas.php` does it, with examples; the contract test must fail if the schema and the real response diverge.

- [ ] Integration tests first: GET honours rights and entities and own-only; invalid filters rejected; POST dry_run default writes/sends nothing (count rows in escalations before/after); POST real run is denied without the config right and denied for a user that only has the accept right; dry-run needs only read; response shapes match the schema; names are returned raw JSON (no HTML escaping issues) .
- [ ] Implement; run unit, integration and qa on the lab (read the qa output itself); regenerate locales if new strings (es/pt) and the source-line references after your final edit; commit.

### Task 6: docs and version

**Files:** modify `docs/{en,es,pt_BR}/admin-guide.md`, `user-manual.md`, `api-guide.md`, `change-control.md`, `quick-guides.md` if the 2.7.0 help entries have a counterpart there, `docs/*/security-review.md` only if it lists routes/rights; `CHANGELOG.md` (`[2.9.0] - 2026-12-21`); `setup.php` (`PLUGIN_ERM_VERSION` 2.9.0) and `plugin.xml` (new `<version>` entry like 2.8.0's, same compatibility); `tools/check_docs.py` must pass.

**Facts the docs must state (verified against the code, read it before writing):**
- What "neglected" means: the four reasons (`stalled_state`, `overdue_review`, `overdue_action`, `no_treatment`), closed and accepted risks never count, the deadline matrix by residual level (fallback inherent, then medium) and root category with the defaults 7/15/45/90 days and range 1 to 365, levels 1, 2, 3 at 1x, 2x, 3x the deadline counted from the start of the reason.
- Recipients per level (owner; group members, else supervisor of the owner, else Committee; Committee = users holding the accept right through a named, non-super-admin profile, never service/AI accounts), nobody receives a risk they cannot read, repeats at most every 7 days per level and reason, no lower level after a higher one in the same episode.
- **Administrator step:** the escalation notification is created INACTIVE; the administrator must enable it (and GLPI notifications) for e-mails to leave; nothing is recorded as sent while it is inactive; the first run after enabling can notify the whole backlog at its current level, so enable it deliberately. The cron is `ermescalate`, daily.
- Screen path and what each column means; the deadlines form is in the entity tab; empty cell inherits.
- API: `GET /ERM/Risk/Neglected` (filters, shape), `POST /ERM/Risk/Neglected/Escalate` (input `dry_run`, default true, response key `dryRun`; real run needs the ERM configuration right on every entity that would be notified, never the accept right; accepted string/number spellings as the other routes), `GET`/`PUT /ERM/Entity/{id}/NeglectPolicy` (read how the review policy ones are documented and mirror). Error codes as implemented.
- Change-control: new tables `glpi_plugin_erm_neglectpolicies` and `glpi_plugin_erm_escalations`, new cron, new notification event `erm_escalation` (inactive), no new profile right, upgrade is automatic via the plugin update.
- No lab address, credentials, or private data anywhere. No ISO text.

- [ ] Write the three languages with the same structure (the CI checks existence per language; es/pt_BR must read naturally, rioplatense-neutral Spanish is fine). Run `python3 tools/check_docs.py`, locale tools if strings changed, and a grep of the diff for IPs/secrets.
- [ ] Commit.

## Closing (controller, after Task 6)
Full suites on the lab, whole-branch review on the most capable model, fixes, then ask the user for OK to push and open the PR.
