# Mapa multi-norma (ERM 2.11.0) Implementation Plan

> For agentic workers: use superpowers:subagent-driven-development. One task at a time, review after each.

**Goal:** Show per-standard coverage (full / partial / none) in the main dashboard, ISO 27001 by Annex A theme from GRC test results, and the same data by API.

**Architecture:** Pure rules in `ControlCoverage` + `StandardsCoverage::coverageState`; `StandardsReader::grcCoverage()` reads GRC only through `GrcReader`; `StandardsReader::overview()` joins both; screen, dashboard block and API consume `overview()`.

**Tech Stack:** GLPI 12 plugin, PHP, PHPUnit (unit local-less, integration on the lab), Twig, es/en/pt_BR docs and locales.

**Spec:** docs/superpowers/specs/2026-12-23-mapa-multinorma-design.md (binding).

## Global Constraints

- GRC read only through `GrcReader` (never tables); GRC absent or right missing = no figures, never an error (fail closed).
- 27001 rule: full = last test `effective`; partial = has tests, last is `partial` or `ineffective`; none = no test. Theme from code `A.5`..`A.8`; other codes count in the total only. Label always "by effectiveness tests (GRC)".
- Catalogue standards rule: area `covered`→full, `at_risk`→partial, `uncovered`→none (existing `areaState`). No test expiry. No ISO text. No new rights.
- Only what the user can read counts (`Rights::visibleRisksSubQuery`, GRC `can(READ)`); no per-risk query loops added.
- es, en, pt_BR strings/docs/locales (CI enforces; run `tools/extract_locales.py`, `build_po.py`, `check_mo.py`, `check_docs.py` after the last text edit; add translations in `tools/translations_es.py`/`translations_pt.py`). Commit trailer `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`. No lab address/credentials in the repo. No push. Tests on the lab; read the qa output itself.

## Review Focus

- GRC active but user lacks read right on Control or ControlTest: no figures, card says "Managed in GRC Manager".
- Control with code outside A.5..A.8 or empty code; control with no tests; tests where the newest is not the first row.
- Standard active only in a sub-entity; entity the user cannot access (overview must give []).
- Dashboard with no standards active and with GRC off: block absent, no notices.
- Percent bars when total is 0 (no division by zero).

### Task 1: pure rules

**Files:** create `src/ControlCoverage.php`, `tests/Unit/ControlCoverageTest.php`; modify `src/StandardsCoverage.php`, `tests/Unit/StandardsCoverageTest.php`.

**Interfaces:**
- Produces `ControlCoverage::state(?string $lastResult): string` → `full` (`effective`), `partial` (`partial`|`ineffective`), `none` (null or anything else).
- Produces `ControlCoverage::theme(string $code): ?string` → `A.5`..`A.8` for codes matching `^A\.([5-8])\.\d+$` (trim, case-insensitive on `A`), else null.
- Produces `ControlCoverage::summarize(array $controls): array` where `$controls` is `list<array{code:string, last:?string, risks:int}>`; returns `['total'=>int,'full'=>int,'partial'=>int,'none'=>int,'themes'=>array<string,array{total,full,partial,none,risks}>]` with the four themes always present (zeros) in order A.5..A.8; `risks` = sum of linked risks of the controls in the theme.
- Produces `StandardsCoverage::coverageState(string $areaState): string` (`covered→full`, `at_risk→partial`, `uncovered→none`, unknown→`none`).

- [ ] Tests first: `testStateMapsEveryResult`, `testThemeRecognisesAnnexCodesOnly` (`A.5.1`, ` a.8.34 `, `A.9.1`, `ISO-1`, `''`), `testSummarizeCountsTotalsAndThemes` (mixed list, control with odd code counted in total only), `testSummarizeEmptyListGivesZerosForFourThemes`, `testCoverageStateMapsAreaStates`.
- [ ] Implement as pure static methods, no GLPI calls. Run unit suite on the lab; expect green.
- [ ] Commit.

### Task 2: reader (GRC coverage and overview)

**Files:** modify `src/StandardsReader.php`; create `tests/Integration/StandardsOverviewTest.php` (pattern of `GrcSurfaceReadTest` and `StandardsReaderTest`).

