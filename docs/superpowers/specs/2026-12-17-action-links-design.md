# Trabajo asociado a las acciones (tickets y tareas de proyecto) — diseño

Estado: **borrador para aprobación** · Va antes de la pieza 3 (vista de flujo con antigüedad y escalamiento), que va a
usar estas señales · Versión objetivo: 2.7.0 (el plugin sigue en `beta`, `plugin.xml`)

## Intención
Hoy una acción del plan de tratamiento (`src/Action.php`, tabla `glpi_plugin_erm_actions`) tiene un estado que se carga
a mano (`planned`, `in_progress`, `done`, `cancelled`) y nada la une con el trabajo real. Un auditor que pregunta "¿se
hizo?" recibe la palabra del responsable. Se quiere vincular cada acción con los **tickets** y las **tareas de
proyecto** de GLPI donde se hace el trabajo y que ERM calcule, a partir de ellos, un **estado de ejecución**
(planificada, en curso, demorada, realizada) y si se terminó **a tiempo** según la fecha real de cierre del trabajo.

## Objetivos
- Vincular una acción con varios tickets y tareas de proyecto, y quitar vínculos.
- Crear un ticket desde la acción, ya vinculado.
- Estado de ejecución calculado, al lado del estado declarado, con avisos de discrepancia.
- Indicadores: acciones con evidencia, realizadas a tiempo según el cierre real, discrepancias; con detalle.
- Un servicio único (`ActionExecution`) con forma de respuesta estable, que usan la pantalla, la API y la pieza 3.

## No objetivos
- Sincronizar: el estado calculado **nunca** cambia el estado declarado (ni opción para hacerlo; queda para después).
- Notificaciones nuevas o cambios en los avisos actuales (ver "Avisos").
- Vincular proyectos enteros, problemas o cambios; crear desde la acción otra cosa que tickets; crear tickets por API.
- Cambios en el núcleo de GLPI; usar la tabla nativa `glpi_items_tickets`.
- Que el estado calculado entre en la evaluación del tratamiento (`TreatmentEval`, `Dashboard::treatments`,
  `src/Dashboard.php:129`): esa evaluación sigue con el estado declarado (criterio propio, coherente con "solo informar").

## Restricciones
- GLPI 12.0.x, PHP 8.2. Sin parches al núcleo.
- Tiene que funcionar si el usuario no tiene derechos sobre tickets o proyectos, o los tiene limitados ("solo míos").
- Independiente de GRC Manager.
- Documentación en es, en y pt_BR; textos nuevos por las herramientas de traducción.

## Enfoques
1. **Solo tickets** (tabla propia). Lo más simple: estados claros, `solvedate`/`closedate`, `time_to_resolve`. Deja
   afuera el trabajo planificado como proyecto, que es justamente donde suelen vivir las acciones grandes.
2. **Solo tareas de proyecto.** Tienen plan, avance y fecha real de fin, pero obliga a armar un proyecto para un
   cambio chico que hoy se pide por ticket.
3. **Ambos con tabla propia (elegido).** Una tabla `acción ↔ (itemtype, items_id)` con dos tipos permitidos. Más reglas
   (dos modelos de estado), a cambio de cubrir cómo se trabaja realmente. No se usa `glpi_items_tickets`: es del ticket
   (lo editan técnicos con derechos de ticket, no de ERM), no sirve para tareas de proyecto y no deja historial en la
   acción.

**Proyecto entero: no** (criterio propio). Un proyecto no tiene una fecha comprometida por acción, su avance mezcla
trabajo ajeno a la acción y "terminado" llega tarde. El riesgo ya puede vincularse con el proyecto como contexto
(`Project` en `Risk_Item::getLinkableItemtypes`, `src/Risk_Item.php:92`); la evidencia de la acción va en sus tareas.

## Diseño

### Datos
Tabla nueva `glpi_plugin_erm_actions_items`, clase `GlpiPlugin\Erm\Action_Item` (mismo patrón que `Risk_Item` y
`Event_Item`, DDL como `glpi_plugin_erm_risks_items` en `hook.php:375`):

