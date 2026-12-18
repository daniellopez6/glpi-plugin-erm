# Trabajo asociado a las acciones Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Vincular cada acción del plan de tratamiento con tickets y tareas de proyecto de GLPI y calcular, solo para informar, su estado de ejecución real (versión 2.7.0).

**Architecture:** Tabla propia `glpi_plugin_erm_actions_items` (clase `Action_Item`). Un servicio `ActionExecution` con una parte pura (`evaluate`, mapeo de estados de cada vínculo, resumen de indicadores) y una carga en bloque (`loadLinks`, `forActions`) con cantidad fija de consultas. Pantalla, tablero, informe, Mi espacio y API consumen solo `forActions` y su forma de respuesta; el estado declarado nunca cambia.

**Tech Stack:** PHP 8.2, GLPI 12.0.x (HL API, Twig, búsqueda), PHPUnit (unidad + integración contra GLPI real), PHPStan, PSR-12.

**Spec:** `docs/superpowers/specs/2026-12-17-action-links-design.md` (incluye "Decisiones del responsable").

## Global Constraints

- GLPI 12.0.x sin parches al núcleo, PHP 8.2. No se usa `glpi_items_tickets`. Independiente de GRC Manager: nada de esto puede depender de clases `GlpiPlugin\Grcmanager\*`.
- Tipos vinculables: lista cerrada `[\Ticket::class, \ProjectTask::class]` en `Action_Item::getLinkableItemtypes()`. Tareas con `is_template = 1` no se vinculan.
- Tabla `glpi_plugin_erm_actions_items`: `id`, `plugin_erm_actions_id`, `itemtype` varchar(100), `items_id`, `users_id`, `comment` varchar(255), `date_creation` timestamp NULL; `UNIQUE unicity (plugin_erm_actions_id, itemtype, items_id)`, `KEY item (itemtype, items_id)`; sin `entities_id`.
- Estados de vínculo: `missing`, `removed`, `closed`, `started`, `not_started`. Ticket: `closed` = estado 5 o 6; `started` = 2, 3, 4; `not_started` = 1, 10. Tarea: `closed` = `percent_done = 100` o `glpi_projectstates.is_finished = 1`; `started` = `percent_done > 0` o `real_start_date` no nula. `removed` = `is_deleted = 1`.
- Cierre: ticket `solvedate`, si falta `closedate`; tarea `real_end_date`. Vencimiento propio: ticket `time_to_resolve`, tarea `plan_end_date`.
- Estados de ejecución (primera regla que aplica): `no_work`, `done`, `delayed`, `in_progress`, `planned`. Se calculan para cualquier estado declarado; indicadores y discrepancias excluyen las declaradas `cancelled`.
- Avisos, en este orden: `declared_done_work_pending`, `work_done_not_declared`, `overdue_without_work`, `work_removed`, `close_date_unknown`. Discrepancia = alguno de los tres primeros.
- Forma de respuesta (estable, sin ids ni títulos de trabajo): `{"status","declared","flags":[],"counts":{"total","closed","started","notStarted","removed","overdue","unassigned"},"workClosedOn":?Y-m-d,"onTime":?bool,"nextDue":?Y-m-d}`.
- "Solo informar": el estado calculado no escribe nada, no deja historial y no entra en `TreatmentEval`/`Dashboard::treatments`. Los avisos de acción vencida (`Reminder`, `Notifier`, `Dashboard::alerts`) no cambian.
- Visibilidad: estado y contadores para cualquiera que vea la acción; tipo, título, estado y vencimiento de cada vínculo solo si ve ese trabajo. Historial con etiqueta `<Tipo> #<id>`, nunca el título.
- Vincular: derecho UPDATE de `plugin_erm_treatment` + `canUpdateItem()` de la acción + `can($id, READ)` del trabajo; se acepta trabajo de otra entidad. Quitar: lo mismo, salvo que el vínculo esté `removed`/`missing` (no hace falta ver el trabajo).
- Ticket desde la acción: solicitante = quien lo crea, asignado = responsable de la acción si tiene, entidad = la de la acción, sin `time_to_resolve`; `Ticket::add` + `Action_Item::add` todo o nada.
- API: prefijo `/ERM`, `RouteVersion(introduced: '2.0')` como el resto, respuesta de escritura de `ApiWriter` (201 alta, 200 baja o simulación, 422 regla, 403 sin derecho, 404 inexistente/no visible). Códigos nuevos: `invalid_itemtype` (422), `invalid_target` (422, misma respuesta para inexistente, no visible o plantilla), `already_linked` (422); `linkId` ajeno → `not_found`. Sin crear tickets por API; GraphQL no trae `execution`.
- Historial en la acción (`Log::HISTORY_LOG_SIMPLE_MESSAGE`), textos fuente: `Associated work: %s linked`, `Associated work: %s unlinked`, `Associated work: %s deleted from GLPI`, `Associated work: %s created from the action`.
- Cadenas en inglés, dominio `erm`, redacción neutra (sin voseo). Toda cadena visible nueva con traducción es y pt_BR en `tools/translations_es.py` y `tools/translations_pt.py`.
- Después de **cualquier** cambio en `src/` (aunque no haya textos nuevos: cambian las referencias de línea y la CI falla con `.po` viejos): `python3 tools/extract_locales.py && python3 tools/build_po.py && python3 tools/check_mo.py && python3 tools/check_docs.py`.
- Documentación es, en y pt_BR en sincronía (`tools/check_docs.py`). Cabecera GPL en cada archivo nuevo. Sin IPs privadas, hosts internos ni secretos en el repo.
- Versión `2.7.0` en `setup.php` (`PLUGIN_ERM_VERSION`) y `plugin.xml`; sigue `beta`.
- Commits terminan con `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Nunca push, tag ni release sin el OK del usuario. Nunca `rm` con variables ni globs: ruta absoluta literal.

## Cómo probar

Laboratorio: ver las notas locales del mantenedor (no hay PHP local; se sincroniza el árbol y se corre la suite en la VM).
En el plan, `lab <suite> [--filter X]` con suite `all`, `unit`, `integration` o `qa` (`php -l`, phpcs, PHPStan).
Línea de base antes de Task 1: unit 159, integration ~307 (con las pruebas de contrato y derechos de GRC), qa limpio. Cada task termina con `lab all` y `lab qa` en verde.

## Review Focus

1. El mismo ticket vinculado a varias acciones (de uno o varios riesgos): cada acción se evalúa por separado y la purga del ticket borra todos los vínculos y deja la línea en el historial de **cada** acción (Task 1, Task 3).
2. Acción sin `due_date`: nunca `delayed` por la acción ni `overdue_without_work`; `nextDue` sale solo de los vencimientos propios; `onTime` es `null` (Task 2).
3. Bordes de fecha: acción que vence hoy no está vencida (misma regla `due_date < hoy` que el resto del plugin); `time_to_resolve` igual a `$now` no está vencido; cerrar el mismo día del vencimiento es a tiempo aunque sea a las 23:59 (Task 2).
4. Ticket cerrado sin `solvedate` ni `closedate` (datos migrados): cuenta como `closed`, con `close_date_unknown`, `onTime = null` y fuera del denominador de "% a tiempo" (Task 2, Task 6).
5. Usuario con "solo lo propio" o sin ver el riesgo: la pestaña "Acciones ERM" del ticket y las listas de la API no muestran acciones de riesgos que no ve ni dejan inferir su cantidad; una página vacía de la API no consulta nada (Task 5, Task 7).

## Archivos

| Archivo | Responsabilidad |
|---|---|
| `src/Action_Item.php` | Vínculo acción ↔ trabajo: derechos, alta/baja, historial, crear ticket, pestañas |
| `src/ActionExecution.php` | Estados (puro), carga en bloque, resumen de indicadores, insignia |
| `front/action_item.form.php` | Alta, baja y creación de ticket desde la pantalla |
| `templates/action_items_tab.html.twig` | Pestaña "Trabajo asociado" y pestaña reversa "Acciones ERM" |
| `tests/Integration/ActionWorkFixtures.php` | Trait de datos de prueba (riesgo+acción, ticket, tarea, vínculo crudo) |
| `tests/Unit/ActionExecutionTest.php` | Tabla de casos de `evaluate` y mapeos |
| `tests/Integration/ActionItemTest.php` | Modelo, purgas, derechos, crear ticket |
| `tests/Integration/ActionExecutionLoadTest.php` | Carga real, consultas constantes, papelera, reapertura |
| `tests/Integration/ActionWorkScreenTest.php` | Pestañas, columna, Mi espacio, tablero, informe |
| `tests/Integration/ApiActionItemTest.php` | Rutas y códigos de la API |

---

### Task 1: Modelo de datos y limpieza

**Files:**
- Create: `src/Action_Item.php`, `tests/Integration/ActionWorkFixtures.php`, `tests/Integration/ActionItemTest.php`
- Modify: `hook.php` (lista `$tables` ~l.375, `plugin_erm_uninstall` ~l.657, `plugin_erm_addDefaultWhere` ~l.686, `plugin_erm_item_purge` ~l.722), `setup.php` (registro de clase y `ITEM_PURGE` ~l.79), `src/Action.php` (`cleanDBonPurge`), `src/Risk.php` (`cleanDBonPurge` ~l.438, solo si la prueba lo pide), `tools/ci_uninstall_check.sh`

**Interfaces:**
- Produces:
  - `class Action_Item extends CommonDBTM` — `$rightname = Rights::TREATMENT`, `$dohistory = false`.
  - `Action_Item::getLinkableItemtypes(): array` → `[\Ticket::class, \ProjectTask::class]`.
  - `Action_Item::label(string $itemtype, int $itemsId): string` → `"<getTypeName(1)> #<id>"` (público y estático: lo usan purga, historial y creación).
  - `Action_Item::logOnAction(int $actionId, string $format, string $label): void` — una línea `HISTORY_LOG_SIMPLE_MESSAGE` en la acción con `sprintf($format, $label)`.
  - Trait `ActionWorkFixtures`: `newRiskWithAction(array $action = []): array{risk:int, action:int}`, `newTicket(array $fields = []): int` (alta con `Ticket::add`, luego `$DB->update` de `status`, fechas, `is_deleted` para no pasar por reglas), `newProjectTask(array $fields = []): int` (crea proyecto si no se da `projects_id`), `linkRaw(int $actionId, string $itemtype, int $itemsId): int` (`$DB->insert`).

- [ ] **Step 1: Pruebas que fallan** en `ActionItemTest` (usa el trait):
  - `testTableExistsWithUniqueKey`: `$DB->tableExists('glpi_plugin_erm_actions_items')`; un segundo `linkRaw` igual lanza excepción de clave única.
  - `testActionPurgeRemovesItsLinks`: dos vínculos, `(new Action())->delete(['id'=>$a], true)` → `countElementsInTable(...) === 0`.
  - `testRiskPurgeRemovesActionLinks` (punto no verificado 1): purgar el riesgo → 0 vínculos de sus acciones.
  - `testTicketPurgeRemovesLinkAndLogs`: purgar el ticket → vínculo borrado y `glpi_logs` de la acción contiene `Associated work: Ticket #<id> deleted from GLPI`.
  - `testProjectTaskPurgeRemovesLinkAndLogs`: ídem con `ProjectTask` (`Project task #<id>` según `getTypeName(1)`).
  - `testPurgeTicketLinkedToTwoActionsLogsBoth` (Review Focus 1): ticket en acciones de dos riesgos → ambos vínculos borrados, una línea en cada acción.
  - `testDefaultWhereHidesLinksOfInvisibleRisks`: usuario "solo lo propio"; `$DB->request` sobre la tabla con `plugin_erm_addDefaultWhere(Action_Item::class)` devuelve solo vínculos de acciones de sus riesgos.
