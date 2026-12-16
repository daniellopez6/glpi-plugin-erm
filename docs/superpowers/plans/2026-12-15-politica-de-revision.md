# Política de revisión de riesgos: plan de implementación

> **Para quien ejecuta:** usar superpowers:subagent-driven-development (recomendado) o superpowers:executing-plans. Los pasos usan casillas `- [ ]`.

**Objetivo:** que la organización defina cada cuánto se revisa un riesgo según su nivel y su tipo, y que el plugin proponga y adelante esa fecha solo, muestre la evidencia y se pueda configurar con ayuda y documentación en tres idiomas.

**Arquitectura:** lógica pura sin GLPI en `ReviewPolicy` y `ReviewCompliance` (pruebas unitarias); acceso a datos y herencia de entidades en `ReviewPolicyConfig` (pruebas de integración en GLPI real); la política se calcula en el momento del hecho (crear riesgo, registrar revisión, empeorar nivel, vincular evento) y solo adelanta fechas.

**Stack:** PHP 8.2+, GLPI 12.0.x (plugin `erm`), Twig, PHPUnit 11 (suites `unit` e `integration`), Babel para locales.

**Spec:** `docs/superpowers/specs/2026-12-15-politica-de-revision-design.md` (leer antes de ejecutar; este plan no repite sus razones).

## Restricciones globales