| Columna | Tipo | Nota |
|---|---|---|
| `id` | int unsigned AI | |
| `plugin_erm_actions_id` | int unsigned | |
| `itemtype` | varchar(100) | `Ticket` o `ProjectTask` (lista cerrada en `Action_Item::getLinkableItemtypes()`) |
| `items_id` | int unsigned | |
| `users_id` | int unsigned | quién vinculó |
| `comment` | varchar(255) | opcional |
| `date_creation` | timestamp NULL | |

Claves: `UNIQUE unicity (plugin_erm_actions_id, itemtype, items_id)`, `KEY item (itemtype, items_id)`.
Sin `entities_id`: la visibilidad del vínculo sigue a la acción y su riesgo (como `Risk_Item`). Se agrega a
`plugin_erm_addDefaultWhere` (`hook.php:692`) con una subconsulta por acciones de riesgos visibles.

- Instalación/actualización: se agrega a la lista `$tables` y se crea con el `tableExists` existente
  (`hook.php:386-392`): idempotente, sin migración de datos.
- Desinstalación: se agrega a la lista de `plugin_erm_uninstall` (`hook.php:657-663`). `tools/ci_uninstall_check.sh`
  ya comprueba todas las tablas `glpi_plugin_erm_%`; se le suma una fila sembrada en la tabla nueva antes de
  desinstalar.
- Purga de la acción: hoy `Action` no tiene `cleanDBonPurge`; se agrega y borra sus vínculos. La purga de un riesgo
  borra sus acciones con `deleteChildrenAndRelationsFromDb` (`src/Risk.php:438`); **no verifiqué** que eso llame al
  `cleanDBonPurge` de cada acción: lo cubre una prueba, y si no lo hace se borra explícitamente como `Risk_Item`
  (`src/Risk.php:440`).
- Purga del ticket o la tarea: `ProjectTask` se suma al gancho `ITEM_PURGE` (`setup.php:79-83`; `Ticket` ya está por
  `Event_Item`); `plugin_erm_item_purge` (`hook.php:722`) borra el vínculo **y deja una línea en el historial de la
  acción** ("Trabajo asociado eliminado de GLPI: Ticket #123").

### Estado de cada vínculo
Se lee de la base, sin cachés (vale para reaperturas: al salir de resuelto/cerrado GLPI pone `solvedate`/`closedate`
en NULL, `CommonITILObject.php:2420-2429`).

| Estado | Ticket (`Ticket.php:3293`, `CommonITILObject.php:121-129`) | Tarea de proyecto |
|---|---|---|
| `missing` | no existe | no existe |
| `removed` | `is_deleted = 1` (papelera) | `is_deleted = 1` |
| `closed` | `SOLVED` (5) o `CLOSED` (6) | `percent_done = 100` o estado con `glpi_projectstates.is_finished = 1` |
| `started` | `ASSIGNED` (2), `PLANNED` (3), `WAITING` (4) | `percent_done > 0` o `real_start_date` cargada |
| `not_started` | `INCOMING` (1), `APPROVAL` (10) | el resto |

- **Fecha de cierre:** ticket `solvedate`, si falta `closedate` (resuelto cuenta como hecho; criterio pedido).
  Tarea: `real_end_date`. GLPI la pone sola solo con 100 % (`ProjectTask.php:727`): una tarea en estado terminado con
  menos de 100 % puede no tenerla → cierre con fecha desconocida.
- **Vencimiento propio:** ticket `time_to_resolve`; tarea `plan_end_date`. Vacío = sin vencimiento propio.
- **En espera:** un ticket `WAITING` cuenta como iniciado y pendiente. **No verifiqué** cómo GLPI 12 corre
  `time_to_resolve` al salir de espera con SLA; se usa el valor guardado.