- [ ] **Step 2:** `lab integration --filter ActionItemTest` → FAIL (`Class "GlpiPlugin\Erm\Action_Item" not found` / tabla inexistente).
- [ ] **Step 3: Implementar.** DDL en `$tables` como `glpi_plugin_erm_risks_items` (creación idempotente con el `tableExists` existente, sin migración). Tabla en la lista de `plugin_erm_uninstall`. `Plugin::registerClass(Action_Item::class, ['addtabon' => [Action::class, \Ticket::class, \ProjectTask::class]])`. El bucle de `ITEM_PURGE` suma `Action_Item::getLinkableItemtypes()`. `plugin_erm_item_purge`: por cada fila de `Action_Item` del ítem purgado, `logOnAction(..., __('Associated work: %s deleted from GLPI', 'erm'), label(...))` y después `DELETE`. `plugin_erm_addDefaultWhere`: `Action_Item::class` → `['<tabla>.plugin_erm_actions_id' => QuerySubQuery(SELECT id FROM glpi_plugin_erm_actions WHERE plugin_erm_risks_id IN Rights::visibleRisksSubQuery())]`. `Action::cleanDBonPurge()` borra sus vínculos. Si `testRiskPurgeRemovesActionLinks` falla con solo eso, `Risk::cleanDBonPurge` borra explícitamente los vínculos de los ids de acción que ya junta para las alertas, **antes** de `deleteChildrenAndRelationsFromDb`; dejar un comentario con el resultado observado.
- [ ] **Step 4:** `tools/ci_uninstall_check.sh`: antes de desinstalar, `INSERT INTO glpi_plugin_erm_actions_items (plugin_erm_actions_id, itemtype, items_id) VALUES (1, 'Ticket', 1)` (la comprobación de tablas ya la cubre).
- [ ] **Step 5:** `lab integration --filter ActionItemTest` → PASS. Herramientas de traducción, `lab all`, `lab qa` → verde.
- [ ] **Step 6: Commit** `Action links: table, purge cleanup and history` (con la línea Co-Authored-By).

