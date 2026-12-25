# Cobertura auditable por área Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add an `evidence` indicator (proven / unproven) to each covered area of the catalogue standards, in the Standards screen and the API, without changing any existing figure.

**Architecture:** A pure class `AreaEvidence` holds the rules. `StandardsReader::coverage()` feeds it per risk (review current, work registered through `ActionExecution::forActions` in one batch) and adds `evidence` to each area plus a sibling `evidence_summary`. The API and the screen only print what the reader returns.

**Tech Stack:** PHP 8.3, GLPI 12 plugin, Twig, PHPUnit unit and integration suites (run on the lab VM harness), gettext locales via `tools/`.

**Spec:** `docs/superpowers/specs/2026-12-25-cobertura-auditable-design.md`

## Global Constraints

- `StandardsCoverage::areaState()`, `coverageState()`, `summary()` and the `summary` shape of `GET /ERM/Standards/{key}/Coverage` and `/Standards/Overview` do not change (2.11.0 figures stay identical).
- ISO 27001 (managed in GRC) gets no evidence indicator; nothing reads GRC here.
- No new tables, no new rights. Version 2.12.0 (setup.php, plugin.xml), CHANGELOG `[2.12.0] - 2026-12-25`.
- English msgids, translations in `tools/translations_es.py` and `tools/translations_pt.py`; docs in `docs/{es,en,pt_BR}/` (CI checks). Regenerate locales after the last edit (`tools/extract_locales.py`, `build_po.py`, `check_mo.py`, `check_docs.py`).
- Integration tests must run without GRC installed (CI) and without assuming an empty lab database.
- Commit trailer `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.

## Review Focus

- Area covered only by `pending` risks (none treated): `unproven`, never a vacuous `proven`.
- `in_treatment` risk with `review_date` empty or past: gap `review`; with no non-cancelled action having a started or closed linked ticket or project task: gap `work`; a risk never reviewed (`last_review_date` empty) also has gap `review`; both: both gaps.
- Area mixing a closed risk (evidenced) and an `in_treatment` one without work: `unproven`, and the list names that risk with its gap.
- Areas that are `at_risk` or `uncovered`: `evidence` is `null`, and they are not in `evidence_summary`.
- Query count of `coverage()` grows by a constant (at most 1 extra query plus what `forActions` needs), not per risk or per action; closed and accepted risks load no actions.

### Task 1: Pure rules `AreaEvidence`

**Files:**
- Create: `src/AreaEvidence.php`
- Test: `tests/Unit/AreaEvidenceTest.php`

**Interfaces:**
- Produces:
  - `AreaEvidence::riskGaps(string $riskState, string $status, bool $reviewCurrent, bool $hasWork): ?array` returns `null` when `$riskState` is not `treated`; `[]` when `$status` is `closed` or `accepted`; for `in_treatment`: `'review'` if not `$reviewCurrent`, then `'work'` if not `$hasWork` (list of those gaps, in that order).
  - `AreaEvidence::areaEvidence(string $areaState, array $riskGaps): ?string` where `$riskGaps` is the list of `riskGaps()` results of the area's risks. `null` unless `$areaState === 'covered'`; `'unproven'` when no entry is a list (no treated risk) or any list is non-empty; else `'proven'`.
  - `AreaEvidence::summarize(array $areaEvidence): array{proven:int, unproven:int}` counting non-null values.

- [ ] **Step 1: Write the failing tests** in `tests/Unit/AreaEvidenceTest.php`: `testClosedAndAcceptedNeedNothing` (`riskGaps('treated','closed',false,false) === []`, same for `accepted`), `testInTreatmentGaps` (all four flag combinations give `[]`, `['work']`, `['review']`, `['review','work']`), `testUntreatedAndPendingHaveNoAssessment` (`null` for `untreated` and `pending`), `testAreaProvenOnlyWhenEveryTreatedRiskHasEvidence`, `testAreaWithOnlyPendingRisksIsUnproven` (`areaEvidence('covered', [null,null]) === 'unproven'`), `testAreaIgnoresPendingNextToTreated` (`[[], null]` is `proven`), `testAreaNotCoveredHasNoEvidence` (`at_risk`, `uncovered` give `null`), `testSummarizeCountsOnlyNonNull`.
- [ ] **Step 2: Run** `unit --filter AreaEvidenceTest` on the lab harness (sync first, see Task 4 notes). Expected: FAIL, class not found.
- [ ] **Step 3: Implement** `final class AreaEvidence` with the three static methods above (pure, no GLPI calls, same header and style as `StandardsCoverage`).
- [ ] **Step 4: Run** the same filter. Expected: PASS.
- [ ] **Step 5: Commit** `feat: reglas de evidencia por área (AreaEvidence)`.

### Task 2: Reader feeds the rules

**Files:**
- Modify: `src/StandardsReader.php` (`coverage()`, around lines 100-155)
- Test: `tests/Integration/AreaEvidenceTest.php`

**Interfaces:**
- Consumes: `AreaEvidence` (Task 1), `ReviewCompliance::isCurrent(mixed $reviewDate, string $today): bool`, `ActionExecution::forActions(array $actionIds, string $now): array` (each value has `status`; `no_work` means no registered work), `ActionExecution::now(): string`.
- Produces: `coverage()` result gains, per entry of `areas[].risks[]`, `gaps` (`null` or list of `review`/`work`); per area `evidence` (`null|'proven'|'unproven'`); top-level `evidence_summary` `['proven'=>int,'unproven'=>int]`. Existing keys and values unchanged. Managed-in-GRC standards return as before (no evidence keys).

- [ ] **Step 1: Write the failing integration tests** (class extends `IntegrationTestCase`, use `insertErmRisk`, `linkStandardArea`, helpers already shared; create actions and `Action_Item` links the way `StandardsReaderTest` does; use a fixed `$today`): `testClosedRiskAreaIsProven`, `testInTreatmentWithoutReviewOrWorkIsUnprovenWithBothGaps`, `testInTreatmentWithCurrentReviewAndWorkIsProven` (review recorded with `last_review_date`; work = a linked started ticket), `testMixedAreaIsUnprovenAndNamesTheRisk`, `testOnlyPendingRisksIsUnproven`, `testAtRiskAndUncoveredHaveNullEvidence`, `testEvidenceSummaryCountsCoveredAreasOnly`, `testSummaryAndAreaStatesUnchanged` (same `summary` and `state` values as before the change for the same data), `testQueryCountDoesNotGrowPerRisk` (compare `StandardsReader::lastQueryCount()` for 2 and for 10 in-treatment risks: equal).
- [ ] **Step 2: Run** `integration --filter AreaEvidenceTest`. Expected: FAIL (missing keys).
- [ ] **Step 3: Implement in `coverage()`.** After the risks and action counts are loaded: collect the ids of non-cancelled actions of risks whose `riskState` is `treated` and `status` is `in_treatment` (one extra query returning `id` and `plugin_erm_risks_id`; same visibility as the existing count query), run `ActionExecution::forActions()` once on them, mark a risk `hasWork` if any of its actions has `counts.started + counts.closed > 0`. Compute each risk's gaps with `AreaEvidence::riskGaps()` (`reviewCurrent` = `last_review_date` set and `ReviewCompliance::isCurrent($risk['review_date'] ?? null, $today)`), put `gaps` in each listed risk, compute each area's `evidence`, and return `evidence_summary`. Skip the extra query when there is no such risk.
- [ ] **Step 4: Run** the filter, then `StandardsReaderTest` and `StandardsOverviewTest`. Expected: PASS, no regression.
- [ ] **Step 5: Commit** `feat: la cobertura por área informa la evidencia`.

### Task 3: API contract

**Files:**
- Modify: `src/Api/StandardsController.php` (`coverage()` response and description), `src/Api/Schemas.php` (`standardCoverage()`)
- Test: `tests/Integration/ApiStandardsTest.php`

**Interfaces:**
- Consumes: Task 2 keys. Produces: `GET /ERM/Standards/{key}/Coverage` returns `evidence_summary` (`proven`, `unproven`, default zeros) next to `summary`, and `evidence` (nullable string enum `proven|unproven`) plus `gaps` (nullable array of `review|work`) in the area and risk objects; schema example updated.

- [ ] **Step 1: Write the failing tests** in `ApiStandardsTest`: `testCoverageExposesEvidence` (an area with a closed risk gives `evidence` `proven`, `evidence_summary.proven` 1, risk `gaps` `[]`), `testCoverageKeepsSummaryShape` (`summary` has exactly the three keys), `testCoverageSchemaDescribesEvidence` (the `ERMStandardCoverage` schema lists `evidence` and `evidence_summary`; extend the existing schema test style in `StandardsSchemaTest` if that is where schema checks live).
- [ ] **Step 2: Run** the filters. Expected: FAIL.
- [ ] **Step 3: Implement** the controller output (`evidence_summary` defaulting to zeros, areas and risks passed through) and the schema (nullable enums, descriptions in English, example with one proven area).
- [ ] **Step 4: Run** `ApiStandardsTest` and `StandardsSchemaTest`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(api): evidencia en la cobertura de normas`.