- **Sin asignar:** ticket pendiente sin técnico ni grupo asignado (actor tipo 2 en `glpi_tickets_users` /
  `glpi_groups_tickets`): no cambia el estado, se cuenta en `counts.unassigned`.
- GLPI no tiene estado "cancelado" ni en tickets ni en tareas: un ticket cerrado por "no corresponde" cuenta como
  cerrado. Se documenta: el cierre es evidencia de que el trabajo terminó, no de su calidad.
- Plantillas de tarea (`is_template = 1`) no se pueden vincular.

### Estado de ejecución de la acción
`ActionExecution::evaluate(array $action, list<array> $links, string $now): array` es **pura** (sin base de datos,
probada en unidad). Válidos = vínculos `closed`, `started` o `not_started`. Los `removed`/`missing` no son pendientes
ni evidencia. Se aplica la primera regla que corresponde:

| # | Condición | Estado |
|---|---|---|
| 1 | No hay vínculos válidos | `no_work` (pantalla: estado declarado + "sin evidencia") |
| 2 | Todos los válidos `closed` | `done` |
| 3 | Hay pendientes y (venció `due_date` de la acción **o** algún pendiente pasó su vencimiento propio) | `delayed` |
| 4 | Algún válido `started` o `closed` | `in_progress` |
| 5 | El resto (vínculos, nada empezado, nada vencido) | `planned` |

Se calcula igual para cualquier estado declarado, también `cancelled` (los indicadores y discrepancias excluyen las
canceladas). Reapertura: un ticket reabierto vuelve a pendiente y la acción deja de ser `done` sin hacer nada.

**Avisos (`flags`):**

| Código | Cuándo |
|---|---|
| `declared_done_work_pending` | Declarada `done` y hay vínculos válidos sin cerrar |
| `work_done_not_declared` | Calculada `done` y declarada `planned` o `in_progress` |
| `overdue_without_work` | No `done`/`cancelled`, `due_date` vencida y `no_work` |
| `work_removed` | Algún vínculo `removed` o `missing` (informativo) |
| `close_date_unknown` | Calculada `done` y algún cierre sin fecha |

**A tiempo:** solo para calculadas `done`. `workClosedOn` = la fecha de cierre más tardía (parte fecha);
`onTime = workClosedOn <= due_date`. `null` si no hay `due_date` o alguna fecha de cierre falta. Es el indicador de
"se hizo de verdad y cuándo", independiente de lo que se declaró en `completion_date`.

**Forma de respuesta (estable, sin ids ni títulos del trabajo):**
```
{"status": "delayed", "declared": "in_progress",
 "flags": ["declared_done_work_pending"],
 "counts": {"total": 3, "closed": 1, "started": 1, "notStarted": 1, "removed": 0, "overdue": 1, "unassigned": 0},
 "workClosedOn": null, "onTime": null, "nextDue": "2027-01-15"}
```
`ActionExecution::forActions(list<int> $ids, string $now): array<int, array>` carga en bloque y llama a `evaluate`.

### Rendimiento
`forActions` hace siempre las mismas consultas, sea cual sea la cantidad de acciones: vínculos de las acciones; tickets
por `id IN (...)` (estado, fechas, `time_to_resolve`, `is_deleted`); tareas `LEFT JOIN glpi_projectstates`; asignados
de los tickets pendientes. Sin N+1 en la pestaña de tratamiento, Mi espacio, tablero, informe y API.
Excepción: la columna de la lista de acciones (búsqueda de GLPI) se pinta fila por fila; usa un memo por pedido y
cuesta como máximo una carga por fila de la página. Es solo de visualización (sin filtro ni orden). **No verifiqué** si
la búsqueda de GLPI 12 ofrece un punto para precargar la página entera; si existe, se usa.