### Task 2: Evaluación pura

**Files:**
- Create: `src/ActionExecution.php`, `tests/Unit/ActionExecutionTest.php`

**Interfaces:**
- Produces (todo estático, sin base de datos):
  - Constantes `STATUSES = ['no_work','done','delayed','in_progress','planned']`, `FLAGS` (los cinco en el orden de Global Constraints), `DISCREPANCY_FLAGS` (los tres primeros).
  - `ticketLink(?array $ticket, bool $assigned): array{state:string, due:?string, closedOn:?string, unassigned:bool}` — `$ticket` con `status`, `is_deleted`, `solvedate`, `closedate`, `time_to_resolve`; `null` → `missing`. `unassigned` = pendiente (`started`/`not_started`) y `!$assigned`.
  - `taskLink(?array $task): array{...misma forma}` — `$task` con `is_deleted`, `percent_done`, `real_start_date`, `real_end_date`, `plan_end_date`, `is_finished` (int|null del `LEFT JOIN`); `unassigned` siempre `false`.
  - `evaluate(array $action, array $links, string $now): array` — `$action` = `array{status:string, due_date:?string}`; `$links` = lista de la forma anterior; `$now` = `Y-m-d H:i:s`; devuelve la forma de respuesta.
  - `summary(array $rows): array{total:int, withEvidence:int, onTime:int, onTimeBase:int, discrepancies:int}` — `$rows` = resultados de `evaluate`; ignora `declared === 'cancelled'`.

Decisiones que la tabla del diseño no fija y este task fija:
- Vencido: `due_date` de la acción (fecha) `< substr($now,0,10)`; vencimiento propio (fecha y hora) `< $now`.
- `counts.total` = todos los vínculos; `counts.removed` = `removed` + `missing`; `counts.overdue` = pendientes válidos con vencimiento propio pasado, o todos los pendientes si la acción está vencida.
- `nextDue` = la menor fecha (parte fecha) entre `due_date` de la acción y los vencimientos propios de los pendientes; `null` si el estado es `done`/`no_work` o no hay fechas.
- `workClosedOn` = mayor parte fecha de `closedOn` de los cerrados; `null` si alguno no tiene fecha. `onTime = workClosedOn <= due_date`, `null` sin `due_date` o sin `workClosedOn`; solo para `done`.

