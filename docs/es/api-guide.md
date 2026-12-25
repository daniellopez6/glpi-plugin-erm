# Guía de la API - ERM (Gestión de riesgos corporativos)

Versión del plugin: 2.10.x · GLPI 12.0.x · PHP 8.2+

Desde la 2.6.0 el plugin publica sus datos y operaciones en la **API de alto nivel** de GLPI (la que tiene OpenAPI y
OAuth 2), bajo el prefijo `/ERM`. Está pensada para integraciones y agentes de IA: sigue los mismos derechos, entidades
y reglas que la pantalla, toda escritura se puede simular (`dry_run`) y cada rechazo trae un código de error estable.

La API anterior (`apirest.php`, "API vieja") sigue funcionando como antes, con dos cambios que se describen en la
sección 4 y en el CHANGELOG.

## Contenido

1. [Habilitar la API y crear el cliente OAuth](#1-habilitar-la-api-y-crear-el-cliente-oauth)
2. [Cuentas de servicio y agentes de IA](#2-cuentas-de-servicio-y-agentes-de-ia)
3. [Permisos](#3-permisos)
4. [Aceptar riesgos por la API](#4-aceptar-riesgos-por-la-api)
5. [Convenciones](#5-convenciones)
6. [Rutas](#6-rutas)
7. [Escritura: respuesta, dry_run y códigos de estado](#7-escritura-respuesta-dry_run-y-códigos-de-estado)
8. [Códigos de error](#8-códigos-de-error)
9. [Campos](#9-campos)
10. [Límites](#10-límites)
11. [Ejemplos](#11-ejemplos)

## 1. Habilitar la API y crear el cliente OAuth

1. **Configuración → General → API**: active **Habilitar API** (la de alto nivel; el interruptor de "API heredada" que
   está debajo es otro y no hace falta). La pantalla muestra la URL de la API.
2. **Configuración → Clientes OAuth → Agregar**: póngale un nombre, elija el tipo de concesión **Contraseña** (la que usa
   esta guía) y el alcance **api**. Guarde y copie el **ID de cliente** y el **Secreto del cliente**.
3. Pida un token con el usuario y la contraseña del usuario de GLPI con el que va a actuar la integración:

```bash
curl -s -X POST https://glpi.example.com/api.php/token \
  -d grant_type=password \
  -d client_id='<client-id>' \
  -d client_secret='<client-secret>' \
  -d username='svc-erm' \
  --data-urlencode password='<password>' \
  -d scope=api
```

```json
{"token_type":"Bearer","expires_in":3600,"access_token":"<access-token>","refresh_token":"<refresh-token>"}
```

4. Envíe el token en cada pedido: `Authorization: Bearer <access-token>`. Cuando venza, pida otro.

GLPI genera el documento OpenAPI de todas las rutas, las del plugin incluidas, en `https://glpi.example.com/api.php/doc.json`.
La URL de la API acepta la versión (`/api.php/v2/ERM/Risk`) o ninguna (`/api.php/ERM/Risk`); los ejemplos usan la primera.

Guarde el secreto del cliente y la contraseña en un gestor de secretos, nunca en un repositorio.

## 2. Cuentas de servicio y agentes de IA

Un programa o un agente de IA que usa la API actúa **como un usuario de GLPI** y tiene exactamente los derechos de ese
usuario.

- Cree un **usuario dedicado** por cada integración, con un perfil que tenga solo los derechos que necesita (por
  ejemplo, lectura del "Registro de riesgos corporativos", o lectura y modificación). No reutilice la cuenta de una
  persona.
- **No dé a las cuentas de servicio ni de IA el derecho "Aceptar riesgos"** (`plugin_erm_accept`). La aceptación es una
  decisión del Comité de riesgos o de la Dirección. El perfil "ERM - Comité de riesgos" tiene ese derecho: no lo asigne a
  una cuenta de servicio.
- Tampoco les dé el derecho de modificar "Categorías, apetito y tolerancia" salvo que la integración administre de verdad
  la política de revisión: con él el usuario puede cambiar la política de revisión (y, en el perfil Comité de riesgos,
  la opción descrita en la sección siguiente).
- Restrinja la cuenta por entidad y, si solo debe ver una parte de los riesgos, con "Ver propios".

## 3. Permisos

Nadie ve ni modifica por la API lo que no podría ver o modificar en pantalla.

- Los derechos son los mismos que en pantalla: `plugin_erm` (riesgos), `plugin_erm_treatment` (acciones, KRI y
  mediciones), `plugin_erm_config` (categorías y política de revisión), `plugin_erm_event` (eventos) y
  `plugin_erm_accept` (aceptación).
- Las **entidades** son las mismas: las entidades activas del usuario. Un registro de una entidad a la que el usuario no
  llega no existe para la API (404).
- **"Ver propios"** se respeta en las listas, en cada elemento y en las acciones, KRI, mediciones y revisiones de un
  riesgo. Las acciones, mediciones y revisiones solo se alcanzan a través de un riesgo que el usuario ve. Para un riesgo
  que no ve, la respuesta es la misma que para uno que no existe (404): no se revela la existencia de riesgos ajenos.
  Vale también para GraphQL (solo lectura), que usa los mismos esquemas.
- Elija el **perfil y la entidad** con los que trabaja el pedido mediante encabezados (deben ser de los que tiene el
  usuario):

| Encabezado | Valor |
|---|---|
| `GLPI-Profile` | Id del perfil. Si falta, el perfil por defecto del usuario. |
| `GLPI-Entity` | Id de la entidad. Si falta, la entidad por defecto del usuario. |
| `GLPI-Entity-Recursive` | `true` para incluir las entidades hijas. |

Los ids de perfil y de entidad son los de GLPI (Administración → Perfiles / Entidades).

| Operación | Derecho necesario |
|---|---|
| Leer riesgos, sus revisiones, acciones, KRI y mediciones; `ReviewCompliance` | Ver riesgos (todos o propios) |
| Leer eventos | Ver eventos de pérdida |
| Leer categorías | Lo mismo que en pantalla (lectura del registro o de las categorías) |
| Crear / modificar un riesgo | Crear / actualizar (o actualizar propios) riesgos |
| Crear / modificar una acción; registrar una medición | Crear / actualizar en "Tratamiento y seguimiento", y ver el riesgo |
| Registrar una revisión | El derecho de actualizar ese riesgo (responsable, gestor o comité) |
| Leer la política de revisión y los puntos de partida | Lectura de "Categorías, apetito y tolerancia" y acceso a la entidad |
| Guardar la política, adelantar revisiones (**también como simulación**) | Actualización de "Categorías, apetito y tolerancia" y acceso a la entidad |
| Leer riesgos desatendidos; simular el escalamiento | Ver riesgos (todos o propios) |
| Leer los plazos de riesgos desatendidos | Lectura de "Categorías, apetito y tolerancia" y acceso a la entidad |
| Guardar los plazos de riesgos desatendidos (**también como simulación**); ejecutar el escalamiento de verdad | Actualización de "Categorías, apetito y tolerancia" y acceso a la entidad (en la ejecución real, a cada entidad a la que avisaría). Nunca "Aceptar riesgos" |

## 4. Aceptar riesgos por la API

La opción **Permitir aceptar riesgos por API** decide si la API puede aceptar, revocar o extender la aceptación de un
riesgo.

- Está **desactivada** por defecto, tanto en una instalación nueva como en una actualización.
- Vive en **la pestaña ERM de la entidad raíz** (Administración → Entidades → entidad raíz → ERM), tarjeta "Aceptación de
  riesgos por la API". Solo se cambia **en pantalla**, con un usuario que pueda actualizar "Categorías, apetito y
  tolerancia" y tenga acceso a la entidad raíz. Ninguna API puede modificarla, tampoco la configuración general de GLPI.
  **El perfil Comité de riesgos tiene ese derecho**, así que quien acepta riesgos también puede activar la opción.
- Cada cambio queda **registrado** en el historial de la entidad raíz, con quién y cuándo.
- **Mientras está desactivada**, todo pedido que entre por una API rechaza poner o sacar el estado `accepted` y cambiar
  `acceptance_valid_until`, sin importar los derechos del usuario (código `acceptance_not_allowed`). Vale para **todas**
  las API de GLPI: la de alto nivel (`/ERM`) y la **API vieja (`apirest.php`)**; GraphQL es de solo lectura y no escribe. En pantalla no cambia nada.
- **Mientras está activada**, aceptar, revocar y extender por la API sigue las mismas reglas que en pantalla: el usuario
  debe tener el derecho "Aceptar riesgos", rige la segregación de funciones (no aceptan el responsable, el grupo
  responsable ni los responsables de acciones y KRI) y la decisión de tratamiento debe ser "Aceptar". El historial del
  riesgo indica que el cambio se hizo por la API.
- La **revocación automática** (cuando cambia lo aceptado) funciona en ambos casos: la respuesta trae la advertencia
  `acceptance_revoked`.

Active la opción solo si entiende la consecuencia: **cualquier programa o agente de IA que use un usuario con el derecho
"Aceptar riesgos" podrá aceptar riesgos.** La pantalla lo advierte junto a la casilla.

## 5. Convenciones

- URL base: `https://glpi.example.com/api.php/v2`. Contenido: JSON (`Content-Type: application/json` en los cuerpos;
  cualquier otro tipo de cuerpo se rechaza con `invalid_value`).
- Las listas aceptan los parámetros estándar de GLPI: `filter` (RSQL, por ejemplo `filter=status==in_treatment`),
  `start`, `limit` y `sort`. La respuesta trae `Content-Range` (`0-49/130`) y es `206` cuando hay más filas que las
  devueltas. Las revisiones y mediciones de un riesgo o un KRI se listan de la más antigua a la más reciente, solo con
  `start` y `limit`.
- **Se lee con objetos, se escribe con enteros.** En las lecturas, los registros relacionados son objetos
  `{"id":..,"name":..}` (`entity`, `category`, `owner`, `group`). En las escrituras se envía el **id entero**
  (`"owner": 7`, `"category": 3`); `0` o `null` los vacía. En esos objetos solo se pueden seleccionar o filtrar `id` y
  `name`.
- Filtrar por una propiedad que el esquema no expone se **ignora** (no es un error): verifique el resultado.
- Las fechas son `AAAA-MM-DD`; las marcas de tiempo se leen en ISO 8601. Una cadena vacía o `null` vacía una fecha.
- El texto de `message` sigue el idioma del pedido (`Accept-Language`) o del usuario. No programe contra él: use `code` y
  `field`.

## 6. Rutas

Todas las rutas empiezan con `/ERM`. Los `{id}` son enteros.

### Lectura

| Ruta | Qué devuelve | Parámetros |
|---|---|---|
| `GET /Risk` | Riesgos | `filter`, `start`, `limit`, `sort` |
| `GET /Risk/{id}` | Un riesgo | |
| `GET /Risk/{id}/Review` | Revisiones del riesgo, de la más antigua a la más reciente | `start`, `limit` |
| `GET /Action`, `GET /Action/{id}` | Acciones de tratamiento | como `/Risk` |
| `GET /Action/{id}/Item` | Trabajo asociado a la acción (tickets y tareas de proyecto) que el usuario ve, más `hiddenCount` | |
| `GET /Indicator`, `GET /Indicator/{id}` | KRI | como `/Risk` |
| `GET /Indicator/{id}/Value` | Mediciones de un KRI, de la más antigua a la más reciente | `start`, `limit` |
| `GET /Event`, `GET /Event/{id}` | Eventos de pérdida | como `/Risk` |
| `GET /Category`, `GET /Category/{id}` | Categorías (`plugin_erm_categories_id` es el id del padre) | como `/Risk` |
| `GET /ReviewCompliance` | Cumplimiento de revisiones (abajo) | `entity` (opcional) |
| `GET /Entity/{id}/ReviewPolicy` | Política de revisión de la entidad | |
| `GET /ReviewPolicy/Preset/{name}` | Celdas de un punto de partida (`standard`, `demanding` o `annual`). No guarda nada | `entity` (opcional) |
| `GET /Risk/Neglected` | Riesgos que nadie está tratando, del más urgente al menos (abajo) | `entities_id`, `level`, `reason` (opcionales) |
| `GET /Entity/{id}/NeglectPolicy` | Matriz de plazos de riesgos desatendidos de la entidad (abajo) | |

**`GET /ReviewCompliance`** trabaja sobre los riesgos que no están eliminados ni cerrados y que el usuario ve, en las
entidades activas o en la indicada en `entity` (se exige acceso a ella). Devuelve:

| Campo | Significado |
|---|---|
| `active` | Riesgos considerados |
| `current` | Riesgos cuya fecha de revisión es hoy o posterior (sin fecha, no está vigente) |
| `reviewed` | Revisiones hechas en los últimos 12 meses |
| `onTime` | De esas, las hechas hasta su fecha límite (la primera revisión de un riesgo cuenta como a tiempo) |
| `lateReviewIds` | Ids de los riesgos con al menos una revisión tardía en los últimos 12 meses |
| `notCurrentIds` | Ids de los riesgos con la fecha de revisión vencida o sin fecha |

**`GET /Category/{id}`** usa el mismo esquema que la lista; sus campos están en la sección 9.

**`GET /Entity/{id}/ReviewPolicy`** devuelve `entity` `{id,name}`, `eventDays` (`own`: valor de la entidad o `null`;
`effective`: el que se aplica) y `rows`: una fila por categoría raíz más la fila general (`id` 0), cada una con sus
`cells`: `level` (`low`, `medium`, `high`, `critical`), `input` (valor guardado por esta entidad, vacío si hereda),
`effective` (meses que se aplican) y `origin` (`own`, `inherited` o `starter`). Solo se incluyen las categorías que la
entidad puede usar. Una entidad que no existe y una a la que el usuario no llega reciben la misma respuesta (403).

### Escritura

| Ruta | Qué hace | Cuerpo |
|---|---|---|
| `POST /Risk` | Crea un riesgo | Campos del riesgo (sección 9) |
| `PATCH /Risk/{id}` | Cambia los campos enviados | Campos del riesgo |
| `POST /Risk/{id}/Review` | Registra una revisión (una foto del riesgo; las revisiones no se modifican) | `comment` (obligatorio), `review_date`, `next_review_date`, `conclusion`, `participants` |
| `POST /Action` | Crea una acción de un riesgo (toma la entidad del riesgo) | `risk` (obligatorio, id del riesgo) y campos de la acción |
| `PATCH /Action/{id}` | Cambia los campos enviados (no se cambian el riesgo ni la entidad) | Campos de la acción |
| `POST /Action/{id}/Item` | Vincula un ticket o una tarea de proyecto a la acción | `itemtype` (`Ticket` o `ProjectTask`), `items_id` (obligatorios), `comment` (hasta 255 caracteres) |
| `DELETE /Action/{id}/Item/{linkId}` | Quita un vínculo (no borra el ticket ni la tarea) | ninguno |
| `POST /Indicator/{id}/Value` | Registra una medición de un KRI | `value` (obligatorio), `value_date`, `comment` |
| `PUT /Entity/{id}/ReviewPolicy` | Guarda celdas de la política de revisión | `cells`, `event_review_days` |
| `POST /Entity/{id}/ReviewPolicy/BringForward` | Adelanta la próxima revisión de los riesgos que exceden la política | ninguno |
| `PUT /Entity/{id}/NeglectPolicy` | Guarda celdas de la matriz de plazos de riesgos desatendidos | `cells` |
| `POST /Risk/Neglected/Escalate` | Avisos del escalamiento de riesgos desatendidos: es una simulación salvo que se envíe `dry_run=false` | `entities_id`, `level`, `reason` (opcionales) |

Todas aceptan `dry_run` (sección 7), por defecto `false`, salvo en `BringForward` y `Escalate`, donde es `true`. **No** se puede por la API borrar ni purgar, escribir eventos, definir KRI,
vínculos de un riesgo con otros elementos (salvo el trabajo de una acción), documentos, sistemas de IA ni reportes.

**`PUT /Entity/{id}/ReviewPolicy`**
- `cells` debe ser un objeto JSON (un arreglo JSON se rechaza con `invalid_value`) `{"<categoryId>": {"<level>": meses|null}}`. La categoría `0` es la fila general. Los meses son
  enteros de 1 a 36; `null` hace que la celda herede. Las celdas que no se envían no se tocan.
- `event_review_days` (días que cuenta un evento, de 1 a 365; `null` hereda) solo se cambia si se envía.
- Todo se valida antes de guardar y se guarda en una sola transacción: si una celda está mal no se guarda nada.
- Un cuerpo vacío (o sin cambios) es `ok` y no deja historial.

**`POST /Entity/{id}/ReviewPolicy/BringForward`** adelanta a hoy más sus meses la próxima revisión de los riesgos de la
entidad (y sus entidades hijas) que exceden la política. Nunca atrasa una fecha. **Es una simulación salvo que se envíe
`dry_run=false`.** Devuelve `moved` y `skipped` (totales), `ids` (movidos, o que se moverían) y `skippedIds` (omitidos
porque el usuario no puede modificarlos). Los ids solo incluyen riesgos que el usuario ve; los totales pueden incluir
riesgos de entidades hijas a las que el usuario no llega, que se cuentan pero no se nombran.

### Riesgos desatendidos

Un riesgo está desatendido cuando un motivo (detenido en su estado, revisión vencida, acción vencida o sin responsable,
impacto alto sin tratamiento) duró por lo menos el plazo de su nivel y tipo; los riesgos cerrados y aceptados nunca
cuentan (las reglas se explican en el [manual de usuario](user-manual.md#52-riesgos-desatendidos)). Los plazos salen de
una matriz por entidad, categoría raíz y nivel, con valores iniciales de 7, 15, 45 y 90 días (Crítico, Alto, Medio, Bajo)
y un rango de 1 a 365. Los niveles 1, 2 y 3 se alcanzan a 1, 2 y 3 veces el plazo, contados desde el día en que empezó el
motivo.

**`GET /Risk/Neglected`** devuelve un arreglo JSON (vacío si no hay ninguno) con los riesgos que el usuario puede ver, del
más urgente al menos. Filtros en la URL: `entities_id` (la entidad y sus hijas), `level` (`low`, `medium`, `high`,
`critical`: el nivel residual del riesgo, si no el inherente, si no medio) y `reason` (`stalled_state`,
`overdue_review`, `overdue_action`, `no_treatment`). Un filtro desconocido o un valor inválido es `unknown_field` o
`invalid_value` (422); una entidad fuera de alcance o inexistente es `not_allowed` (403), con
`{"errors":[{"code","field","message"}]}`. Campos de cada elemento (sección 9): `id`, `name`, `entities_id`, `level`,
`owner_id`, `deadline_days`, `escalation_level`, `urgency` y `reasons`.

**`POST /Risk/Neglected/Escalate`** calcula los avisos del escalamiento: a quién se avisaría, en qué nivel y por qué.
**Es una simulación salvo que se envíe `dry_run=false`**, y una simulación no envía ni escribe nada. Acepta los mismos
filtros que la lista, en el cuerpo (`entities_id`, `level`, `reason`), y responde
`{"ok", "dryRun", "sent", "plan": [{"risk_id", "level", "reason", "days", "recipients": [userId...]}]}`: `plan` tiene un
aviso por riesgo y motivo, `recipients` son ids de usuario limitados a quienes pueden ver el riesgo, y `sent` es la
cantidad de avisos realmente enviados (0 en una simulación). La ejecución real:
- exige el derecho de modificar la configuración de ERM ("Categorías, apetito y tolerancia" con Actualizar) **en cada
  entidad de los avisos que enviaría**, y nunca el derecho de aceptar riesgos; si no, responde `not_allowed` (403) y no
  envía nada;
- sólo envía si el administrador activó las notificaciones de GLPI y la notificación de escalamiento (se crea inactiva:
  guía de administración, 5.1); si no, `sent` es 0 y **no se registra nada como enviado**;
- registra cada aviso enviado (no repite el mismo nivel y motivo antes de 7 días, ni envía un nivel menor después de uno
  mayor) y deja una línea en el historial del riesgo;
- corre con los derechos del usuario. La acción automática diaria `ermescalate` es la que avisa a todas las entidades;
  esta ruta es para uso a pedido.

Un rechazo viene con `"ok": false`, `"sent": 0` y `"plan": []`. La simulación sólo exige lectura de riesgos. `dry_run`
acepta los mismos valores y grafías que las demás escrituras (sección 7).

**`GET /Entity/{id}/NeglectPolicy`** devuelve `entity` `{id,name}` y `rows`: una fila por categoría raíz (con `key`, la
clave de texto de la categoría, y `name`) más la fila general (`key` `*`), cada una con sus `cells`: `level` (`low`,
`medium`, `high`, `critical`), `input` (valor guardado por esta entidad, como texto, vacío si hereda), `effective` (días
que rigen) y `origin` (`own`, `inherited` o `starter`). Exige lectura de "Categorías, apetito y tolerancia" y acceso a la
entidad; una entidad que no existe y una a la que el usuario no llega reciben la misma respuesta (403).

**`PUT /Entity/{id}/NeglectPolicy`**
- El cuerpo sólo acepta `cells`: un objeto JSON `{"<claveDeCategoría>": {"<nivel>": días|null}}`, donde `*` es la fila
  general y las claves son las que devuelve el `GET`. Los días son enteros de 1 a 365 (un entero o un texto de dígitos);
  `null` (o el texto vacío) hace que la celda herede. Las celdas que no se envían no se tocan.
- Todo se valida antes de guardar y se guarda en una transacción: si una celda está mal, no se guarda nada. Los errores
  son `invalid_days`, `unknown_level` y `unknown_category`, con `field` `cells.<claveDeCategoría>.<nivel>`
  (`cells.<claveDeCategoría>` para el último); otro campo del cuerpo es `unknown_field`, y un `cells` que no es un
  objeto, `invalid_value`.
- Exige "Categorías, apetito y tolerancia" con Actualizar y acceso a la entidad (**también como simulación**). Un cuerpo
  vacío es `ok` y no deja historial; cada cambio deja una línea en el historial de la entidad. La respuesta es la de
  toda escritura (sección 7); `id` es el id de la entidad.

### Normas

El catálogo de normas (manual de usuario, 5.3) tiene seis rutas. El idioma de los nombres es el del usuario del token.
El contenido que trae el plugin es un borrador a validar por quien conozca la norma y una guía que no reemplaza a la
norma. **Las normas propias se crean, cambian y borran sólo en la pantalla de la entidad, no por la API en esta
versión.**

**`GET /Standards`** devuelve un arreglo con las normas disponibles para la entidad activa del token, o la de
`entities_id`: `key`, `number`, `title`, `managed_in_grc`, `custom`, `active` y `area_count`. Una entidad fuera de
alcance es `not_allowed` (403) y un parámetro desconocido `unknown_field` (422), con `{"errors":[{"code","field","message"}]}`.

**`GET /Standards/{key}/Coverage`** devuelve la cobertura de una norma **activa**: `standard`, `summary` (áreas
`uncovered`, `at_risk` y `covered`) y `areas`, cada una con `key`, `name`, `summary`, `state`, `counts` (`treated`,
`untreated`, `pending`) y `risks` (`id`, `name`, `state`). Sólo se cuentan o listan los riesgos que el usuario puede
leer. Una norma gestionada en GRC Manager no tiene áreas. Una norma desconocida o inactiva es `not_found` (404). Filtro:
`entities_id` (la entidad y sus hijas). Las reglas son las de la pantalla (manual de usuario, 5.3).

Desde 2.12.0 cada área trae además `evidence` y cada riesgo `gaps`, y la respuesta agrega `evidence_summary`.
`evidence` es `proven` o `unproven` en las áreas **cubiertas** y `null` en las parciales o sin cubrir. `gaps` es `null`
en un riesgo no tratado y, en uno tratado, la lista de lo que falta: `review` (sin revisión registrada cuya próxima
fecha no pasó) y/o `work` (sin acción no cancelada con un ticket o una tarea de proyecto vinculados, iniciados o
cerrados); una lista vacía significa con respaldo (un riesgo cerrado o aceptado siempre la tiene vacía). `evidence_summary` es
`{"proven": n, "unproven": n}` sobre las áreas cubiertas. `summary`, `state` y `counts` no cambian y rigen los mismos
derechos de lectura. No es una medida de cumplimiento (manual de usuario, 5.3).

**`GET /Standards/Overview`** (2.11.0) devuelve `standards`: una fila por norma activa con `key`, `number`, `title`,
`basis` (`areas`: por áreas vinculadas a riesgos; `grc`: por pruebas de efectividad de GRC Manager), `full`, `partial`,
`none` y `total`. Sólo la fila `grc` (ISO 27001) trae además `themes` (`A.5` a `A.8`, cada uno con `full`, `partial`,
`none`, `total` y `risks`); esa fila aparece sólo si GRC Manager está activo y el usuario puede leerlo. Filtro:
`entities_id` (la entidad y sus hijas). Las cifras de controles de 27001 (`full`, `partial`, `none`, `total`) son globales a GRC
Manager y el filtro de entidad no las cambia; `themes.*.risks` cuenta vínculos control-riesgo (un riesgo vinculado a dos
controles de un tema cuenta dos veces) de los riesgos de GRC que el usuario ve en las entidades activas de la sesión, y
el filtro tampoco lo cambia. Los controles con código fuera de A.5 a A.8 cuentan en `total` pero en ningún tema, así que
los temas pueden sumar menos que `total`. Sin cifras de GRC la fila de 27001 no aparece. Una entidad fuera de
alcance es `not_allowed` (403) y un parámetro desconocido o un `entities_id` inválido, `unknown_field` / `invalid_value`
(422). `Overview` no es una clave de norma. Las reglas están en el manual de usuario, 5.3.

**`GET /Risk/{id}/StandardAreas`** devuelve `risk_id`, `links` (`standard`, `area`, `standard_number`, `standard_title`,
`area_name`, `summary`, `orphan` y `standard_active`) y `suggestions` (lo mismo sin los dos últimos). Requiere acceso de
lectura al riesgo; uno que no existe y uno que el usuario no puede leer dan el mismo 404. **Una sugerencia es una
propuesta: nunca se vincula sola.**

**`PUT /Risk/{id}/StandardAreas`** **reemplaza todo el conjunto** de áreas del riesgo por el que se envía:

```json
{"links": [{"standard": "iso9001", "area": "supplier_reliability"}], "dry_run": false}
```

- **Es una simulación salvo que se envíe `dry_run=false`** (como `BringForward`): una simulación valida, informa y no
  cambia nada. `dry_run` se interpreta como en la sección 7; los valores raros (`null`, `""`, una lista, `"maybe"`) son
  `invalid_value` y no se cambia nada.
- Requiere el derecho de editar la evaluación del riesgo, no solo de aceptarlo: un perfil con solo el derecho de
  aceptación es rechazado (**también como simulación**). Cada par **nuevo** debe existir en el
  catálogo de la entidad del riesgo y su norma debe estar activa allí: si no, `unknown_area` o `standard_inactive`, con
  `standard` y `area` en el error. **Los pares ya vinculados se conservan** si se reenvían aunque la norma se haya
  desactivado o el área haya salido del catálogo; dejar un par afuera lo quita.
- La respuesta: `ok`, `dryRun`, `saved` (vínculos agregados), `removed` (quitados), `removedLinks` (los pares quitados, o
  que se quitarían) y `errors` (`code`, `standard`, `area`, `field`, `message`). Cada cambio deja una línea en el
  historial del riesgo. Otro campo en el cuerpo es `unknown_field`; un `links` que no es una lista, o un elemento que no
  tiene exactamente `standard` y `area`, `invalid_value`.

**`GET /Entity/{id}/Standards`** devuelve `entity` `{id,name}` y `standards`: de cada una `key`, `number`, `title`,
`custom`, `managed_in_grc`, `explicit` (la elección propia de esta entidad: `true`, `false` o `null` si hereda),
`effective` (lo que rige) y `source_entity` (la entidad cuya elección rige; `null` si nadie eligió, porque una norma está
**inactiva por defecto**). Requiere el derecho de configuración de ERM (**Categorías, apetito y tolerancia**) y acceso a
la entidad; una entidad que no existe y una fuera de alcance reciben el mismo 403.

**`PUT /Entity/{id}/Standards`** cuerpo `{"standards": {"iso9001": true, "iso37001": false, "iso37301": null}}`: `true`
activa, `false` desactiva, `null` quita la elección de la entidad para que herede; las claves que no se envían no se
tocan. Todo se valida primero y se guarda en una sola transacción. Una clave desconocida es `unknown_key` (422, `field`
`standards.<clave>`); un valor que no es `true`, `false` ni `null`, `invalid_value`. Requiere el derecho de
configuración con Actualizar en la entidad (**también como simulación**). **Aquí el valor por defecto es aplicar**
(`dry_run=true` simula), a diferencia de `PUT /Risk/{id}/StandardAreas`. La respuesta es la de toda escritura (sección
7); cada cambio deja una línea en el historial de la entidad.

Ninguna de las rutas crea derechos: las cuentas de servicio y de IA siguen sin tener el derecho de aceptar riesgos y
nada de esto lo usa.

## 7. Escritura: respuesta, dry_run y códigos de estado

Toda escritura responde el mismo JSON (`BringForward` agrega sus contadores):

```json
{"ok": false, "dryRun": true, "id": null,
 "errors":   [{"code": "acceptance_not_allowed", "field": "status", "message": "..."}],
 "warnings": []}
```

| Campo | Significado |
|---|---|
| `ok` | `true` si el cambio se aplicó (o, en una simulación, se aplicaría) |
| `dryRun` | `true` si fue una simulación |
| `id` | Id del elemento creado o modificado; `null` en una simulación o cuando `ok` es `false` |
| `errors` | Lo que se rechazó: `code` (estable), `field` (campo del cuerpo, o `null`) y `message` |
| `warnings` | Lo que el cambio hizo además de lo pedido (por ejemplo `acceptance_revoked`). Vacío si `ok` es `false` |

| Estado | Cuándo |
|---|---|
| `201` | Creado (`POST` que no es simulación) |
| `200` | Modificado, o simulación correcta de cualquier escritura |
| `403` | Falta un derecho (`not_allowed`) |
| `404` | El elemento o su riesgo no existe o no se puede ver (`not_found`) |
| `422` | Una regla o la validación lo rechazó (cualquier otro código) |

Un estado de error siempre viene con `"ok": false` y no se guarda nada.

### dry_run

`dry_run=true` ejecuta la operación real, con las mismas reglas, **dentro de una transacción que se deshace**: no deja
datos, ni historial, ni notificaciones en cola. Va en el cuerpo (`"dry_run": true`) o en la URL (`?dry_run=true`).

- Valores aceptados: `true`, `1`, `"1"`, `"true"` (simula) y `false`, `0`, `"0"`, `"false"` (aplica). Cualquier otro,
  incluidos `"si"`, `"yes"`, un valor vacío o una lista, se rechaza con `invalid_value` en `dry_run` y **no se escribe
  nada**. Lo mismo si el cuerpo y la URL se contradicen, o si el nombre está escrito distinto (`dryRun`, `dry-run`).
- **Por defecto se aplica**, salvo en `BringForward` y `Escalate`, donde el valor por defecto es `true` (simulación): envíe
  `dry_run=false` para mover las fechas.
- Una simulación informa también los errores que informaría la escritura real.
- Lo que una simulación **no deshace**: las llamadas que otros plugins hagan desde sus ganchos hacia afuera (mensajes,
  llamadas a otros sistemas), porque salen de la base de datos; y los **identificadores consumidos** (una creación
  simulada gasta un id autoincremental, de modo que el próximo id real puede saltear números).

## 8. Códigos de error

`field` es el nombre usado en el cuerpo (`entity`, `category`, `owner`, `group` y el resto) o, en la política,
`cells.<categoría>.<nivel>` / `event_review_days`; es `null` cuando el error es de todo el pedido.

| Código | Estado | Significado |
|---|---|---|
| `not_found` | 404 | El elemento no existe o el usuario no lo ve (también el riesgo o KRI padre) |
| `not_allowed` | 403 | Falta un derecho, una `entity` fuera de alcance o inexistente (la misma respuesta para ambas), o un campo que el usuario no puede cambiar (por ejemplo, quien solo tiene el derecho de aceptar cambiando la evaluación, o cambiando `is_recursive` sin derecho a compartir). También la revisión de un riesgo que el usuario no puede actualizar |
| `invalid_value` | 422 | Valor fuera de la lista (estado, tratamiento, velocidad, tendencia, conclusión...), de tipo equivocado, fuera de rango (calificaciones de 0 a 5), demasiado largo, una `category`, `owner` o `group` que no existe o no es válida para la entidad, un cuerpo que no es JSON, un `dry_run` inválido o un `cells` mal formado |
| `unknown_field` | 422 | El cuerpo o la URL trae un campo o parámetro que la ruta no conoce (también `entity` en un `PATCH`, o `risk` en el `PATCH` de una acción) |
| `read_only_field` | 422 | El campo es calculado o interno (`id`, puntajes, niveles, `users_id_acceptance`, fechas de creación...) y no se puede escribir |
| `name_required` | 422 | Un texto obligatorio está vacío (`name` del riesgo o de la acción) |
| `invalid_date` | 422 | Una fecha que no es `AAAA-MM-DD` o que no existe (por ejemplo `2027-02-30`) |
| `invalid_amount` | 422 | Un importe que no es un número (regla del modelo; en las rutas `/ERM` suele salir antes `invalid_value`) |
| `code_taken` | 422 | El `code` del riesgo ya se usa en la entidad |
| `entity_not_allowed` | 422 | Regla del modelo para mover un elemento a una entidad a la que el usuario no accede (en `/ERM` la entidad se rechaza antes, con `not_allowed`) |
| `invalid_risk` | 422 | El riesgo de la acción o de la revisión no es válido o no se puede ver |
| `comment_required` | 422 | Una revisión sin comentario |
| `treatment_plan_required` | 422 | Un riesgo con tratamiento "Mitigar" o "Transferir" no se puede cerrar sin plan de tratamiento |
| `acceptance_not_allowed` | 422 | La opción "Permitir aceptar riesgos por API" está desactivada (sección 4) |
| `acceptance_right_missing` | 422 | Aceptar o revocar sin el derecho "Aceptar riesgos", o poner `acceptance_valid_until` sin él |
| `acceptance_treatment_required` | 422 | Para aceptar, la decisión de tratamiento debe ser "Aceptar" |
| `acceptance_date_invalid` | 422 | `acceptance_valid_until` debe ser una fecha futura, y solo existe en un riesgo aceptado |
| `segregation_of_duties` | 422 | El usuario está vinculado al riesgo (responsable, grupo responsable, responsable de una acción o KRI) y no puede aceptarlo |
| `invalid_days` | 422 | `event_review_days` fuera de 1 a 365 (también al guardar desde la pantalla o desde la API vieja), o una cantidad de días de la matriz de riesgos desatendidos que no es un entero de 1 a 365 |
| `invalid_months` | 422 | Una celda de la política no es un entero de 1 a 36 (el texto vacío no es `null`) |
| `unknown_level` | 422 | El nivel de una celda (política de revisión o plazos de riesgos desatendidos) no es `low`, `medium`, `high` ni `critical` |
| `unknown_category` | 422 | La categoría de una celda no existe, o la entidad no puede usarla (en los plazos de riesgos desatendidos es la clave de la categoría, o `*`) |
| `unknown_preset` | 404 | El punto de partida no es `standard`, `demanding` ni `annual` (solo en `GET /ReviewPolicy/Preset/{name}`) |
| `invalid_itemtype` | 422 | `itemtype` no es `Ticket` ni `ProjectTask` (solo en `POST /Action/{id}/Item`) |
| `invalid_target` | 422 | El ticket o la tarea no existe, el usuario no lo ve, es una plantilla o el id no es un entero: la misma respuesta en todos los casos |
| `already_linked` | 422 | Ese trabajo ya está vinculado a la acción |
| `unknown_area` | 422 | El área no existe en el catálogo de la entidad del riesgo (`PUT /Risk/{id}/StandardAreas`) |
| `standard_inactive` | 422 | La norma de un par nuevo no está activa para la entidad del riesgo |
| `invalid_pair` | 422 | Un vínculo sin norma o sin área |
| `unknown_key` | 422 | La clave de la norma no existe para la entidad (`PUT /Entity/{id}/Standards`) |
| `rule_rejected` | 422 | Una regla rechazó el cambio sin indicar el motivo |

El código `ticket_rejected` existe solo para la pantalla (crear un ticket desde la acción); ninguna ruta de la API crea tickets, así que no se devuelve por la API. Para un `linkId` que no pertenece a la acción se devuelve `not_found`.

Advertencia:

| Código | Significado |
|---|---|
| `acceptance_revoked` | El riesgo cambió después de su aceptación (evaluación, impacto económico, decisión de tratamiento, responsable o grupo), así que la aceptación se revocó y el riesgo volvió a "Evaluado". El Comité debe aceptarlo de nuevo. El cambio se guardó |

Notas: `acceptance_*` y `segregation_of_duties` son las reglas de la pantalla. Las reglas incluyen además
`review_immutable` (una revisión registrada no se puede modificar), que ninguna ruta `/ERM` puede provocar porque
ninguna modifica una revisión. Un rechazo previo a la operación (sin derecho, sin `id`, cuerpo inválido) trae el mismo
JSON. Las rutas de **lectura** responden con el error estándar de GLPI (`{"status":..,"title":..,"detail":..}`, por
ejemplo 404 para un riesgo que no se ve), y las lecturas de la política y del punto de partida responden
`{"errors":[{"code","field","message"}]}` con 403 o 404.

## 9. Campos

### Riesgo (`/Risk`)

La lectura devuelve todos estos. La escritura acepta los que no son de solo lectura.

| Campo | Tipo | Escritura | Notas |
|---|---|---|---|
| `id` | entero | no | |
| `code` | texto, hasta 32 | sí | Vacío al crear: se asigna solo |
| `name` | texto, hasta 255 | sí | Obligatorio |
| `description`, `causes`, `consequences`, `existing_controls`, `justification` | texto | sí | |
| `entity` | `{id,name}` / entero | solo al crear | Por defecto, la entidad activa. No se cambia después |
| `is_recursive` | booleano | sí | Compartido con las entidades hijas. **Por defecto `false` al crear** |
| `is_deleted` | booleano | no | |
| `category`, `owner`, `group` | `{id,name}` / entero | sí | |
| `inherent_probability`, `inherent_impact`, `residual_probability`, `residual_impact`, `target_probability`, `target_impact` | entero de 0 a 5 | sí | 0 = sin evaluar |
| `inherent_score`, `inherent_level`, `residual_score`, `residual_level`, `target_score`, `target_level` | | no | Calculados |
| `control_effectiveness` | texto | sí | `""`, `none`, `low`, `medium`, `high` |
| `velocity` | texto | sí | `""`, `immediate`, `short`, `medium`, `long` |
| `trend` | texto | sí | `""`, `up`, `stable`, `down` |
| `treatment` | texto | sí | `""` (sin decisión), `mitigate`, `transfer`, `avoid`, `accept` |
| `status` | texto | sí | `identified`, `assessed`, `in_treatment`, `accepted`, `closed` (`accepted` está sujeto a la sección 4) |
| `economic_impact_min`, `economic_impact_max` | número | sí | |
| `target_date`, `review_date`, `last_review_date` | fecha | sí | `review_date` es la próxima revisión; la política la asigna si no se envía |
| `acceptance_valid_until` | fecha | sí | Sujeta a la sección 4 |
| `users_id_acceptance`, `date_acceptance` | | no | Quién aceptó y cuándo |
| `date_creation`, `date_mod` | marca de tiempo | no | |

### Acción (`/Action`)

`id`, `plugin_erm_risks_id` (lectura; al crear se envía como `risk`), `entity` (lectura; la acción toma la entidad de su
riesgo), `name` (obligatorio), `owner`, `due_date`, `status` (`planned`, `in_progress`, `done`, `cancelled`),
`completion_date`, `cost`, `comment`, `date_creation`, `date_mod`. Una acción creada ya en `done` no recibe sola la
fecha de realización (igual que en pantalla); una que pasa a `done` sí la recibe, si no la tenía.

### Trabajo asociado y ejecución (`/Action/{id}/Item`, `execution`)

**`execution`** viene en `GET /Action` y `GET /Action/{id}` (solo lectura). Es el estado calculado de la acción a partir
del trabajo vinculado, calculado con todos los datos reales:

```json
{"status":"delayed","declared":"in_progress","flags":["declared_done_work_pending"],
 "counts":{"total":3,"closed":1,"started":1,"notStarted":1,"removed":0,"overdue":1,"unassigned":0},
 "workClosedOn":null,"onTime":null,"nextDue":"2027-01-15"}
```

`status` es `no_work`, `done`, `delayed`, `in_progress` o `planned`; `flags`, de `declared_done_work_pending`,
`work_done_not_declared`, `overdue_without_work`, `work_removed` y `close_date_unknown` (los tres primeros son
discrepancias); `workClosedOn` y `nextDue` son fechas `AAAA-MM-DD` o `null`; `onTime` es `true`, `false` o `null`. Las
reglas son las del manual de usuario (5.1). **No es buscable ni filtrable y GraphQL no lo devuelve.** Es informativo:
no cambia `status`. Sin ids ni títulos del trabajo.

**`GET /Action/{id}/Item`** devuelve `{"items":[{"id","itemtype","items_id","state","dueDate","closedOn","comment"}],"hiddenCount":n}`.
`id` es el del vínculo, `state` es `missing`, `removed`, `closed`, `started` o `not_started` y las fechas son
`AAAA-MM-DD`. El trabajo que el usuario no ve no se lista (ni `itemtype`, ni `items_id`, ni título): solo se cuenta en
`hiddenCount`. Hace falta el derecho de ver acciones (si no, 403 `not_allowed`); una acción o un riesgo que el usuario no ve da 404
`not_found`. El trabajo eliminado de GLPI (`state` `missing`) sí se lista.

**`POST /Action/{id}/Item`** responde `201` con el id del vínculo. Hace falta poder actualizar la acción y ver el
trabajo. Un `itemtype` fuera de la lista da `invalid_itemtype`; un `items_id` que no existe, que el usuario no ve, de una
plantilla o que no es un entero da `invalid_target` (la misma respuesta en todos los casos, para no revelar si existe);
vincular dos veces lo mismo da `already_linked`. **`DELETE`** responde `200`; un `linkId` que no es de esa acción da
`not_found`, y quitar un vínculo de trabajo que el usuario no ve da `not_allowed` (salvo que el trabajo ya no exista o
esté en la papelera). Las dos escrituras aceptan `dry_run`.

**No hay ruta para crear tickets.** Cree el ticket con la API de GLPI y vincúlelo después con `POST /ERM/Action/{id}/Item`
(crearlo desde la acción en pantalla tiene sus propias comprobaciones). Los vínculos de la API vieja de GLPI siguen
la misma regla: la lista de la API vieja solo devuelve los vínculos con trabajo que el usuario puede leer (los demás no se listan ni se cuentan), y un vínculo leído directamente omite `itemtype`, `items_id` y el comentario del trabajo que no es legible.

### KRI (`/Indicator`, solo lectura)

`id`, `plugin_erm_risks_id`, `name`, `unit`, `direction`, `threshold_warning`, `threshold_critical`, `frequency`,
`source`, `savedsearches_id`, `owner`, `comment`, `date_creation`, `date_mod`.

### Medición (`/Indicator/{id}/Value`)

`id`, `plugin_erm_indicators_id`, `value_date` (por defecto, hoy), `value` (obligatorio, un número), `comment`,
`date_creation`.

### Revisión (`/Risk/{id}/Review`)

Lectura: `id`, `plugin_erm_risks_id`, `review_date`, `owner` (quien la registró), `participants`, `conclusion`,
`comment`, la foto de la evaluación en ese momento (`inherent_*`, `residual_*`, `target_score`, `target_level`,
`status`, `treatment`), `next_review_date`, `due_date` (la fecha vigente cuando se registró), `date_creation`.
Escritura: `review_date` (por defecto, hoy), `next_review_date` (por defecto, la que da la política), `conclusion`
(`unchanged`, `updated`, `escalated`, `close`), `participants`, `comment` (obligatorio).

### Evento (`/Event`, solo lectura)

`id`, `name`, `description`, `root_cause`, `entity`, `is_recursive`, `is_deleted`, `event_type`, `status`,
`occurrence_date`, `detection_date`, `category`, `owner`, `gross_loss`, `recoveries`, `net_loss`, `date_creation`,
`date_mod`.

### Categoría (`/Category`, `/Category/{id}`, solo lectura)

`id`, `name`, `completename` (ruta completa), `plugin_erm_categories_id` (padre, 0 para una raíz), `level`, `entity`,
`is_recursive`, `comment`, `appetite_level`, `tolerance_level`, `appetite_statement`, `date_creation`, `date_mod`.

### Riesgo desatendido (`/Risk/Neglected`, solo lectura)

| Campo | Significado |
|---|---|
| `id`, `name`, `entities_id` | Id, nombre y entidad del riesgo |
| `level` | `low`, `medium`, `high` o `critical`: nivel residual, si no el inherente, si no medio |
| `owner_id` | Dueño del riesgo (0 si no tiene) |
| `deadline_days` | Días que puede durar un motivo antes del primer aviso, según la matriz de plazos |
| `escalation_level` | 1 (dueño), 2 (grupo o supervisor) o 3 (Comité): el más alto que alcanzó algún motivo |
| `urgency` | Número para ordenar, de mayor a menor (crece con el nivel y con las veces que se superó el plazo) |
| `reasons` | Lista de `{reason, since, days}`: el motivo (`stalled_state`, `overdue_review`, `overdue_action`, `no_treatment`), la fecha en que empezó (`AAAA-MM-DD`) y los días desde entonces; sólo los motivos que alcanzaron el plazo |

## 10. Límites

- **Los parámetros repetidos en la URL no se detectan**: con `?dry_run=true&dry_run=false` el servidor recibe un solo
  valor. Envíe cada parámetro una vez, y de preferencia `dry_run` en el cuerpo.
- **Un usuario con "Ver propios" que crea un riesgo recibe su `id`** aunque después no lo vea (por ejemplo, si no se puso
  como responsable). La pantalla le permite lo mismo.
- `is_recursive` es `false` por defecto al crear.
- Filtrar por una propiedad no expuesta se ignora; las listas de revisiones y mediciones no tienen un `limit` máximo.
- Un `PATCH` o `PUT` vacío es `ok` y no guarda ni registra nada.
- Una **simulación** no deshace lo que sale de la base de datos (ganchos de otros plugins) y consume ids (sección 7).
- La validación descrita aquí (campos desconocidos o de solo lectura, valores fuera de lista) solo vale en las rutas
  `/ERM`. La pantalla y la API vieja mantienen su comportamiento, salvo la opción de aceptación y el rango de
  `event_review_days`.

## 11. Ejemplos

Los ejemplos usan `https://glpi.example.com`, un token en `$TOKEN` y, cuando hacen falta, los encabezados
`GLPI-Profile` y `GLPI-Entity`. Reemplace los ids por los de su instalación.

```bash
API=https://glpi.example.com/api.php/v2
AUTH="Authorization: Bearer $TOKEN"
JSON="Content-Type: application/json"
```

**Listar riesgos (los primeros 20 en tratamiento)**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk?filter=status==in_treatment&limit=20"
```

**Un riesgo, trabajando con otro perfil y otra entidad**

```bash
curl -s -H "$AUTH" -H "GLPI-Profile: 12" -H "GLPI-Entity: 0" -H "GLPI-Entity-Recursive: true" "$API/ERM/Risk/42"
```

**Crear un riesgo** (`201`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk" \
  -d '{"name":"Caída de un proveedor","category":3,"owner":7,"inherent_probability":3,"inherent_impact":4,"treatment":"mitigate"}'
# {"ok":true,"dryRun":false,"id":42,"errors":[],"warnings":[]}
```

**Modificar un riesgo, simulando antes** (`200`, no se guarda nada)

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42" -d '{"status":"in_treatment","dry_run":true}'
# {"ok":true,"dryRun":true,"id":null,"errors":[],"warnings":[]}
```

**Una aceptación rechazada** (`422`, opción desactivada)

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42" -d '{"status":"accepted"}'
# {"ok":false,"dryRun":false,"id":null,"errors":[{"code":"acceptance_not_allowed","field":"status","message":"..."}],"warnings":[]}
```

**Vincular un ticket a una acción, simulando antes** (`200` y luego `201`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action/17/Item" -d '{"itemtype":"Ticket","items_id":1234,"dry_run":true}'
# {"ok":true,"dryRun":true,"id":null,"errors":[],"warnings":[]}
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action/17/Item" -d '{"itemtype":"Ticket","items_id":1234}'
# {"ok":true,"dryRun":false,"id":9,"errors":[],"warnings":[]}
curl -s -H "$AUTH" "$API/ERM/Action/17/Item"
# {"items":[{"id":9,"itemtype":"Ticket","items_id":1234,"state":"started","dueDate":"2027-01-15","closedOn":null,"comment":""}],"hiddenCount":0}
```

**Registrar una revisión**

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42/Review" \
  -d '{"comment":"Controles probados, sin cambios.","conclusion":"unchanged","participants":"Responsable del riesgo"}'
```

**Listar las revisiones de un riesgo**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk/42/Review?limit=10"
```

**Crear una acción** (el riesgo va en `risk`, como número entero: `42.0` se rechaza con `invalid_value`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action" \
  -d '{"risk":42,"name":"Firmar un segundo proveedor","owner":7,"due_date":"2027-06-30"}'
```

**Modificar una acción**

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Action/17" -d '{"status":"done"}'
```

**Listar acciones, KRI, eventos y categorías**

```bash
curl -s -H "$AUTH" "$API/ERM/Action?filter=status==planned"
curl -s -H "$AUTH" "$API/ERM/Indicator"
curl -s -H "$AUTH" "$API/ERM/Event"
curl -s -H "$AUTH" "$API/ERM/Category/3"
```

**Medir un KRI**

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Indicator/5/Value" -d '{"value":3.5,"value_date":"2026-12-01"}'
curl -s -H "$AUTH" "$API/ERM/Indicator/5/Value"
```

**Cumplimiento de revisiones**

```bash
curl -s -H "$AUTH" "$API/ERM/ReviewCompliance?entity=0"
# {"active":24,"current":20,"reviewed":31,"onTime":27,"lateReviewIds":[3,9],"notCurrentIds":[5,11,12,30]}
```

**Leer la política de revisión y un punto de partida**

```bash
curl -s -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy"
curl -s -H "$AUTH" "$API/ERM/ReviewPolicy/Preset/standard?entity=0"
```

**Guardar parte de la política, simulando** (las celdas que no se envían no se tocan)

```bash
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/ReviewPolicy?dry_run=true" \
  -d '{"cells":{"0":{"low":12,"high":6},"4":{"high":3,"critical":null}},"event_review_days":30}'
```

**Adelantar revisiones: primero la simulación (la opción por defecto), después la real**

```bash
curl -s -X POST -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy/BringForward"
# {"ok":true,"dryRun":true,"moved":3,"skipped":1,"ids":[4,8,15],"skippedIds":[16],"errors":[]}
curl -s -X POST -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy/BringForward?dry_run=false"
```

**Riesgos desatendidos: lista, simulación y ejecución real**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk/Neglected?level=critical&reason=overdue_review"
# [{"id":12,"name":"...","entities_id":0,"level":"critical","owner_id":7,"deadline_days":7,"escalation_level":2,
#   "urgency":8.0,"reasons":[{"reason":"overdue_review","since":"2026-12-01","days":14}]}]
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/Neglected/Escalate" -d '{"entities_id":0}'
# {"ok":true,"dryRun":true,"sent":0,"plan":[{"risk_id":12,"level":2,"reason":"overdue_review","days":14,"recipients":[7,3]}]}
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/Neglected/Escalate?dry_run=false" -d '{"entities_id":0}'
```

**Leer y guardar los plazos** (`*` es la fila general; las celdas que no se envían no se tocan)

```bash
curl -s -H "$AUTH" "$API/ERM/Entity/0/NeglectPolicy"
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/NeglectPolicy?dry_run=true" \
  -d '{"cells":{"*":{"critical":5,"low":null}}}'
```

**Normas: lista, cobertura, áreas de un riesgo y activación**

```bash
curl -s -H "$AUTH" "$API/ERM/Standards"
# [{"key":"iso9001","number":"ISO 9001","title":"Sistemas de gestión de la calidad","managed_in_grc":false,"custom":false,"active":true,"area_count":11}]
curl -s -H "$AUTH" "$API/ERM/Standards/iso9001/Coverage"
# {"standard":{...},"summary":{"uncovered":10,"at_risk":1,"covered":0},"areas":[{"key":"supplier_reliability","name":"...",
#   "state":"at_risk","counts":{"treated":0,"untreated":1,"pending":0},"risks":[{"id":12,"name":"...","state":"untreated"}]}]}
curl -s -H "$AUTH" "$API/ERM/Risk/12/StandardAreas"
# {"risk_id":12,"links":[],"suggestions":[{"standard":"iso9001","area":"supplier_reliability","area_name":"...",...}]}

# Simulación (por defecto): qué se vincularía y qué se quitaría
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Risk/12/StandardAreas" \
  -d '{"links":[{"standard":"iso9001","area":"supplier_reliability"}]}'
# {"ok":true,"dryRun":true,"saved":1,"removed":0,"removedLinks":[],"errors":[]}
# Real: dry_run=false
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Risk/12/StandardAreas" \
  -d '{"links":[{"standard":"iso9001","area":"supplier_reliability"}],"dry_run":false}'
# Un par de una norma inactiva
# {"ok":false,"dryRun":false,"saved":0,"removed":0,"removedLinks":[],"errors":[{"code":"standard_inactive","standard":"iso37001","area":"tone_from_top",...}]}

# Activación: leer, activar (se aplica) y dejar que una subentidad herede
curl -s -H "$AUTH" "$API/ERM/Entity/0/Standards"
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/Standards" -d '{"standards":{"iso9001":true}}'
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/2/Standards?dry_run=true" -d '{"standards":{"iso9001":null}}'
```
