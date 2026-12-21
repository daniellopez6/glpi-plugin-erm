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
`front/neglected.php`, deadlines screen, menu entry, contextual help and accessibility as in 2.7.0.

### Task 5: API
`GET /Risk/Neglected`, `POST /Risk/Neglected/Escalate` with `dry_run`; admin right for real send; OpenAPI schema and contract tests.

### Task 6: docs and version
es/en/pt_BR docs, CHANGELOG, locales, version 2.9.0.

(Tasks 2 to 6 are detailed with exact signatures before each dispatch, from the interfaces produced by the previous task.)
