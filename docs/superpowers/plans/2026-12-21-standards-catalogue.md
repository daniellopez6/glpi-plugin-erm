# Standards catalogue (ERM 2.10.0) Implementation Plan

> For agentic workers: use superpowers:subagent-driven-development. One task at a time, review after each.

**Goal:** Let each entity activate standards (ISO 9001, 37001, 37301, 26000 shipped; custom ones addable; 27001 shown as managed in GRC), link risks to thematic areas and show per-standard coverage.

**Architecture:** Pure rules (`StandardsCoverage`, suggestions, key validation) + `StandardsLibrary` loading `data/standards/{en,es,pt}.json` (pattern of `RiskLibrary`) + DB tables for custom standards/areas, per-entity activation and risk-area links (text keys, one link table) + reader respecting rights + screen, risk tab, API.

**Tech Stack:** GLPI 12 plugin, PHP, PHPUnit (unit + integration on the lab), Twig, es/en/pt_BR docs and locales.

**Spec:** docs/superpowers/specs/2026-12-21-catalogo-normas-design.md (binding, incl. "Decisiones tomadas por el constructor" and "Resolución de los pendientes").

## Global Constraints

- NEVER ISO text: area names by theme, own summaries, no clause numbering ("4.1", "Annex", "Annexe", "Anexo", "Clause", "Cláusula", "Seção"), only the standard's number and title quoted; an automated test fails on those patterns and on summaries longer than 280 characters.
- Shipped content is marked "draft to validate by someone who knows the standard" on screen and in docs.
- Treated/untreated rule exactly as in the spec decisions (effective level via `DrillFilter::level`; closed and valid-accepted treated; in treatment with at least one action treated, without actions untreated; identified/assessed untreated if high/critical else pending; expired acceptance untreated). Area state: `uncovered`, `at_risk`, `covered`.
- Only risks the user can read count (`Rights::visibleRisksSubQuery`); no query per risk; GRC read only through its documented surface.
- Rights: view = read risks, link = update the risk, activate standards and custom standards = ERM configuration right; no new rights; no accept right for service/AI accounts.
- es, en, pt_BR strings/docs/locales (CI enforces); commit trailer `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`; no lab address/credentials in the repo; no push; tests on the lab; read the qa output itself.

## Review Focus

- Risk with no level/status oddities, no linked risks, linked risk the viewer cannot read (must not count nor appear).
- Child entity deactivating a parent's standard; custom standard keys unique per entity tree.
- Content tests: no clause numbering, length limit, all four standards present in the three languages with the same area keys.
- Suggestions never create links by themselves.

### Task 1: pure logic, library and content test

**Files:** create `src/StandardsCoverage.php`, `src/StandardsLibrary.php`, `tests/Unit/StandardsCoverageTest.php`, `tests/Unit/StandardsLibraryTest.php`; (content files come in Task 2).

**Interfaces:**
- `StandardsCoverage::riskState(array $risk, int $actionCount, string $today): string` returns `treated|untreated|pending` per the spec rule (risk has `status`, `residual_level`, `inherent_level`, `acceptance_valid_until`; use `AcceptanceState::state` and `NeglectRules::effectiveLevel` if they fit, else the same logic; read them first).
- `StandardsCoverage::areaState(array $riskStates): string` (`uncovered` when empty, `at_risk` if any `untreated`, else `covered`) and `StandardsCoverage::summary(array $areasRiskStates): array` counts per state.
- `StandardsCoverage::suggest(string $categoryKey, array $areas): list<string>` returns area keys whose `suggest_categories` contains the exact key or its root (key like `operational.technology` matches `operational.technology` and `operational`); empty key returns [].
- `StandardsCoverage::validKey(string $key): bool` (lowercase letters, digits, `_`, `-`, optional `custom:` prefix, 2..60 chars).
- `StandardsLibrary::languageFile(string $glpiLanguage): string` (same rule as `RiskLibrary`), `path(string $lang): string` (`data/standards/<lang>.json`), `load(string $lang): array` returning standards keyed by key with `key, number, title, managed_in_grc(bool), areas[]` where each area has `key, name, summary, suggest_categories(list)`; skips malformed entries; tolerant of a missing file (returns []), and `StandardsLibrary::problems(array $data): list<string>` returning content problems (clause-numbering patterns, summary > 280 chars, empty name/summary, duplicate area keys) used by the content test.

