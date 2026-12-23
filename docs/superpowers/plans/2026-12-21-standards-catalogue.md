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

**Files:** modify `hook.php` (tables via the install loop like `glpi_plugin_erm_neglectpolicies`, uninstall list), `src/Risk.php` (purge cleanup of links, like escalations); create `src/StandardsConfig.php`, `src/StandardsReader.php`; tests `tests/Integration/StandardsSchemaTest.php`, `tests/Integration/StandardsConfigTest.php`, `tests/Integration/StandardsReaderTest.php`. Mirror `NeglectConfig`, `NeglectedRisks`, `EntityConfig::entityChain`, their tests and `tests/Integration/NeglectSchemaTest.php`.

**Tables:** `glpi_plugin_erm_standards` (id, entities_id, is_recursive, `skey` varchar, name, comment; unique entities_id+skey) and `glpi_plugin_erm_standardareas` (id, plugin_erm_standards_id, `akey`, name, summary, suggest_categories text JSON, sortorder; unique standard+akey) for CUSTOM standards (keys prefixed `custom:`); `glpi_plugin_erm_standardsactive` (id, entities_id, standard_key, is_active tinyint; unique entities_id+standard_key); `glpi_plugin_erm_risks_standardareas` (id, plugin_erm_risks_id, standard_key, area_key, users_id, date_creation; unique risk+standard+area). Text keys, one link table for shipped and custom areas.