### Permisos
- **Vincular y quitar:** derecho de actualizar acciones (`plugin_erm_treatment`, `Action::$rightname`,
  `src/Action.php:33`) y `canUpdateItem()` sobre la acción (que exige ver el riesgo, `HAVE_VIEW_RIGHT_ON_ITEM`,
  `src/Action.php:34`), como `Risk_Item::canEditRisk` (`src/Risk_Item.php:40`). Además, para vincular: poder **ver** el
  ticket o la tarea (`can($id, READ)`, como `src/Event_Item.php:110-113`); el selector solo ofrece lo visible
  (`ProjectTask::canViewItem` mira entidad, proyecto y equipo, `ProjectTask.php:118-133`). Para quitar un vínculo cuyo
  trabajo el usuario no ve, hace falta verlo, salvo que esté `removed`/`missing`.
- **Entidad del trabajo:** se acepta cualquier ticket o tarea que el usuario vea, aunque esté en otra entidad (es común
  que TI de una entidad atienda a otra). Pregunta abierta 2.
- **Quien mira:** cada vínculo muestra tipo, título, estado y vencimiento **solo si puede ver ese trabajo**; si no,
  una línea "N elementos asociados que no podés ver". El **estado de ejecución se calcula con todos los datos reales**
  y se muestra entero. Motivo: calcular solo con lo visible daría estados distintos para la misma acción según quién
  mire (una acción "realizada" para uno y "planificada" para otro) y rompería la comparación entre pantalla, tablero,
  API y pieza 3. Lo que se filtra es poco: un estado agregado y contadores, nunca ids, títulos ni contenido del trabajo en
  pantalla, historial, tablero, informe ni API de alto nivel. La API REST vieja de GLPI aplica la misma regla:
  su lista excluye los vínculos con trabajo que el usuario no puede leer (no se listan ni se cuentan) y la lectura directa
  de un vínculo omite `itemtype`, `items_id` y comentario cuando el trabajo no es legible. Es el mismo
  criterio que el aviso de controles fallados, que va como cantidad sin códigos (`src/Notifier.php:194`). Pregunta 1.
- **Historial:** etiqueta "Ticket #123" / "Tarea de proyecto #45", no el título (como `Risk_Item::label`,
  `src/Risk_Item.php:137`), para que el historial de la acción no muestre títulos a quien no ve el trabajo.

### Crear un ticket desde la acción
Botón "Crear ticket" en la pestaña nueva, visible con derecho de actualizar la acción **y** `Ticket::canCreate()`.
Abre un modal con valores precargados y editables: título = nombre de la acción; descripción = descripción de la acción
+ código y nombre del riesgo + enlace a la acción; entidad = la de la acción; solicitante = quien lo crea; asignado =
responsable de la acción si lo tiene (actores con `_actors`, `CommonITILObject.php:941`). No se carga
`time_to_resolve` (lo maneja el SLA; la demora ya se mide contra la fecha de la acción). El servidor hace `Ticket::add`
y `Action_Item::add` en **una transacción**: si cualquiera falla, no queda nada y se muestra el motivo. **No verifiqué**
cómo responden las plantillas de ticket con campos obligatorios a un `add` desde código; si las aplican, el modal muestra
el error y el usuario completa el ticket desde GLPI y lo vincula después. Pregunta 3.

### Pantalla
- **Pestaña "Trabajo asociado"** en la acción (`Action::defineTabs`, `src/Action.php:76`; `registerClass` con
  `addtabon` en `setup.php:62`): insignia del estado calculado al lado del declarado, avisos, "a tiempo" si aplica;
  lista de vínculos (tipo, enlace, estado, vencimiento, fecha de cierre, quién vinculó); selectores de Ticket y de
  Tarea de proyecto (`Dropdown::showSelectItemFromItemtypes`, como `src/Event_Item.php:201`, solo con lo visible);
  botón de crear ticket; quitar vínculo.
- **Formulario de la acción** (`templates/action_form.html.twig:26`): insignia calculada junto al estado.
- **Pestaña reversa "Acciones ERM"** en Ticket y Tarea de proyecto, solo con `Risk::canView()` y solo acciones de
  riesgos visibles (patrón `Event_Item::showForItem`, `src/Event_Item.php:210`).