- [ ] Unit tests first: every branch of `riskState` (each status, levels, expired acceptance, actions 0/1), `areaState`, `suggest` (root, child, unknown, empty), `validKey`, `StandardsLibrary::load` with fixture JSON (malformed, missing, other language), `problems` catching each pattern.
- [ ] Implement pure (no GLPI/db; `__()` only in labels); run unit and qa on the lab; commit.

### Task 2: shipped content (four standards x three languages)

**Files:** create `data/standards/en.json`, `data/standards/es.json`, `data/standards/pt.json`, `tests/Unit/StandardsContentTest.php`.

**Format** (what `StandardsLibrary::loadFile` reads; verify against its code and tests): top-level `{"standards": [ {"key","number","title","managed_in_grc","areas":[{"key","name","summary","suggest_categories":[...]}]} ]}`. Check `StandardsLibrary` for the exact top-level key name.

**Content rules (binding):**
- Standards: `iso9001` (ISO 9001, quality management), `iso37001` (ISO 37001, anti-bribery management), `iso37301` (ISO 37301, compliance management), `iso26000` (ISO 26000, social responsibility guidance). Also `iso27001` (ISO/IEC 27001, information security) with `managed_in_grc: true` and NO areas. `number` is only the standard's number ("ISO 9001"); `title` its public title in that language.
- 8 to 12 areas per standard (none for 27001), named by THEME in plain words (examples of the style, not of content: "Leadership and commitment", "Customer focus", "Supplier control", "Continuous improvement"), each with a summary of at most 280 characters in your own words describing the kind of risks and why they matter to a company, NOT what the standard requires, NOT its wording, NO clause numbers or annex references, NO digits with dots, no quoting. Same area keys, in the same order, in the three languages (translate naturally, es neutral-rioplatense friendly, pt_BR native). Area keys are lowercase ascii with underscores, unique inside their standard.
- `suggest_categories`: real ERM category keys. Read `src/Category.php` (`createDefaultTaxonomy`, `createAiTaxonomy`, `rootKeyOf`) and use only keys that exist (roots and children); an area with no good match gets an empty list.
- Do not reproduce ISO headings. Where the natural theme name equals a well-known clause title, choose a different plain-words name.

**Test** `tests/Unit/StandardsContentTest.php`: for each of the three files `StandardsLibrary::fileProblems` and `StandardsLibrary::problems(load)` return no problems; the five standard keys exist in all three; 27001 has `managed_in_grc` true and no areas; the other four have 8 to 12 areas; area keys and their order are identical across languages; every `suggest_categories` entry exists in the set of keys declared by `Category` (build that set from the taxonomy definition in `Category.php` through a public/static accessor if one exists, else a constant in the test with a comment saying where it comes from and a test that fails if `Category` taxonomy keys diverge when that is feasible without GLPI; say in your report what you did); summaries at most 280 characters; every area has non-empty name and summary.

- [ ] Write the test first, then the content. Run unit and qa on the lab; commit.
- [ ] In your report list for each standard its area keys, so a reviewer can judge ISO-copy risk, and say what you did to avoid mirroring clause titles.

### Task 3: data and reading
Tables (custom standards, custom areas, active-by-entity, risk-area links), uninstall/purge cleanup, `StandardsConfig` (activation with inheritance, custom CRUD with unique keys, saves with rights and transaction), `StandardsReader::coverage(string $standardKey, array $filters)` and `forRisk(int $riskId)`; integration tests.

### Task 4: screen, risk tab, entity config, help
`front/standards.php`, "Standards" tab on the risk with suggestions to confirm, entity tab section, menu entry, in-app help, draft notice.

### Task 5: API
`GET /ERM/Standards`, `GET /ERM/Standards/{key}/Coverage`, `GET/PUT /ERM/Risk/{id}/StandardAreas` (`dry_run`), `GET/PUT /ERM/Entity/{id}/Standards`; schemas and tests.

### Task 6: docs and version
Docs es/en/pt_BR, CHANGELOG, version 2.10.0, plugin.xml, upgrade note.

(Tasks 2 to 6 are detailed with exact signatures before each dispatch.)