**Interfaces:**
- Consumes `StandardsLibrary::load(string $lang): array` (standards keyed by key with areas), `StandardsLibrary::languageFile`, `StandardsCoverage::{riskState,areaState,summary,suggest,validKey}`, `EntityConfig::entityChain`, `Rights`, `NeglectedRisks`/`Rights::visibleRisksSubQuery` patterns, `DrillFilter::level`.
- `StandardsConfig::catalog(int $entityId, string $glpiLanguage): array`: all standards known to that entity = shipped (from the library) + custom defined in the entity or inherited (recursive from an ancestor), each with `key, number, title, managed_in_grc, custom(bool), areas[]`; a custom standard's areas come from the DB; names/summary of shipped from the language file.
- `StandardsConfig::activeKeys(int $entityId): list<string>`: shipped and custom keys active for the entity: explicit row on the closest entity in the chain wins (a child row with is_active 0 deactivates a parent's), otherwise inactive by default; cached per request with `resetCache()`.
- `StandardsConfig::canConfigure(int $entityId): bool` (same rule as `NeglectConfig::canConfigure`), `setActive(int $entityId, array $map): array` (`['saved'=>int,'errors'=>list<{code,key}>]`: unknown key, not allowed; transactional; history line on the entity like NeglectConfig::saveMatrix), `saveCustomStandard(int $entityId, array $data): array` (create/update with validKey, name required, unique key per entity tree, areas list each with key, name, summary <= 280, suggest_categories list, max 40 areas; errors structured), `deleteCustomStandard(int $entityId, string $key): array` (removes its areas, activation rows and links).
- `StandardsConfig::linkAreas(int $riskId, array $pairs, bool $dryRun = false): array` replaces the risk's links with the given `[standard_key, area_key]` pairs: requires `Risk` update right on that risk (use the risk's `canUpdateItem`), validates each pair exists in the entity's catalog AND the standard is active for the risk's entity (else error `unknown_area`/`standard_inactive`), idempotent, `dryRun` validates and changes nothing, returns `['saved'=>int,'removed'=>int,'errors'=>...]`; history line on the risk.
- `StandardsReader::coverage(string $standardKey, array $filters = [], ?string $today = null, ?string $glpiLanguage = null): array`: for an active standard returns `['standard'=>{key,number,title,custom,managed_in_grc}, 'summary'=>counts per area state, 'areas'=>[{key,name,summary,state,risks:[{id,name,state}], counts{treated,untreated,pending}}]]`; only risks the current user can read (`Rights::visibleRisksSubQuery`), one query for links, one for risks and one for action counts per call (no per-risk queries), filters `entities_id`; a managed_in_grc standard returns `['managed_in_grc'=>true]` with no areas. `StandardsReader::forRisk(int $riskId, ?string $glpiLanguage = null): array` returns the linked areas and `suggestions` (via `StandardsCoverage::suggest` per active standard using the risk's category key from `Category::rootKeyOf`/child key; check what the category key helper returns) excluding already-linked ones; requires read on the risk else `[]`. `StandardsReader::activeStandards(int $entityId, ?string $glpiLanguage = null): array` for the screens.

- [ ] Integration tests first: schema installs and uninstalls; inheritance and child deactivation; custom key uniqueness per tree; save errors; link rights (read-only user denied; risk in an entity without the standard active denied); dry run changes nothing; coverage counts per state with fixture risks (each riskState branch), unreadable risks (other entity, own-only user) never counted nor listed; purge of a risk removes its links; constant query count between 5 and 20 linked risks; deleting a custom standard cleans everything.
- [ ] Implement; run unit, integration and qa on the lab (read qa output itself); regenerate locales if strings (es/pt) and source-line refs after the final edit; commit.

### Task 4: screen, risk tab, entity config, help

**Files:** create `src/Standards.php` (menu/page class: `getTypeName`, `canView` = `Rights::canReadSome()`, `getMenuContent`, `show()`, `saveFromPost`), `front/standards.php`, `front/standards.form.php` (POSTs: activate map, save/delete custom standard, link/unlink areas; CSRF by GLPI; every POST checks the right again), `templates/standards.html.twig`, `templates/standards_tab.html.twig` (risk tab), `templates/standards_config.html.twig` (entity section); modify `setup.php` (register class and menu entry next to Neglected), `src/Risk.php` (add the tab through the tab mechanism used for Reviews/Actions; read how `Risk::defineTabs` and `getTabNameForItem` do it), `src/EntityConfig.php` + `templates/entity_config.html.twig` (new section beside the neglected-deadlines one), help (`src/HelpContent.php`, help templates and JSON in three languages as 2.7.0/2.9.0 did). Mirror `src/Neglected.php`, `front/neglected.php`, `front/neglectpolicy.form.php`, `templates/neglected.html.twig`, `tests/Integration/NeglectedScreenTest.php`.

**Interfaces:** consumes `StandardsReader::coverage(string $standardKey, array $filters = [], ?string $today = null, ?string $glpiLanguage = null)`, `forRisk(int $riskId, ?string $glpiLanguage = null)`, `activeStandards(int $entityId, ?string $glpiLanguage = null)`; `StandardsConfig::catalog, activeKeys, canConfigure, setActive, saveCustomStandard, deleteCustomStandard, linkAreas(int $riskId, array $pairs, bool $dryRun = false)`; `StandardsCoverage::{suggest,summary}`; `Neglected::filters()` style for entity filter validation (entity 0 valid, "" = none, `Session::haveAccessToEntity`).

**Behaviour:**
- Screen "Standards": one card per active standard of the active entity (filter by entity, validated GET) with counts per area state and a table of areas (name, summary, linked readable risks with link, treated/untreated/pending counts, state shown as text + icon, never colour only, as n/3 in Neglected). A `managed_in_grc` standard is a card "Managed in GRC Manager" with a link to GRC only if GRC is active (best effort, defensive like `Concern::grcReportUrl`), no areas. A visible notice on screen: the content is a draft to be validated by someone who knows the standard, and a guide that does not replace the standard (add that text also in the card of custom standards: "defined by your organization"). Empty state sentence when no standard is active, pointing to the entity configuration if the user can configure. Names/summaries escaped by Twig autoescape (no |raw on data). Labels tied to inputs with ids, th scope="col", no inline scripts.
- Risk tab "Standards": linked areas (standard + area name) with a remove button, suggestions (from `forRisk`) each with a confirm and a dismiss-for-now (no persistence required for dismiss: just not linking), a manual picker (standard then area, only active standards) to add links; requires update right on the risk to change (read-only list otherwise); POST uses `linkAreas` and shows the structured errors as messages.
- Entity section (only with the ERM configuration right, inputs disabled and Save hidden otherwise): active checkbox per catalog standard (explicit on/off/inherit as `setActive` supports; show the effective value and where it comes from), custom standards list with a form to create/edit (key, name, comment, areas up to 40 each with key, name, summary, suggested categories as a multiselect of real category keys) and delete with confirmation; per-error messages from the structured errors.
- Contextual help entries (es/en/pt): what a standard and an area are, how coverage states are computed, who sees what, how to add own standards, that the shipped content is a draft.

- [ ] Integration tests first (`tests/Integration/StandardsScreenTest.php`): page renders for a user with rights and is denied without; risk and area names with HTML escaped; unreadable risks never listed/counted on the screen; entity filter rejects inaccessible entities; GRC card shown for 27001 and link only when GRC active (use a seam like `Concern::useGrcForTests`, do not copy-paste: reuse it if suitable); risk tab lists links, suggestions never link by themselves, linking requires update right; entity section disabled without config right, POST denied without it, structured errors surfaced; draft notice present; templates compile (`TemplatesCompileTest` globs the directory).
- [ ] Implement; run unit, integration and qa on the lab (read the qa output itself); regenerate locales (es/pt for new strings; source-line refs after the final edit); `check_docs`; commit.

### Task 5: API

**Files:** create `src/Api/StandardsController.php` (register it in `setup.php` where `NeglectController` is registered), extend `src/Api/Schemas.php`; tests `tests/Integration/ApiStandardsTest.php` (extend `ApiTestCase`). Mirror `src/Api/NeglectController.php`, `tests/Integration/ApiNeglectTest.php` and how `ApiWriter::resetCaches` clears caches (add `StandardsConfig::resetCache` if it exists).

**Routes (prefix `/ERM`, like the others):**
- `GET /Standards`: the standards available to the token user's active entity (or `entities_id` query, validated like `Neglected::filters`: entity 0 valid, inaccessible entity rejected): per standard `key, number, title, managed_in_grc, custom, active(bool), area_count`; the language follows the token user's language like the screens.
- `GET /Standards/{key}/Coverage`: `StandardsReader::coverage` result: `standard`, `summary` counts per area state, `areas` with `key, name, summary, state, counts, risks[{id,name,state}]`; only risks the user can read; unknown or inactive standard: 404 in the style the API already uses; filter `entities_id`.
- `GET /Risk/{id}/StandardAreas`: linked areas (including orphans flagged `orphan: true` and `standard_active: false`) plus `suggestions`; needs read on the risk.
- `PUT /Risk/{id}/StandardAreas`: body `{"links":[{"standard":"iso9001","area":"..."}], "dry_run": bool}` replaces the whole set through `StandardsConfig::linkAreas` (dry_run default true, response key `dryRun` as the other routes; input `dry_run` strings/numbers parsed like `NeglectController` does); needs update right on the risk; structured errors `{code, standard, area}`; keeps already-linked pairs of inactive standards (linkAreas already allows them).
- `GET /Entity/{id}/Standards` and `PUT /Entity/{id}/Standards`: activation map `{ "standards": {"iso9001": true|false|null} }` (null = inherit) through `StandardsConfig::setActive`; GET returns for each key `explicit` (true/false/null), `effective`, `source_entity` like the review policy endpoints show provenance; needs the ERM configuration right on that entity (GET: read access to the entity plus configuration right, same as the neglect policy GET). Custom standards CRUD is NOT in the API in this version (say so in the OpenAPI description).
- Schemas `ERMStandard`, `ERMStandardCoverage`, `ERMStandardLinks`, `ERMStandardActivation` with examples; tests must check real responses and the schema examples against them (as ApiNeglectTest does).
- Never create new rights. Service/AI accounts keep not having the accept right; nothing here uses it.

- [ ] Integration tests first: GET honours rights, entities and own-only (unreadable risks never in coverage or counts); inaccessible entity rejected; PUT links dry-run default changes nothing, real run writes, errors structured (unknown area, inactive standard for a new pair), update right required, read-only user denied; activation PUT requires configuration right on the entity, null inherits, inheritance reflected in GET; dry_run odd values (null, "", array, "maybe") give 422 and change nothing; schema checks.
- [ ] Implement; run unit, integration and qa on the lab (read the qa output); regenerate locales if new strings (es/pt), source-line refs after the final edit; check_docs; commit.

### Task 6: docs and version
Docs es/en/pt_BR, CHANGELOG, version 2.10.0, plugin.xml, upgrade note.

(Tasks 2 to 6 are detailed with exact signatures before each dispatch.)