- [ ] **Step 1: Pruebas que fallan.** `testEvaluate` con `@dataProvider cases` (nombre del caso → acción, vínculos, `$now = '2027-01-10 12:00:00'`, estado, avisos y campos esperados):
  - `no links` → `no_work`, flags `[]`; con `due_date='2027-01-05'` y declarada `planned` → `['overdue_without_work']`.
  - `all removed` (uno `removed`, uno `missing`) → `no_work`, `['work_removed']`, `counts.removed = 2`.
  - `all closed` (ticket 5, ticket 6, tarea 100 %, tarea `is_finished=1` con 40 % y sin `real_end_date`) → `done`, `['close_date_unknown']` (y `work_done_not_declared` si declarada `in_progress`), `onTime = null`.
  - `pending, action overdue` → `delayed`, `counts.overdue = 1`.
  - `pending own due passed, action in time` → `delayed`, `nextDue` = el vencimiento propio.
  - `waiting ticket` (estado 4) → `in_progress`, cuenta en `started`.
  - `nothing started, in time` → `planned`.
  - `closed + not started` → `in_progress`.
  - `reopened` (ticket 2 con `solvedate = null`) → `in_progress`, nunca `done`.
  - `declared done, work pending` → `['declared_done_work_pending']`.
  - `onTime true` (cerrado `2027-01-05 23:59:00`, due `2027-01-05`), `onTime false` (cerrado el 06), `no due date` → `null`, `closed without date` → `null` + `close_date_unknown`.
  - `cancelled action` → se calcula igual (`declared = 'cancelled'`).
  - `no due date, pending without own due` (Review Focus 2) → `planned`/`in_progress`, nunca `delayed`, sin `overdue_without_work`, `nextDue = null`.
  - `boundaries` (Review Focus 3): acción con `due_date = '2027-01-10'` y pendiente → no `delayed`; `time_to_resolve = '2027-01-10 12:00:00'` → no vencido.
  - `closed without any date` (Review Focus 4): ticket 6 sin `solvedate` ni `closedate` → `closed`, `close_date_unknown`, `onTime = null`.
  - `testTicketLinkMapping` (cada estado 1–6 y 10, `is_deleted`, `solvedate` antes que `closedate`, `unassigned` solo si pendiente) y `testTaskLinkMapping` (100 %, `is_finished`, `percent_done > 0`, `real_start_date`, resto).
  - `testSummaryExcludesCancelledAndCountsOnTimeBase`: `onTimeBase` cuenta solo `done` con `onTime !== null`; `discrepancies` cuenta filas con algún `DISCREPANCY_FLAGS`.
  - `testResponseShapeIsStable`: `array_keys` exactas de la respuesta y de `counts`.
- [ ] **Step 2:** `lab unit --filter ActionExecutionTest` → FAIL (clase inexistente).
- [ ] **Step 3: Implementar** las firmas de arriba en `src/ActionExecution.php` (reglas 1–5 en orden; avisos en el orden de `FLAGS`).
- [ ] **Step 4:** `lab unit --filter ActionExecutionTest` → PASS. Herramientas, `lab all`, `lab qa` → verde.
- [ ] **Step 5: Commit** `Action execution: pure evaluation and link states`.

### Task 3: Carga en bloque desde GLPI

**Files:**
- Modify: `src/ActionExecution.php`
- Create: `tests/Integration/ActionExecutionLoadTest.php`

**Interfaces:**
- Consumes: `ticketLink`, `taskLink`, `evaluate` (Task 2); trait `ActionWorkFixtures` (Task 1).
- Produces:
  - `ActionExecution::now(): string` → `$_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')`.
  - `ActionExecution::loadLinks(array $actionIds, string $now): array<int, list<array{id:int, itemtype:string, items_id:int, users_id:int, comment:string, date_creation:?string, state:string, due:?string, closedOn:?string, unassigned:bool}>>` — clave = id de acción (todas las pedidas presentes, con lista vacía si no tienen vínculos).
  - `ActionExecution::forActions(array $actionIds, string $now): array<int, array>` — forma de respuesta por acción; ids inexistentes se omiten.
  - `ActionExecution::lastQueryCount(): int` — consultas hechas por la última `loadLinks`/`forActions` (contador interno de un envoltorio privado de `$DB->request`).

- [ ] **Step 1: Pruebas que fallan:**
  - `testConstantQueriesForOneAndFiftyActions`: 1 acción con ticket y tarea; luego 50 acciones con tickets y tareas mezclados → `lastQueryCount()` igual en ambos y `<= 5`; `forActions([])` → `[]` y `lastQueryCount() === 0`.
  - `testTrashAndRestoreTicket`: ticket en papelera → `work_removed`, `no_work`; restaurado → vuelve a contar.
  - `testReopenedTicketLeavesDone`: ticket resuelto → `done`; `Ticket::update(status=2)` → `in_progress` sin tocar la acción.
  - `testMissingTarget`: `linkRaw` a un ticket id inexistente → `counts.removed = 1`, `work_removed`.
  - `testWaitingTicketUsesStoredTimeToResolve` (punto no verificado 2): ticket estado 4 con `time_to_resolve` guardado en el pasado → `delayed`. Decisión: se usa el valor guardado; GLPI lo recalcula al salir de espera y la próxima lectura ya lo ve.
  - `testUnassignedPendingTicket`: ticket sin técnico ni grupo asignado (actor tipo 2) → `counts.unassigned = 1`; con grupo asignado → 0.
  - `testFinishedStateTaskWithoutEndDate`: tarea con estado `is_finished = 1` y 50 % → `closed`, `close_date_unknown`.
  - `testComputedWithDataTheUserCannotSee`: ticket de otra entidad que el usuario no ve → mismo resultado de `forActions` que como superadministrador.