- **Plan de tratamiento del riesgo** (`Action::displayTabContentForItem`, `src/Action.php:158`;
  `templates/actions_tab.html.twig:69`): columna "Ejecución" con insignia y aviso. Una carga en bloque.
- **Resumen del plan en el riesgo** (`Risk::treatmentPlanSummary`, `src/Risk.php:534`): cantidad de discrepancias.
- **Lista de acciones** (`Action::rawSearchOptions`, `src/Action.php:84`): opción nueva "Ejecución" (id libre, `nosearch`,
  `nosort`, `massiveaction` falso).
- **Mi espacio** (`src/MySpace.php:95-106`): insignia en mis acciones pendientes.

### Tablero, informe y detalle
- Tarjeta nueva "Ejecución verificada" en `Dashboard::show` (`src/Dashboard.php:435`), sobre acciones no canceladas de
  los riesgos activos visibles: **% con evidencia** (estado ≠ `no_work`); **% a tiempo** (`onTime = true` sobre
  calculadas `done` con `onTime` no nulo, mostrando el denominador); **discrepancias** (acciones con alguno de los tres
  primeros avisos).
- Detalle con el patrón de `DrillFilter`: tres filtros por ids de riesgo nuevos en `KEYS` e `ID_FILTERS`
  (`src/DrillFilter.php:27,30`): `noevidence`, `latework`, `discrepancy` (riesgos con al menos una acción en esa
  situación); conjuntos en `Dashboard::showList` (`src/Dashboard.php:503`) y chips (`src/Dashboard.php:543`). El detalle
  lista riesgos (como hoy); la acción puntual se ve en su plan de tratamiento.
- Informe de Directorio (`Report::data`, `src/Report.php:101-123`): los mismos tres valores en una línea.

### Avisos por correo
Sin avisos nuevos. "Vencida" sigue significando lo mismo en todos lados: fecha de la acción pasada y estado
**declarado** distinto de `done`/`cancelled` (`Reminder::actionAlert`, `src/Reminder.php:58`; `Notifier::collect`,
`src/Notifier.php:157`; `Dashboard::alerts`, `src/Dashboard.php:102`; `src/Action.php:143,168`). Si todo el trabajo
está cerrado pero la acción no se marcó, el aviso sigue saliendo: es lo que lleva a actualizarla. "Demorada" es otra
señal, solo en pantalla, API y pieza 3. Pregunta 4.

### API (prefijo `/ERM`)
| Ruta | Qué hace |
|---|---|
| `GET /Action`, `/Action/{id}` | Agregan `execution` (solo lectura, la forma de arriba) |
| `GET /Action/{id}/Item` | Vínculos visibles (`itemtype`, `items_id`, `state`, `dueDate`, `closedOn`, `comment`) y `hiddenCount` |
| `POST /Action/{id}/Item` | `{"itemtype": "Ticket"|"ProjectTask", "items_id": n, "comment": "..."}` |
| `DELETE /Action/{id}/Item/{linkId}` | Quitar un vínculo |

- `execution` no va en el esquema buscable: el `x-mapper` de GLPI corre por fila (`Search.php:1164-1176`), o sea N+1.
  `ReadController` (`src/Api/ReadController.php:79-93`, `:219`) toma la página que devuelve `searchBySchema`, junta los
  ids y llama a `forActions` una vez. Se documenta en el esquema `ERMAction` (`src/Api/Schemas.php:91`) como solo
  lectura. GraphQL no lo trae en esta versión (se documenta).
- Escrituras con la capa común: `ApiWriter::run` (simulación con `dry_run`, transacción, `src/Api/ApiWriter.php:39`),
  mismos 403/404/422 (`:89-99`) y mismos chequeos que `updateAction` (`src/Api/WriteController.php:180-208`): acción
  no visible → `not_found`; sin derecho → `not_allowed`. Quitar un vínculo no es borrar datos de negocio; la regla
  "sin borrar" de la API (spec 2026-12-16) sigue valiendo para riesgos y acciones.