### Task 4: Screen, docs, version, locales

**Files:**
- Modify: `src/Standards.php` (`cards()`), `templates/standards.html.twig`, `setup.php`, `plugin.xml`, `CHANGELOG.md`, `docs/{es,en,pt_BR}/{user-manual,api-guide}.md`, `tools/translations_es.py`, `tools/translations_pt.py`, `locales/*`
- Test: `tests/Integration/StandardsScreenTest.php`

**Interfaces:**
- Consumes: Task 2 keys. Produces: in each card, `area.evidence_label` and `area.evidence_icon` (empty for `null`), per risk `gap_labels`, and `card.evidence_rows` (labels and counts for `proven` / `unproven`, only when the card has covered areas). Msgids: "Demonstrable", "Without support", "Missing review", "Missing registered work", plus a one-line help text saying what "demonstrable" means and that it is not a compliance measure.

- [ ] **Step 1: Write the failing tests** in `StandardsScreenTest`: `testCoveredAreaShowsDemonstrableBadge`, `testUnprovenAreaListsTheMissingItem`, `testAreaNotCoveredShowsNoBadge`, `testEvidenceLineAbsentWithoutCoveredAreas`. Use `__()` for labels (the locale can be Spanish).
- [ ] **Step 2: Run** `integration --filter StandardsScreenTest`. Expected: FAIL.
- [ ] **Step 3: Implement** the card fields in `Standards::cards()` and the badge in the area state cell, the missing-item text under the risk, and the summary line in the template (accessible: icon plus text, no color-only meaning).
- [ ] **Step 4: Version and docs.** Bump to 2.12.0, add the CHANGELOG entry (what it is, that figures do not change, GRC untouched), document the indicator and the API fields in the three languages, add translations, regenerate locales last.
- [ ] **Step 5: Verify.** On the lab harness: `all`, `qa`; then `python3 tools/check_docs.py` and `python3 tools/check_mo.py`. Expected: all green, no private address or credential in the diff.
- [ ] **Step 6: Commit** `feat: pantalla, documentación y versión 2.12.0 de la cobertura auditable`.