- [ ] **Step 2:** `lab integration --filter ActionExecutionLoadTest` → FAIL.
- [ ] **Step 3: Implementar.** Consultas fijas, sin restricciones de entidad ni derechos (se calcula con todos los datos reales): (1) acciones `LEFT JOIN` vínculos por `id IN`; (2) tickets por `id IN` (`status`, `is_deleted`, `solvedate`, `closedate`, `time_to_resolve`), solo si hay; (3) tareas `LEFT JOIN glpi_projectstates` (`is_finished`), solo si hay; (4)–(5) asignados tipo 2 en `glpi_tickets_users` y `glpi_groups_tickets` para los tickets pendientes, solo si hay. Sin caché entre llamadas.
- [ ] **Step 4:** `lab integration --filter ActionExecutionLoadTest` → PASS. Herramientas, `lab all`, `lab qa` → verde.
- [ ] **Step 5: Commit** `Action execution: batch loading from tickets and project tasks`.

### Task 4: Vincular, desvincular y crear ticket

**Files:**
- Modify: `src/Action_Item.php`, `tests/Integration/ActionItemTest.php`
- Create: `front/action_item.form.php`

**Interfaces:**
- Consumes: `label`, `logOnAction` (Task 1); `Issues::error`; `ApiWriter::run` (`src/Api/ApiWriter.php:39`) como corredor de transacción y códigos.
- Produces:
  - `Action_Item::canEditAction(int $actionId): bool` — `Action::canUpdate()` y `$action->getFromDB($id) && $action->canUpdateItem()`.
  - `canCreateItem()` / `canPurgeItem()` / `canViewItem()` siguiendo a la acción (patrón `Risk_Item`); `canPurgeItem()` además exige ver el trabajo salvo estado `removed`/`missing`; `prepareInputForUpdate` solo deja `comment`.
  - `prepareInputForAdd($input)` — errores por `Issues::error`: sin derecho → `not_allowed`; tipo fuera de lista → `invalid_itemtype` (field `itemtype`); inexistente, no visible o tarea plantilla → `invalid_target` (field `items_id`, mismo mensaje en los tres casos); duplicado → `already_linked` (field `items_id`). Completa `users_id` = usuario actual y `date_creation`.
  - `post_addItem()` → `Associated work: %s linked`, o `Associated work: %s created from the action` si llega `_created_from_action`; `post_purgeItem()` → `Associated work: %s unlinked`.
  - `Action_Item::ticketDefaults(Action $action): array{name:string, content:string, users_id_assign:int}` — título = nombre de la acción; descripción = descripción de la acción + código y nombre del riesgo + URL absoluta de la acción.
  - `Action_Item::createTicket(int $actionId, array $fields): array{ok:bool, dryRun:bool, id:?int, errors:list<array{code:string,field:?string,message:string}>, warnings:list}` — `$fields` = `name`, `content`, `users_id_assign` (editables); entidad siempre la de la acción. Dentro de `ApiWriter::run(false, ...)`: `Ticket::add` con `_actors` (`requester` = usuario actual, `assign` = `users_id_assign` si > 0) y después `add` del vínculo con `_created_from_action`; `id` = id del ticket. Sin `Ticket::canCreate()`, sin acceso a la entidad de la acción o sin `canEditAction` → `not_allowed`; `Ticket::add` rechazado → `ticket_rejected` (mensaje: `The ticket could not be created. Create it in GLPI and link it to the action afterwards.`).
  - `front/action_item.form.php`: `add`, `purge`, `create_ticket` (patrón `front/risk_item.form.php`, `AccessDeniedHttpException` sin derecho, `Html::back()`).

- [ ] **Step 1: Pruebas que fallan** (agregar a `ActionItemTest`):
  - `testLinkNeedsActionRight`: perfil sin UPDATE de tratamiento → `add` falso, código `not_allowed`, sin fila.
  - `testLinkNeedsToSeeTheWork`: ticket que el usuario no ve → `invalid_target`; inexistente → mismo código y mismo mensaje.
  - `testOwnOnlyProjectsCannotLinkForeignTask`: usuario con proyectos "solo míos" y tarea de un proyecto ajeno → `invalid_target`.
  - `testCrossEntityWorkIsAccepted`: ticket de otra entidad visible para quien vincula → vínculo creado (decisión 2).
  - `testDuplicateAndTemplate`: segundo vínculo igual → `already_linked`; tarea con `is_template = 1` → `invalid_target`; `itemtype = 'Computer'` → `invalid_itemtype`.
  - `testLinkAndUnlinkLogLabelsWithoutTitle`: historial con `Ticket #<id> linked` / `unlinked`, y nunca el título del ticket.
  - `testUnlinkInvisibleWorkNeedsToSeeIt`: sin ver el ticket → `canPurgeItem()` falso; con el ticket en papelera o inexistente → verdadero.
  - `testCreateTicketFromAction`: ticket creado en la entidad de la acción, solicitante = usuario, asignado = responsable, `time_to_resolve` nulo, vínculo creado, historial `created from the action` (una sola línea, sin `linked`).
  - `testCreateTicketIsAllOrNothing`: forzar la falla del vínculo con un gancho temporal `$PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['erm'][Action_Item::class]` que pone `$item->input = false` (restaurado en `finally`) → `ok = false`, ni ticket ni vínculo nuevos.
  - `testCreateTicketWithMandatoryTemplateField` (punto no verificado 4): plantilla de ticket por defecto de la entidad con `itilcategories_id` obligatorio → o bien `ok` con ticket y vínculo, o bien `ticket_rejected` sin ticket ni vínculo; afirmar que la cantidad de tickets y de vínculos cambian juntas, y anotar el comportamiento observado en el informe del task (va a la guía de administración en Task 8).
  - `testCreateTicketNeedsTicketRight`: sin `Ticket::canCreate()` → `not_allowed`, sin filas.
