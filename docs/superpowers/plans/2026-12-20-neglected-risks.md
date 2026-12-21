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
Tables (deadlines per entity, `glpi_plugin_erm_escalations`) in install/update/uninstall; `NeglectedRisks::list(?array $filters)` with visibility, one `glpi_logs` query per batch for state entry, matrix read via `NeglectConfig` (pattern of `ReviewPolicyConfig`). Integration tests: visibility, no per-risk queries, no history.

### Task 3: escalation and notice
`Escalation::plan(string $today)` (pure-ish, returns what would be sent), recipients, new notification event, `Notifier::cronErmescalate` registered in `hook.php`, `asOwner` session, 7-day non-repeat, history entry. Tests per Review Focus.

### Task 4: screen and configuration
`front/neglected.php`, deadlines screen, menu entry, contextual help and accessibility as in 2.7.0.

### Task 5: API
`GET /Risk/Neglected`, `POST /Risk/Neglected/Escalate` with `dry_run`; admin right for real send; OpenAPI schema and contract tests.

### Task 6: docs and version
es/en/pt_BR docs, CHANGELOG, locales, version 2.9.0.

(Tasks 2 to 6 are detailed with exact signatures before each dispatch, from the interfaces produced by the previous task.)