- Códigos nuevos: `invalid_itemtype` (422, tipo fuera de la lista), `invalid_target` (422, el ticket o la tarea no existe,
  no se ve o es plantilla: la misma respuesta para no revelar existencia), `already_linked` (422). Un `linkId` ajeno a
  la acción → `not_found`.
- Crear tickets por API queda afuera: se usa la API de GLPI y después `POST /Action/{id}/Item`.

### Historial
En la acción, con `Log::HISTORY_LOG_SIMPLE_MESSAGE` (como `src/Event_Item.php:128`): "Trabajo asociado: Ticket #123
vinculado", "... desvinculado", "... eliminado de GLPI", "Ticket #123 creado desde la acción". El estado calculado no
deja historial (no se guarda).

### Pieza 3
Consume `ActionExecution::forActions` y la forma de respuesta; no lee la tabla de vínculos directamente. `nextDue`,
`counts.overdue` y `counts.unassigned` están pensados para antigüedad y escalamiento.

## Pruebas
- **Unidad** (`tests/Unit/ActionExecutionTest.php`), tabla de casos de `evaluate`: sin vínculos; todos removidos;
  todo cerrado (ticket resuelto, cerrado, tarea 100 %, tarea en estado terminado con menos de 100 %); un pendiente con
  la acción vencida; pendiente con su propio vencimiento pasado y la acción en fecha; en espera; nada empezado y en
  fecha; mezcla cerrado + no empezado; reabierto; los cinco avisos; `onTime` verdadero, falso, sin fecha de acción, con
  cierre sin fecha; acción cancelada. Más los nuevos filtros de `DrillFilterTest`.
- **Integración** contra GLPI real: vincular con y sin derecho de acción, sin ver el ticket, con "solo míos" en
  proyectos; duplicado; plantilla de tarea; quitar; vista con trabajo oculto (sin títulos, mismo estado calculado);
  papelera y restauración del ticket; purga del ticket, de la tarea, de la acción y del riesgo (sin vínculos huérfanos,
  línea en el historial); crear ticket desde la acción (todo o nada); consultas constantes de `forActions` con 1 y 50
  acciones; API: cada ruta, códigos nuevos, `dry_run` sin rastro, `execution` en lista y detalle; desinstalación.

## Documentación
Manual de usuario (sección 5 "Plan de tratamiento": trabajo asociado, estados y avisos; sección 16 "Tablero"), guía de
administración (permisos sobre tickets y proyectos, sección 3), guía de API (rutas, `execution`, códigos), guías rápidas
(responsable de acciones, CRO, auditoría interna), CHANGELOG, en es, en y pt_BR; cadenas nuevas en `locales`.
`PLUGIN_ERM_VERSION` 2.7.0 (`setup.php:47`) y `plugin.xml`; sigue `beta`.

## Decisiones del responsable (2026-12-17)
Respondidas por el usuario; todas siguen la recomendación del diseño.
1. **Visibilidad del estado:** se muestra a todos el estado calculado y los contadores, aunque no vean el trabajo;
   nunca títulos ni ids.
2. **Entidades:** se puede vincular cualquier ticket o tarea de proyecto que quien vincula pueda ver, también de otra
   entidad.
3. **Ticket creado desde la acción:** solicitante = quien lo crea; asignado = responsable de la acción; entidad de la
   acción; sin fijar `time_to_resolve` (lo define el SLA).
4. **Aviso de acción vencida:** sigue saliendo aunque todo el trabajo esté cerrado; sin cambios en 2.7.0.
5. **Purga del ticket o la tarea:** se borra el vínculo y queda una línea en el historial de la acción.

## Queda a cargo de quien implemente
Nombres finales de clases y plantillas, id de la opción de búsqueda, diseño visual de insignias y tarjeta, forma exacta
del modal de creación.