- [ ] **Step 2:** `lab integration --filter ActionItemTest` → FAIL.
- [ ] **Step 3: Implementar** las firmas de arriba.
- [ ] **Step 4:** `lab integration --filter ActionItemTest` → PASS. Traducciones de los textos nuevos, herramientas, `lab all`, `lab qa` → verde.
- [ ] **Step 5: Commit** `Action links: link, unlink and create a ticket from the action`.

### Task 5: Pantalla

**Files:**
- Create: `templates/action_items_tab.html.twig`, `tests/Integration/ActionWorkScreenTest.php`
- Modify: `src/Action_Item.php` (pestañas), `src/ActionExecution.php` (etiquetas, insignia, memo), `src/Action.php` (`defineTabs`, `showForm`, `displayTabContentForItem`, `rawSearchOptions`), `src/Risk.php` (`treatmentPlanSummary`), `src/MySpace.php`, `hook.php` (`plugin_erm_giveItem`), `templates/action_form.html.twig`, `templates/actions_tab.html.twig`, `templates/myspace.html.twig`

**Interfaces:**
- Consumes: `forActions`, `loadLinks`, `now` (Task 3); `canEditAction`, `ticketDefaults` (Task 4).
- Produces:
  - `ActionExecution::statusLabels(): array<string,string>` — `planned` `Planned`, `in_progress` `In progress`, `delayed` `Delayed`, `done` `Done`, `no_work` `No evidence`.
  - `ActionExecution::flagLabels(): array<string,string>` — `Declared done, but linked work is still open`; `All linked work is closed, but the action is not marked done`; `Overdue and without linked work`; `Some linked work was deleted or is in the trash`; `Some work was closed without a recorded date`.
  - `ActionExecution::badge(array $execution): string` — HTML escapado: insignia del estado, `On time`/`Late` si `onTime` no es nulo, avisos como texto de ayuda.
  - `ActionExecution::cachedFor(int $actionId): array` — memo por pedido sobre `forActions([$id], now())`; `ActionExecution::resetCache(): void`.
  - `Action_Item::linksForDisplay(int $actionId): array{items: list<array{id:int, itemtype:string, items_id:int, typeName:string, name:?string, url:?string, state:string, dueDate:?string, closedOn:?string, comment:string, linkedBy:string, date_creation:?string}>, hiddenCount:int}` — un vínculo es visible si su trabajo cumple `can($id, READ)`, o si está `missing` (sin título). Lo usa también la API (Task 7).
  - Opción de búsqueda id **13** "Execution": `table` acciones, `field` `id`, `datatype` `specific`, `nosearch`, `nosort`, `massiveaction` falso; se pinta con `plugin_erm_giveItem($itemtype, $ID, $data, $num)` (`Hooks::AUTO_GIVE_ITEM`) usando `cachedFor`.

- [ ] **Step 1: Pruebas que fallan** en `ActionWorkScreenTest`:
  - `testActionTabShowsBadgeAndHiddenCount`: como usuario que no ve uno de los dos tickets, el HTML de la pestaña contiene la insignia del estado calculado, el título del ticket visible, `1 associated item you cannot see` y **no** el título ni el id del oculto; el estado es igual al que ve el superadministrador.
  - `testReverseTabOnTicket` (Review Focus 5): ticket vinculado a acciones de dos riesgos; usuario que ve solo uno → la pestaña "ERM actions" del ticket lista una sola acción y el contador de la pestaña dice 1; sin `Risk::canView()` → no hay pestaña.
  - `testCreateTicketButtonNeedsBothRights`: sin `Ticket::canCreate()` el HTML no trae el botón.
  - `testTreatmentTabLoadsInOneBatch`: pestaña del riesgo con 10 acciones → columna "Execution" con 10 insignias y `lastQueryCount()` de la única llamada `<= 5`.
  - `testSearchColumn` (punto no verificado 3): `plugin_erm_giveItem(Action::class, 13, ['id' => $a], 0)` devuelve la insignia; dos llamadas por la misma acción hacen una sola carga. Antes de implementar, buscar en `src/Glpi/Search` de GLPI 12 un punto para precargar la página entera; si existe, usarlo y probar una carga por página; si no, dejar comentario en `rawSearchOptions` con lo verificado y el costo (una carga por fila de la página, solo visualización).
  - `testRiskSummaryCountsDiscrepancies`: riesgo `mitigate` con una acción declarada `done` y ticket abierto → `treatmentPlanSummary()` contiene el texto de discrepancias con 1.
  - `testMySpaceShowsBadge`: acción pendiente propia con ticket → la insignia aparece en Mi espacio.
  - `TemplatesCompileTest::testEveryTemplateCompiles` sigue pasando con la plantilla nueva.