**Interfaces:**
- Consumes Task 1; `GrcReader::visibleRows(GrcReader::NS.'Control', ['code'])`, `GrcReader::lastTests(list<int>)`, `GrcReader::controlRisks()`.
- Produces `StandardsReader::grcCoverage(): array` → `[]` when GRC is not active or `GrcAccess::canRead` fails for `Control` or `ControlTest`; else the `ControlCoverage::summarize` result.
- Produces `StandardsReader::overview(int $entityId, ?string $today = null, ?string $glpiLanguage = null): array` → `list<array{key:string, number:string, title:string, basis:string, full:int, partial:int, none:int, total:int, themes?:array}>`; one row per active standard in catalogue order; `basis` is `grc` (27001, only when `grcCoverage()` is not `[]`, with `themes`) or `areas` (counts via `StandardsCoverage::coverageState` over `coverage()['summary']`). A 27001 without GRC figures is omitted from the rows. `[]` when the user cannot read risks or has no access to the entity.

- [ ] Integration tests first: `testOverviewCountsAreasWithTheThreeStates`, `testOverviewOmitsGrcStandardWithoutGrcFigures`, `testGrcCoverageFullPartialNoneByLastTest`, `testGrcCoverageGroupsByAnnexTheme`, `testGrcCoverageEmptyWithoutControlTestRight`, `testOverviewEmptyForInaccessibleEntity`.
- [ ] Implement; the GRC seeding in tests follows `GrcSurfaceReadTest` (real GRC on the lab; skip if not installed, like the existing tests).
- [ ] Run the new and existing Standards* integration tests on the lab. Commit.

### Task 3: "Normas" screen, 27001 card

**Files:** modify `src/Standards.php` (`cards()`), `templates/standards.html.twig`, `tests/Integration/StandardsScreenTest.php`.

**Interfaces:** Consumes `StandardsReader::grcCoverage()`. Card of a standard with `managed_in_grc` gains `grc_coverage` (array or null).

- [ ] Test first: `testGrcCardShowsThemeTableWhenFiguresExist` (ids `erm-standard-grc-themes`, a row per theme A.5..A.8, the basis label) and `testGrcCardKeepsManagedInGrcTextWithoutFigures`.
- [ ] Implement: with figures show the table (theme, bar, full/partial/none counts, linked risks) plus the rule sentence and the link to GRC; without figures keep the current text. Bars have text counts too (not colour alone), ids/labels for accessibility (SonarCloud).
- [ ] Run StandardsScreenTest on the lab. Commit.

### Task 4: dashboard block

**Files:** modify `src/Dashboard.php` (`show()` passes `standards_overview`), `templates/dashboard.html.twig`, `tests/Integration/` (new `DashboardStandardsTest.php`).

**Interfaces:** Consumes `StandardsReader::overview(Session::getActiveEntity())`; `Dashboard::standardsOverview(): ?array` returns null when the overview is `[]`.

- [ ] Tests first: `testBlockAbsentWithoutActiveStandards`, `testBlockListsActiveStandardsWithCounts`, `testBarsDoNotBreakWithZeroTotal` (render the template with a row `total` 0).
- [ ] Implement the block: title "Coverage by standard", legend (three states, text + colour), one row per standard (name, basis text, bar, counts), link to the Standards screen, footnote on the two bases. Percent computed in PHP (guard total 0).
- [ ] Run on the lab; also `TemplatesCompileTest`. Commit.

### Task 5: API

**Files:** modify `src/Api/StandardsController.php`, `src/Api/Schemas.php`; create tests in `tests/Integration/ApiStandardsTest.php`.

**Interfaces:** `GET /ERM/Standards/Overview?entities_id=` → `{"standards":[{key,number,title,basis,full,partial,none,total,themes?}]}`; same rights and entity filter as `coverage()`; new schema `ERMStandardsOverview`; `RouteVersion introduced: '2.0'`.

- [ ] Tests first: `testOverviewRequiresReadRights`, `testOverviewReturnsRowsAndRespectsEntityFilter`, `testOverviewMatchesSchema` (the suite already validates schemas).
- [ ] Implement beside `coverage()`; keep the route above `/Standards/{key}/Coverage`-style patterns so `Overview` is not taken as a key (different path depth, verify). Commit.

### Task 6: version, docs, locales

**Files:** `setup.php`, `plugin.xml` (2.11.0), `CHANGELOG.md` (`[2.11.0] - 2026-12-23`: Added dashboard block, 27001 themes, API route), `docs/{es,en,pt_BR}/` (standards guide: both bases, rules, limits; API guide: new route; change-control row), `tools/translations_es.py`/`translations_pt.py`, `locales/*`.

- [ ] Add docs in the three languages explaining the two bases ("by effectiveness tests (GRC)" is not compliance), the rules and that tests do not expire yet.
- [ ] Regenerate locales after the last text edit; run `check_docs.py`, `check_mo.py`, unit + integration + qa on the lab. Commit.