- GLPI 12.0.x y PHP 8.2+, sin dependencias nuevas; ERM sigue independiente de GRC Manager.
- Todo texto por `__('...', 'erm')`. Cada tarea que agrega textos agrega sus entradas en `tools/translations_es.py` y `tools/translations_pt.py` y corre `python3 tools/extract_locales.py && python3 tools/build_po.py && python3 tools/check_mo.py` antes de commitear (el CI falla si los catálogos quedan viejos, incluidas las líneas de referencia).
- Meses entre revisiones: entero 1 a 36. Días para eventos: entero 1 a 365, valor inicial 30. Niveles en orden: `low` < `medium` < `high` < `critical`.
- Valores iniciales (meses para `low`/`medium`/`high`/`critical`): `financial` 12/6/3/3; `operational` 12/12/6/3; `compliance` y `fraud` 12/6/3/3; `strategic`, `reputational`, `esg`, `ai` y cualquier otra raíz 12/12/6/6.
- Las tablas de configuración por entidad no tienen `is_recursive`: la herencia recorre `EntityConfig::entityChain()`; en consultas usar `getEntitiesRestrictCriteria(..., false)`.
- Al actualizar el plugin no se toca ninguna fecha existente. Los cambios automáticos **solo adelantan** (`min`) y dejan una línea de historial con el motivo; nunca alargan.
- **API primero:** las operaciones de dominio devuelven resultados estructurados (código, datos, mensaje) y no dependen de mensajes de pantalla ni de la sesión del navegador; las operaciones en bloque tienen modo prueba (por defecto) y aplican solo si se pide; claves estables neutras al idioma. La pantalla es una capa fina sobre eso.
- Escrituras directas en tablas (sin pasar por `update()`) deben registrar `Log::history` a mano.
- Cambios por pull request desde `feat/review-policy` (creada desde `design/review-policy`, que ya contiene el spec y este plan); el CI (`checks` e `integration`) debe quedar en verde.
- **Seguridad del repo público:** antes de cada push revisar el diff buscando credenciales, direcciones internas y datos de la organización del laboratorio, con la lista de patrones que lleva el usuario en su memoria de trabajo (esa lista **no** se escribe en el repo). Nada de datos de demostración en el repo.
- Commits terminan con `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.

## Foco de revisión

Entradas que el spec no prueba explícitamente y más probablemente fallan, con el comportamiento esperado:

1. **Fin de mes:** sumar 1 mes a 31 de enero da 28 de febrero (29 en bisiesto), no 3 de marzo. Prueba en la tarea 1.
2. **Riesgo sin evaluar** (sin nivel): no recibe fecha, no falla, no genera aviso. Prueba en la tarea 4.
3. **Evento sin fecha de ocurrencia:** cuenta como reciente y adelanta. Prueba en la tarea 4.
4. **Valores inválidos de la matriz** (0, 37, texto, arreglo, decimal): se rechazan sin error 500 y sin guardar nada. Prueba en la tarea 3.
5. **Adelanto en bloque:** excluye riesgos cerrados y eliminados, omite los que la persona no puede actualizar e informa cuántos. Prueba en la tarea 8.

---

### Tarea 1: Lógica pura de la política

**Archivos:**
- Crear: `src/ReviewPolicy.php`, `tests/Unit/ReviewPolicyTest.php`

**Interfaces:**
- Produce (todo `public static`, sin GLPI):
  - `const LEVELS = ['low', 'medium', 'high', 'critical']`, `const MIN_MONTHS = 1`, `const MAX_MONTHS = 36`, `const DEFAULT_EVENT_DAYS = 30`, `const DEFAULTS` (clave raíz → nivel → meses, con la clave `'*'` para el resto).
  - `defaultMonths(string $rootKey, string $level): int`
  - `resolve(string $level, array $categoryChain, string $rootKey, array $entityChain, array $overrides): int`, con `$overrides[$categoryId][$entityId][$level] = meses` (categoría más cercana primero, y dentro de ella la entidad más cercana; luego `defaultMonths`).
  - `nextDate(string $from, int $months): string` (`Y-m-d`, con tope al último día del mes) y `addDays(string $from, int $days): string`.
  - `bringForward(?string $current, string $candidate): ?string` (devuelve `$candidate` si `$current` es nulo, vacío o mayor; `null` si no hay cambio).
  - `isWorse(string $before, string $after): bool`.
  - `eventAdvances(string $eventType, ?string $occurrence, ?string $lastReview): bool`.
  - `isBeyond(?string $reviewDate, string $today, int $months): bool`.
  - `validMonths(mixed $value): ?int` y `validDays(mixed $value): ?int` (`null` si no es entero en rango; los arreglos y decimales no son válidos).

- [ ] **Paso 1: escribir las pruebas que fallan** en `tests/Unit/ReviewPolicyTest.php`: `testDefaultsMatchTheSpecMatrix` (financial/critical = 3, operational/high = 6, `'*'`/low = 12, raíz desconocida usa `'*'`); `testResolveUsesClosestCategoryThenClosestEntity`; `testResolveFallsBackToDefaultsWhenNoOverride`; `testNextDateClampsToEndOfMonth` (`2027-01-31` + 1 = `2027-02-28`; `2028-01-31` + 1 = `2028-02-29`; `2026-12-15` + 3 = `2027-03-15`); `testBringForwardOnlyMovesEarlier` (actual `2027-06-01` y candidato `2027-03-01` devuelve el candidato; candidato posterior o igual devuelve `null`; actual vacío devuelve el candidato); `testIsWorseFollowsTheLevelOrder`; `testEventAdvancesOnLossAndNearMissAfterLastReview` (loss y near_miss sí; `gain` no; ocurrencia anterior a la última revisión no; sin última revisión sí; **ocurrencia nula sí**); `testIsBeyondComparesAgainstTodayPlusMonths`; `testValidMonthsRejectsOutOfRangeAndNonIntegers` (1 y 36 válidos; 0, 37, `'abc'`, `['3']`, `2.5` no; `'6'` sí); `testAddDays`.
- [ ] **Paso 2: correr y ver que fallan:** `vendor/bin/phpunit --filter ReviewPolicyTest` → error de clase inexistente.
- [ ] **Paso 3: implementar `ReviewPolicy`** con las firmas de arriba; clase `final`, solo `DateTimeImmutable` para fechas.
- [ ] **Paso 4: correr y ver que pasan:** `vendor/bin/phpunit` → todo verde.
- [ ] **Paso 5: commit** `Review policy: pure rules and unit tests`.

### Tarea 2: Esquema y migración

**Archivos:**
- Modificar: `hook.php` (tablas de instalación, migración, desinstalación)
- Test: `tests/Integration/ReviewPolicySchemaTest.php`

**Interfaces:**
- Produce: tabla `glpi_plugin_erm_reviewpolicies` (`id`, `entities_id`, `plugin_erm_categories_id` (0 = general), `level` varchar(16), `months` smallint, `date_mod`; clave única `entities_id, plugin_erm_categories_id, level`); campo `event_review_days` (smallint nulo) en `glpi_plugin_erm_entityconfigs`; campo `due_date` (date nulo) en `glpi_plugin_erm_reviews`.

- [ ] **Paso 1: prueba que falla** `testSchemaHasPolicyTableAndNewColumns` (tabla y las dos columnas existen) y `testUniqueKeyRejectsDuplicateCells` (insertar dos filas iguales falla).
- [ ] **Paso 2: correr** `vendor/bin/phpunit -c phpunit.integration.xml --filter ReviewPolicySchemaTest` en un GLPI real (copia descartable en la VM de laboratorio, receta en la memoria del proyecto) → falla.
- [ ] **Paso 3: implementar** la tabla en `$tables` de `plugin_erm_install()`, las dos columnas con `fieldExists` + `$migration->addField` + `migrationOneTable` (mismo patrón que `impact_{$lvl}`), y agregar `glpi_plugin_erm_reviewpolicies` a la lista de desinstalación.
- [ ] **Paso 4: correr** la prueba, más `tools/ci_uninstall_check.sh` en la copia descartable (debe seguir en verde: ya busca `glpi_plugin_erm_%`).
- [ ] **Paso 5: commit** `Review policy: schema and migration`.

### Tarea 3: Acceso a datos y herencia

**Archivos:**
- Crear: `src/ReviewPolicyConfig.php`
- Modificar: `src/Category.php` (agregar `rootKeyOf`)
- Test: `tests/Integration/ReviewPolicyConfigTest.php`

**Interfaces:**
- Consume: `ReviewPolicy::*` (tarea 1), `EntityConfig::entityChain(int)`, `EntityConfig::categoryChain(int)`.
- Produce:
  - `Category::rootKeyOf(int $categoryId): string` (`erm_key` de la categoría raíz, o `''`).
  - `ReviewPolicyConfig::overrides(): array` (`[categoryId][entityId][level] => months`, con caché) y `resetCache(): void`.
  - `monthsFor(array $risk): ?int` (`null` si el riesgo no tiene nivel: `DrillFilter::level($risk) === ''`).
  - `dueDateFor(array $risk, string $from): ?string` (`ReviewPolicy::nextDate($from, monthsFor)` o `null`).
  - `hasPolicy(int $entityId): bool` (hay al menos una fila en la cadena de entidades).
  - `eventDays(int $entityId): int` (entidad más cercana con valor; si no, 30).
  - `saveMatrix(int $entityId, array $cells, ?int $eventDays): array{ok:bool, changed:int, errors:list<array{code:string, cell:?string}>}` con `$cells[$categoryId][$level]` (vacío = hereda); rechaza **todo** si algún valor no pasa `validMonths`/`validDays` (códigos `invalid_months`, `invalid_days`, con la celda `"categoryId.level"`); registra `Log::history` en la entidad por cada celda cambiada; llama a `resetCache()`.
  - `bringForward(int $riskId, string $candidate, string $reason): bool`: actualiza `review_date` directo solo si `ReviewPolicy::bringForward` lo permite y escribe `Log::history` en el riesgo con `sprintf(__('Next review brought forward to %s: %s', 'erm'), $candidate, $reason)`.

- [ ] **Paso 1: pruebas que fallan** (`IntegrationTestCase`): `testRiskGetsMonthsFromShippedDefaults`; `testEntityOverrideBeatsDefaultAndIsInheritedBySubEntity`; `testSiblingEntityIsNotAffected`; `testNoLevelMeansNoMonths`; `testRejectedValuesSaveNothing` con 0, 37, `'abc'`, `['3']`, `2.5` (**foco 4**; no debe lanzar excepción, `ok` es falso y cada error trae `code` y `cell`); `testSaveWritesEntityHistoryOnlyForChangedCells`; `testBringForwardNeverMovesLater` y `testBringForwardLogsHistory`; `testHasPolicyLooksUpTheEntityChain`.
- [ ] **Paso 2: correr** y ver que fallan.
- [ ] **Paso 3: implementar** `ReviewPolicyConfig` y `Category::rootKeyOf` con las firmas de arriba (consulta única a la tabla de la entidad y sus ancestros, sin `is_recursive`).
- [ ] **Paso 4: correr** pruebas de integración y unitarias en verde; regenerar locales (textos nuevos: el de `bringForward` y los de historial).
- [ ] **Paso 5: commit** `Review policy: configuration, inheritance and bring-forward`.

### Tarea 4: Disparadores (riesgo nuevo, nivel que empeora, evento vinculado)

**Archivos:**
- Modificar: `src/Risk.php` (`prepareInputForAdd`/`post_addItem`, `post_updateItem`), `src/Event_Item.php` (`post_addItem`)
- Test: `tests/Integration/ReviewPolicyTriggersTest.php`

**Interfaces:**
- Consume: `ReviewPolicyConfig::dueDateFor`, `bringForward`, `eventDays` (no hace falta política guardada para calcular: los valores iniciales aplican).

- [ ] **Paso 1: pruebas que fallan:** `testTriggersWorkWithoutABrowserSession` (sesión mínima de un usuario de servicio: solo `glpiID`, perfil y entidades, sin datos de interfaz; riesgo creado y evento vinculado igual calculan fechas); `testNewRiskWithoutReviewDateGetsOneFromThePolicy` (nivel conocido; hoy + meses del valor inicial); `testNewRiskWithoutLevelGetsNoDate` (**foco 2**); `testManualReviewDateOnCreationIsKept`; `testWorseningLevelBringsTheDateForward`; `testImprovingLevelChangesNothing`; `testLevelChangeNeverMovesTheDateLater`; `testLossEventLinkedToRiskBringsReviewForward` (hoy + 30 días por defecto; respeta `eventDays` de la entidad); `testNearMissAdvancesButGainDoesNot`; `testEventBeforeLastReviewDoesNotAdvance`; `testEventWithoutOccurrenceDateAdvances` (**foco 3**); `testEventLinkedWhileCreatingTheEventAdvances`; `testEventLinkedToATicketDoesNothing`; `testAdvanceWritesHistoryLineWithReason`.
- [ ] **Paso 2: correr** y ver que fallan.
- [ ] **Paso 3: implementar:**
  - Riesgo nuevo: si `review_date` vacío y hay nivel, `review_date = dueDateFor($fields, hoy)`.
  - `post_updateItem`: con `before = array_merge($this->fields, $this->oldvalues)` y `after = $this->fields`, si `ReviewPolicy::isWorse(DrillFilter::level($before), DrillFilter::level($after))`, llamar `bringForward($id, dueDateFor($after, hoy), __('level increased', 'erm'))`.
  - `Event_Item::post_addItem`: solo si `itemtype === Risk::class`; cargar el evento y el riesgo; si `ReviewPolicy::eventAdvances(event_type, occurrence_date, last_review_date)`, `bringForward($riskId, ReviewPolicy::addDays(hoy, eventDays(entidad del riesgo)), __('loss event linked', 'erm'))`.
- [ ] **Paso 4: correr** unitarias e integración; regenerar locales.
- [ ] **Paso 5: commit** `Review policy: triggers on new risk, worse level and linked event`.

### Tarea 5: Revisiones (plazo vigente y próxima fecha)

**Archivos:**
- Modificar: `src/Review.php` (`prepareInputForAdd`, `showForRisk`), `templates/reviews_tab.html.twig`
- Test: `tests/Integration/ReviewPolicyReviewTest.php`

**Interfaces:**
- Consume: `ReviewPolicyConfig::dueDateFor`.
- Produce: al crear una revisión se guarda `due_date` = `review_date` vigente del riesgo en ese momento (copia de `risks.review_date`, `null` si estaba vacío); `showForRisk` pasa `next_default` calculado con la política (hoy + meses; si el riesgo no tiene nivel, hoy + 12 meses como antes).

- [ ] **Paso 1: pruebas que fallan:** `testReviewStoresTheDueDateInForce` (incluye un plazo adelantado por un evento); `testSuggestedNextDateComesFromThePolicy`; `testEmptyNextDateUsesThePolicyInsteadOfKeepingTheOldOne`; `testManualNextDateIsRespected`; `testRiskWithoutLevelSuggestsTwelveMonths`.
- [ ] **Paso 2: correr** y ver que fallan.
- [ ] **Paso 3: implementar** en `prepareInputForAdd` (guardar `due_date`; si `next_review_date` vacío y hay nivel, fijarlo con `dueDateFor` sobre la `review_date` de la revisión) y cambiar `next_default` en `showForRisk`.
- [ ] **Paso 4: correr** y regenerar locales.
- [ ] **Paso 5: commit** `Review policy: due date in force and next date from the policy`.

### Tarea 6: Aviso de calidad "más lejos que la política"

**Archivos:**
- Modificar: `src/MethodChecks.php` y los llamadores de `MethodChecks::check` (buscar con `grep -rn "MethodChecks::check" src`)
- Test: `tests/Unit/MethodChecksTest.php` (ampliar), `tests/Integration/ReviewPolicyQualityTest.php`

**Interfaces:**
- Cambia: `MethodChecks::check(array $risk, int $actions, string $position, string $today, ?int $policyMonths = null): array`; agrega el aviso `review_beyond_policy` solo si `$policyMonths !== null` y `ReviewPolicy::isBeyond($risk['review_date'], $today, $policyMonths)`; `messages()` incluye su explicación.
- Consume: los llamadores pasan `ReviewPolicyConfig::hasPolicy($entityId) ? ReviewPolicyConfig::monthsFor($risk) : null`.

- [ ] **Paso 1: pruebas que fallan:** unitarias `testBeyondPolicyIsReportedOnlyWhenAPolicyMonthsIsGiven` y `testWithinPolicyIsNotReported`; integración `testNoWarningWhileTheEntityHasNeverSavedAPolicy` y `testWarningAppearsAfterSavingAPolicyForRisksBeyondIt`.
- [ ] **Paso 2: correr** y ver que fallan.
- [ ] **Paso 3: implementar** el parámetro, el aviso y el paso del valor en los llamadores.
- [ ] **Paso 4: correr** todo y regenerar locales.
- [ ] **Paso 5: commit** `Review policy: quality warning for dates beyond the policy`.

### Tarea 7: Evidencia, tarjeta "Revisiones al día"

**Archivos:**
- Crear: `src/ReviewCompliance.php`, `tests/Unit/ReviewComplianceTest.php`
- Modificar: `src/Dashboard.php`, `src/DrillFilter.php` (clave nueva `reviews` en `KEYS` e `ID_FILTERS`), `templates/dashboard.html.twig`
- Test: `tests/Integration/ReviewComplianceTest.php`

**Interfaces:**
- Produce (puro): `ReviewCompliance::summary(array $risks, array $reviews, string $today): array{active:int, current:int, reviewed:int, onTime:int}` donde `$risks` son riesgos activos (`id`, `review_date`) y `$reviews` son filas con `plugin_erm_risks_id`, `review_date`, `due_date`, `next_review_date`; cuenta solo revisiones de los últimos 12 meses; una revisión es a tiempo si `review_date <= due_date`; sin `due_date` se usa el `next_review_date` de la revisión anterior del mismo riesgo y la primera revisión cuenta como a tiempo; un riesgo sin fecha cuenta como no vigente.
- Produce: `Dashboard::reviewCompliance(array $risks): array` y detalle navegable `drillURL(['reviews' => 1])` que lista los riesgos no vigentes.

- [ ] **Paso 1: pruebas unitarias que fallan:** `testRiskWithoutDateIsNotCurrent`, `testOnTimeUsesDueDateWhenPresent`, `testFallsBackToPreviousReviewNextDate`, `testFirstReviewCountsAsOnTime`, `testOnlyLastTwelveMonthsCount`, `testEqualDateIsOnTime`; integración `testCardCountsActiveRisksOnly` (cerrados y eliminados fuera) y `testDrillListsNonCurrentRisks`.
- [ ] **Paso 2: correr** y ver que fallan.
- [ ] **Paso 3: implementar** la clase pura, el método de `Dashboard`, el filtro de detalle (mismo patrón que `overdue`) y la tarjeta con los dos números.
- [ ] **Paso 4: correr** y regenerar locales.
- [ ] **Paso 5: commit** `Review policy: on-time review evidence and dashboard card`.

### Tarea 8: Configuración y asistente

**Archivos:**
- Modificar: `src/EntityConfig.php` (`displayTabContentForItem`, `saveFromForm`), `templates/entity_config.html.twig`, `front/entityconfig.form.php`, `src/Dashboard.php` y `src/Onboarding.php` (paso nuevo), `data/help/{es,en,pt}.json`
- Crear: `front/reviewpolicy.form.php`
- Test: `tests/Integration/ReviewPolicyWizardTest.php`, `tests/Unit/OnboardingTest.php` (ampliar)

**Interfaces:**
- Consume: `ReviewPolicyConfig::saveMatrix/bringForward/monthsFor/hasPolicy/eventDays`.
- Produce:
  - `ReviewPolicy::PRESETS`: `standard` (los valores iniciales), `demanding` (cada valor inicial a la mitad, mínimo 1) y `annual` (todo 12), y `ReviewPolicy::preset(string $name): array` → `[rootKey][level] => meses`.
  - `ReviewPolicyConfig::previewBeyond(int $entityId): array{count:int, ids:list<int>}`: riesgos activos (no cerrados ni eliminados) de la entidad y sus subentidades cuya `review_date` supera la política que les corresponde.
  - `ReviewPolicyConfig::applyBringForward(int $entityId, bool $dryRun = true): array{dryRun:bool, moved:int, skipped:int, ids:list<int>, skippedIds:list<int>}`: con `$dryRun` verdadero solo informa lo que haría; si es falso usa `bringForward` para cada riesgo de la vista previa que la persona puede actualizar (`can(UPDATE)`) y cuenta el resto como omitidos. La pantalla llama primero en modo prueba y, tras la confirmación, con `false`.
  - `Onboarding::steps` acepta el hecho `review_policy` (booleano) y agrega el paso `review_policy`; `Dashboard::onboarding` lo calcula con `hasPolicy($entityId)` y su enlace va a la pestaña de la entidad.
  - Sección **Política de revisión** en la pestaña ERM de la entidad: matriz editable (raíces × cuatro niveles) con valor efectivo y origen en cada celda, campo de días para eventos, tres botones de punto de partida que rellenan la matriz, la vista previa y el botón **Adelantar esas fechas** con confirmación.

- [ ] **Paso 1: pruebas que fallan:** unitarias `testPresetsCoverEveryRootAndLevel`, `testDemandingNeverGoesBelowOneMonth`, `testOnboardingHasReviewPolicyStep`; integración `testWizardSavesEveryCellExplicitly` (las celdas de todas las raíces estándar quedan guardadas), `testPreviewCountsOnlyActiveRisksBeyondThePolicy` (**foco 5**: cerrado y eliminado excluidos), `testApplyDefaultsToDryRunAndChangesNothing`, `testApplySkipsRisksTheUserCannotUpdateAndReportsHowMany`, `testApplyWritesOneHistoryLinePerRisk`, `testApplyOnlyBringsForward`, `testSavingRequiresTheConfigurationRight`, `testOnboardingStepIsDoneOnceThePolicyIsSaved`.
- [ ] **Paso 2: correr** y ver que fallan.
- [ ] **Paso 3: implementar** `PRESETS`/`preset`, `previewBeyond`, `applyBringForward`; ampliar `saveFromForm` para delegar en `saveMatrix`; `front/reviewpolicy.form.php` con la acción de adelantar validando derecho `Rights::CONFIG` UPDATE y acceso a la entidad como `entityconfig.form.php`; Twig con los tres pasos (punto de partida, ajustar, vista previa).
- [ ] **Paso 4: correr** y regenerar locales; verificar la pantalla en la copia descartable de GLPI.
- [ ] **Paso 5: commit** `Review policy: configuration screen, wizard and onboarding step`.

### Tarea 9: Explicar la fecha en pantalla

**Archivos:**
- Modificar: `src/ReviewPolicyConfig.php`, `templates/risk_form.html.twig`, `templates/reviews_tab.html.twig`
- Test: `tests/Integration/ReviewPolicyExplainTest.php`

**Interfaces:**
- Produce: `ReviewPolicyConfig::explain(array $risk): array{level:string, root_key:string, months:?int, source:array{type:string, entity_id:int, category_id:int}, text:string}` donde `source.type` es `entity` (política guardada, con la entidad y categoría de origen) o `default` (valores iniciales del plugin), y `text` es la frase traducida (`Alto + Financiero → cada 3 meses (política de la entidad X)`); sin nivel devuelve `months` nulo y `text` vacío.

- [ ] **Paso 1: pruebas que fallan:** `testExplainReturnsStructuredDataAndText` (entidad propia, entidad heredada y valores iniciales: comprobar `level`, `root_key`, `months` y `source.type`/`entity_id`, y que `text` los nombra) y `testExplainIsEmptyWithoutLevel`.
- [ ] **Paso 2: correr** y ver que fallan.
- [ ] **Paso 3: implementar** `explain` y mostrarlo junto al campo de próxima revisión en el formulario del riesgo y en la pestaña Revisiones.
- [ ] **Paso 4: correr** y regenerar locales.
- [ ] **Paso 5: commit** `Review policy: explain why a review date is what it is`.

### Tarea 10: Documentación en tres idiomas

**Archivos:**
- Mover con `git mv` a `docs/es/` (con nombres neutros iguales en los tres idiomas): `manual-usuario.md` → `user-manual.md`, `guia-administracion.md` → `admin-guide.md`, `guias-rapidas.md` → `quick-guides.md`, `caso-completo.md` → `full-case.md`, `revision-seguridad.md` → `security-review.md`. `docs/screenshots` se queda; ajustar rutas relativas.
- Crear: `docs/en/` (juego completo, mismos cinco nombres) y `docs/pt_BR/` (`user-manual.md`, `admin-guide.md`, `quick-guides.md`).
- Crear: `tools/check_docs.py` (falla si `en/` no tiene exactamente los archivos de `es/`, o si `pt_BR/` no tiene los tres mencionados).
- Modificar: `README.md` (enlaces por idioma), `CONTRIBUTING.md` (regla: un cambio de documentación en un idioma no se publica sin actualizar los otros), `.github/workflows/ci.yml` (paso `python3 tools/check_docs.py` en el job `checks`), `data/help/{es,en,pt}.json` y cualquier referencia a las rutas viejas (`grep -rn "docs/" src templates data README.md`).

**Contenido nuevo o corregido** (en los tres idiomas): sección de revisiones del manual con la política, el "por qué esta fecha", los disparadores y el indicador; guía de administración con la matriz, el asistente, la vista previa y los derechos; una guía rápida de una página para quien es dueño de un riesgo y otra para quien administra; **corrección de la 2.4.0**: la aceptación se revoca sola cuando cambia lo aceptado y la segregación de funciones incluye al grupo responsable y a los responsables de acciones y KRI; `security-review` con la sección de derechos de la configuración nueva.

- [ ] **Paso 1: prueba que falla:** escribir `tools/check_docs.py` primero; con la estructura actual debe salir con código 1 y listar lo que falta.
- [ ] **Paso 2: mover los archivos** y arreglar enlaces; el script sigue fallando por falta de traducciones.
- [ ] **Paso 3: escribir el contenido** en español, luego inglés y portugués de Brasil (portugués traducido; avisar en el pull request que conviene lectura por una persona nativa y, solo si el usuario lo aprueba, pedirla a quien aportó la traducción de la interfaz).
- [ ] **Paso 4: correr** `python3 tools/check_docs.py` → sale con 0; verificar los enlaces relativos del README.
- [ ] **Paso 5: commit** `Docs: Spanish, English and Portuguese, review policy chapters and 2.4.0 corrections`.

### Tarea 11: Versión 2.5.0 y verificación final

**Archivos:**
- Modificar: `setup.php` (`PLUGIN_ERM_VERSION` a `2.5.0`), `plugin.xml` (versión nueva arriba con su URL de descarga, igual que las anteriores), `CHANGELOG.md` (pasar lo de `[Unreleased]` a `[2.5.0]`).

- [ ] **Paso 1:** correr los pasos del CI posibles en la copia descartable de GLPI de la VM (`php -l`, `phpcs`, `phpstan`, unitarias, integración); todo en verde.
- [ ] **Paso 2:** desplegar en el laboratorio y correr: `tools/ci_uninstall_check.sh` en la copia descartable, y los scripts de verificación de `/tmp/erm-verify` (los hallazgos 1 y 8 requieren GRC Manager).
- [ ] **Paso 3:** abrir el pull request desde `feat/review-policy`, esperar `checks`, `integration` y SonarCloud en verde, y mergear con `gh pr merge --merge`.
- [ ] **Paso 4:** **antes de publicar**, pedir confirmación al usuario; recién entonces crear el tag y el release `2.5.0` con `git archive --prefix=erm/ HEAD | bzip2`, y avisar a quien corresponda del catálogo.
- [ ] **Paso 5: commit** `Release 2.5.0`.

---

## Autorrevisión

- **API primero (spec 1.1):** resultados estructurados en las tareas 3, 8 y 9, modo prueba en la 8 y disparadores sin sesión de navegador en la 4. Los controladores OpenAPI son la pieza 2 y quedan fuera.
- **Cobertura del spec:** matriz y resolución (1, 3); disparadores riesgo nuevo, nivel y evento (4); revisión con plazo vigente y próxima fecha (5); aviso condicionado a política guardada (6); tarjeta y "a tiempo" con `due_date` (7); pantalla, asistente, vista previa, adelantar en bloque y paso de arranque (8); explicación en pantalla (9); documentación en tres idiomas, regla de mantenimiento y corrección de la 2.4.0 (10); datos y desinstalación (2); versión y verificación (11). Quedan fuera por diseño: escalamiento, mínimos por norma, calendario, cambio de apetito o categoría como disparador, campo de excepciones.
- **Consistencia de nombres:** `ReviewPolicy` (puro), `ReviewPolicyConfig` (datos), `ReviewCompliance` (puro); `bringForward`, `dueDateFor`, `monthsFor`, `hasPolicy`, `eventDays`, `previewBeyond`, `applyBringForward` se definen una vez y se consumen con el mismo nombre en las tareas posteriores.
- **Proporción:** las tareas fijan firmas, valores y nombres de prueba; los cuerpos los escribe quien ejecuta.