- [ ] **Step 2:** `lab integration --filter ActionWorkScreenTest` → FAIL.
- [ ] **Step 3: Implementar.** Pestaña "Associated work" en la acción (`addStandardTab(Action_Item::class, ...)`), pestaña reversa "ERM actions" en `Ticket` y `ProjectTask` solo con `Risk::canView()` y acciones de riesgos visibles (patrón `Event_Item::showForItem`); selectores con `Dropdown::showSelectItemFromItemtypes` limitados a lo visible; modal de creación con `ticketDefaults`. Insignia junto al estado en el formulario de la acción. Columna "Execution" en `actions_tab` con una sola `forActions` por pestaña. Mi espacio: una `forActions` para la lista. Textos nuevos: `Associated work`, `ERM actions`, `Execution`, `Create ticket`, `%d associated item you cannot see` / `%d associated items you cannot see` (`_n`), `Discrepancies between declared and actual work: %d`, más los de `statusLabels`/`flagLabels`.
- [ ] **Step 4:** `lab integration --filter ActionWorkScreenTest` → PASS. Traducciones, herramientas, `lab all`, `lab qa` → verde.
- [ ] **Step 5: Commit** `Action links: tabs, badges and list column`.

### Task 6: Tablero, detalle e informe

**Files:**
- Modify: `src/DrillFilter.php`, `src/Dashboard.php` (`show`, `showList`, función nueva), `src/Report.php` (`data`, `html`), `templates/dashboard.html.twig`, `templates/report.html.twig`, `tests/Unit/DrillFilterTest.php`, `tests/Unit/ActionExecutionTest.php`, `tests/Integration/ActionWorkScreenTest.php`

**Interfaces:**
- Consumes: `forActions`, `summary`, `DISCREPANCY_FLAGS`.
- Produces:
  - `DrillFilter::KEYS` e `ID_FILTERS` suman `noevidence`, `latework`, `discrepancy`.
  - `ActionExecution::riskSets(array $executions, array $riskOfAction): array{noevidence:list<int>, latework:list<int>, discrepancy:list<int>}` — puro; `$executions` = `forActions`, `$riskOfAction` = `array<int actionId, int riskId>`; ignora canceladas; `noevidence` = alguna acción `no_work`; `latework` = alguna acción `done` con `onTime === false`; `discrepancy` = alguna acción con aviso de discrepancia.
  - `Dashboard::execution(array $risks): array{summary: array, sets: array}` — acciones de los riesgos dados (activos y visibles) en una consulta + una `forActions`.
  - `Report::data()` suma la clave `execution` (= `summary`).

- [ ] **Step 1: Pruebas que fallan:**
  - `DrillFilterTest::testExecutionFilters`: `fromQuery(['noevidence'=>1,'latework'=>'1','discrepancy'=>'x'])` → los tres en 1; `apply` con conjuntos de ids filtra.
  - `ActionExecutionTest::testRiskSets`: tabla con acción cancelada (ignorada), `done` tarde, `no_work`, discrepancia; y Review Focus 4 (cerrado sin fecha → no entra en `latework`).
  - `ActionWorkScreenTest::testDashboardCardAndDrillDown`: tarjeta "Verified execution" con `% with evidence`, `% on time` con su denominador y discrepancias; `showList(['discrepancy'=>1])` lista solo el riesgo con discrepancia y muestra el chip.
  - `ActionWorkScreenTest::testReportLine`: `Report::data('')['execution']` tiene `total`, `withEvidence`, `onTime`, `onTimeBase`, `discrepancies`.
- [ ] **Step 2:** `lab unit --filter 'DrillFilterTest|ActionExecutionTest'` y `lab integration --filter ActionWorkScreenTest` → FAIL.
- [ ] **Step 3: Implementar.** Chips: `With actions without evidence`, `With work finished late`, `With discrepancies between declared and actual work`. Tarjeta: `Verified execution`, `With evidence`, `On time (%1$d of %2$d)`, `Discrepancies`. Línea del informe con los mismos tres valores.
- [ ] **Step 4:** las mismas corridas → PASS. Traducciones, herramientas, `lab all`, `lab qa` → verde.
- [ ] **Step 5: Commit** `Action links: dashboard card, drill-down and report line`.

### Task 7: API

**Files:**
- Modify: `src/Api/ReadController.php`, `src/Api/WriteController.php`, `src/Api/Schemas.php`
- Create: `tests/Integration/ApiActionItemTest.php`

**Interfaces:**
- Consumes: `forActions`, `now` (Task 3); `linksForDisplay` (Task 5); `Action_Item::add`/`delete` con sus códigos (Task 4); `ApiWriter::run/response`, `ApiInput::dryRun/body`, `ApiTestCase::call`.
- Produces:
  - `GET /ERM/Action` y `/ERM/Action/{id}`: cada acción devuelta trae `execution` (forma de respuesta). Se decodifica el cuerpo de `searchBySchema`/`getOneBySchema`, se juntan los ids de la página, **una** `forActions` (ninguna si la página está vacía) y se devuelve un `JSONResponse` con el mismo estado y las mismas cabeceras (incluida `Content-Range`).
  - Esquema `ERMActionExecution` (solo documentación, sin `x-itemtype`, no buscable) y mención en la descripción de `ERMAction`.
  - `GET /ERM/Action/{id}/Item` → `{"items":[{"id","itemtype","items_id","state","dueDate","closedOn","comment"}],"hiddenCount":n}` (se agrega `id` del vínculo: lo necesita `DELETE`).
  - `POST /ERM/Action/{id}/Item` ← `{"itemtype","items_id","comment"}` + `dry_run` → 201 con `id` del vínculo.
  - `DELETE /ERM/Action/{id}/Item/{linkId}` + `dry_run` → 200.
  - Chequeos previos iguales a `updateAction`: sin `Action::canView()`/`canUpdate()` → 403 `not_allowed`; acción inexistente o no visible → 404 `not_found`; `linkId` de otra acción → 404.

- [ ] **Step 1: Pruebas que fallan** (`ApiActionItemTest extends ApiTestCase`):
  - `testExecutionInListAndDetail`: `GET /ERM/Action?limit=1` y `/ERM/Action/{id}` traen `execution` con las claves exactas; `Content-Range` presente en la lista.
  - `testEmptyPageRunsNoExecutionQueries` (Review Focus 5): filtro que no devuelve nada → `[]` y `lastQueryCount() === 0`.
  - `testOwnOnlyUserListsOnlyVisibleActions`: "solo lo propio" no recibe acciones ajenas ni su `execution`; `GET /Action/{ajena}/Item` → 404.
  - `testListItemsHidesInvisibleWork`: un ticket visible y uno no → un ítem y `hiddenCount = 1`; sin títulos en la respuesta.
  - `testPostCodes`: tipo `Computer` → 422 `invalid_itemtype`; inexistente y no visible → 422 `invalid_target` con el mismo cuerpo de respuesta; duplicado → 422 `already_linked`; sin derecho → 403; acción no visible → 404.
  - `testDryRunLeavesNoTrace`: `POST` y `DELETE` con `dry_run=true` → 200, `id = null`, mismas filas en la tabla y en `glpi_logs`.
  - `testDeleteForeignLinkIsNotFound`: `linkId` de otra acción → 404 `not_found`.
  - `testOpenApiListsRoutes`: la documentación OpenAPI lista las tres rutas nuevas y `ERMActionExecution`.
- [ ] **Step 2:** `lab integration --filter ApiActionItemTest` → FAIL.
- [ ] **Step 3: Implementar** siguiendo las convenciones de `src/Api` (atributos `Route`, `RouteVersion(introduced: '2.0')`, `Doc\Route` con `dry_run`).
- [ ] **Step 4:** `lab integration --filter 'ApiActionItemTest|ApiReadTest|GrcContractTest'` → PASS. Herramientas, `lab all`, `lab qa` → verde.
- [ ] **Step 5: Commit** `API: action execution and linked work routes`.

### Task 8: Documentación y versión 2.7.0

**Files:**
- Modify: `docs/{es,en,pt_BR}/user-manual.md` (secciones 5 y 16, mención en 15), `docs/{es,en,pt_BR}/admin-guide.md` (sección 3), `docs/{es,en,pt_BR}/api-guide.md`, `docs/{es,en,pt_BR}/quick-guides.md` (responsable de acciones, CRO, auditoría interna), `docs/{es,en}/security-review.md`, `CHANGELOG.md`, `setup.php` (`PLUGIN_ERM_VERSION = '2.7.0'`), `plugin.xml` (entrada `2.7.0`, `~12.0.0`, URL de descarga con el mismo patrón; sigue `beta`), `locales/*`, `tools/translations_es.py`, `tools/translations_pt.py`

- [ ] **Step 1:** Manual: qué se puede vincular, tabla de estados de vínculo y de ejecución, los cinco avisos, "a tiempo" según el cierre real, que el cierre prueba que el trabajo terminó y no su calidad, ticket en espera con el vencimiento guardado (decisión del Task 3), que el aviso de acción vencida sigue saliendo aunque todo el trabajo esté cerrado, tarjeta "Ejecución verificada" y sus tres filtros.
- [ ] **Step 2:** Guía de administración: derechos sobre tickets y proyectos para vincular, trabajo de otra entidad, quién ve qué (estado y contadores para todos, detalle solo con permiso), crear ticket desde la acción y el comportamiento observado con plantillas obligatorias (Task 4). Revisión de seguridad: el estado agregado y los contadores se muestran a quien no ve el trabajo (decisión 1), nunca ids ni títulos.
- [ ] **Step 3:** Guía de API: `execution` (forma y que no es buscable ni está en GraphQL), las tres rutas, `dry_run`, códigos `invalid_itemtype`, `invalid_target`, `already_linked`, `not_found` para `linkId` ajeno, y crear tickets con la API de GLPI y luego `POST /ERM/Action/{id}/Item`; ejemplos con `https://glpi.example.com`.
- [ ] **Step 4:** CHANGELOG 2.7.0; versión en `setup.php` y `plugin.xml`.
- [ ] **Step 5:** Herramientas de traducción y documentación sin errores; `git grep -nE '192\.168\.|10\.85\.|vm@|/home/vm|erm-it-'` sin resultados en archivos versionados; `lab all` (unit 159 + nuevas, integration ~307 + nuevas) y `lab qa` → verde.
- [ ] **Step 6: Commit** `Release 2.7.0 docs: linked work and verified execution`.

## Cierre

Revisión de toda la rama, escaneo de secretos e IPs del diff y PR con CI en verde (`checks`, `integration`, SonarCloud, desinstalación). Push, merge, tag y release solo con el OK del usuario. La pieza 3 consume `ActionExecution::forActions` y no lee la tabla de vínculos.
