# ERM en la API de alto nivel de GLPI (pieza 2 de 5) — diseño

## Intención
Que integraciones y agentes de IA puedan consultar y operar ERM por la API de alto nivel de GLPI 12, con OpenAPI,
con las mismas reglas que la pantalla y respuestas que una máquina pueda interpretar. Versión objetivo: 2.6.0.

## Objetivos
- Consultar riesgos, acciones, KRI y sus mediciones, eventos de pérdida, revisiones, categorías y cumplimiento de revisiones.
- Operar: crear y actualizar riesgos, registrar revisiones, crear y actualizar acciones, cargar mediciones de KRI,
  ver y guardar la política de revisión, adelantar revisiones.
- Toda escritura admite simulación y devuelve errores con código.
- OpenAPI generado por GLPI a partir de los controladores.

## No objetivos
Borrar o purgar; escribir eventos; definir KRI; vínculos (Risk_Item, Event_Item) y documentos; IA (sistemas y
evaluaciones), reportes de empleados, fotos, PDF, biblioteca de riesgos; servidor MCP (componente aparte).

## Anti-objetivos
- Que alguien vea por la API algo que no ve en pantalla ("solo lo propio", entidades).
- Que un riesgo se acepte por API sin que alguien lo haya habilitado en pantalla.
- Que las reglas queden duplicadas entre pantalla y API.
- Que una simulación deje datos, historial o notificaciones.

## Restricciones
- GLPI 12.0.x, sin parches al núcleo; controladores registrados con el hook `api_controllers`.
- Sin reglas que dependan de la sesión del navegador (la API arma su propia sesión a partir del token OAuth;
  perfil y entidad llegan por los encabezados `GLPI-Profile` y `GLPI-Entity`).
- Documentación en es, en y pt_BR. Textos nuevos pasan por las herramientas de traducción.

## Enfoques
1. **Todo genérico** (esquemas + `ResourceAccessor`, rutas propias solo para operaciones). Menos código; errores en
   texto traducido, sin simulación en escrituras comunes.
2. **Todo propio.** Control total; hay que rehacer filtros y paginación y se aparta de GLPI.
3. **Mixto (elegido).** Lecturas con esquemas y búsqueda de GLPI; escrituras con rutas propias sobre una capa común
   con códigos y simulación. Más código que 1, y las reglas deben emitir códigos.

## Diseño

### Rutas (prefijo `/ERM`)
| Ruta | Qué hace |
|---|---|
| `GET /Risk`, `/Risk/{id}` | Riesgos (filtros RSQL, paginación) |
| `POST /Risk`, `PATCH /Risk/{id}` | Alta y cambio |
| `GET /Risk/{id}/Review`, `POST /Risk/{id}/Review` | Revisiones (inmutables) |
| `GET /Action`, `/Action/{id}`; `POST /Action`, `PATCH /Action/{id}` | Acciones |
| `GET /Indicator`, `/Indicator/{id}`; `GET`/`POST /Indicator/{id}/Value` | KRI y mediciones |
| `GET /Event`, `/Event/{id}`; `GET /Category` | Solo lectura |
| `GET /ReviewCompliance` | Revisiones hechas y a tiempo; `lateReviewIds` (alguna revisión hecha tarde en los últimos 12 meses) y `notCurrentIds` (fecha vencida o sin fecha). Entidades activas, o una con `entity` |
| `GET`/`PUT /Entity/{id}/ReviewPolicy` | Matriz (propia, efectiva y origen) y días por evento |
| `GET /ReviewPolicy/Preset/{name}` | Valores de un punto de partida (no guarda) |
| `POST /Entity/{id}/ReviewPolicy/BringForward` | Adelantar revisiones; simulación por defecto |

Cada entidad de lectura es un esquema con `x-itemtype`. Los campos calculados (puntajes, niveles, fechas y usuario de
aceptación) son de solo lectura.

### Permisos
- Mismos derechos que en pantalla (`plugin_erm`, `_treatment`, `_config`, `_event`) y mismas entidades. Alcance OAuth `api`.
- "Solo lo propio": filtro de filas `x-rights-conditions.read` en los esquemas de riesgo, acción, KRI, medición y
  revisión, basado en `Rights::visibleRisksSubQuery()`. Sin él, la búsqueda genérica mostraría todo (no aplica
  `addDefaultWhere`). Como GraphQL usa los mismos esquemas, se prueba que el filtro valga también ahí.
- Toda escritura sobre un hijo (acción, medición, revisión) exige además **ver el riesgo padre**, como en pantalla.
  La capa común llama a `can()` antes de `add()`/`update()`.
- La política exige `plugin_erm_config` y acceso a la entidad. Hoy esos controles están en `front/reviewpolicy.form.php`
  y `EntityConfig::saveFromForm`, no en `saveMatrix`/`applyBringForward`: pasan a la capa común.
- Ninguna respuesta incluye ids de riesgos que el usuario no ve (los `skippedIds` de adelantar revisiones se filtran;
  queda el total).

### Aceptación por API: configurable, desactivada por defecto
Opción global "Permitir aceptar riesgos por API". **Desactivada** al instalar y al actualizar.

- **Desactivada:** la regla vive en `Risk::applyAcceptance`: si la petición viene de una API (`isAPI()`: alto nivel,
  GraphQL o la API vieja `apirest.php`), se rechaza poner o sacar `status = accepted` y cambiar
  `acceptance_valid_until`, sin importar los derechos (`acceptance_not_allowed`). **Cambia el comportamiento actual de
  la API vieja** y va en el CHANGELOG.
- **Activada:** se puede aceptar, revocar y extender por API con las mismas reglas que en pantalla: derecho de aceptar,
  segregación de funciones y tratamiento "Aceptar". El historial del riesgo indica que se hizo por API.
- La revocación automática por cambios en lo aceptado vale en ambos casos (advertencia `acceptance_revoked`).
- La opción se cambia **solo en pantalla**, con `plugin_erm_config`, desde la pestaña ERM de la entidad raíz, y el
  cambio queda en el historial. Ninguna API puede modificarla, tampoco por la configuración general de GLPI.
- La pantalla advierte que, activada, cualquier programa o agente de IA que use un usuario con derecho de aceptar
  podrá aceptar riesgos. La guía recomienda no dar ese derecho a cuentas de servicio.

### Formato de respuesta de las escrituras
```
{"ok": false, "dryRun": true, "id": null,
 "errors":   [{"code": "acceptance_not_allowed", "field": "status", "message": "..."}],
 "warnings": []}
```
200/201 si se aplicó o la simulación pasa; 422 si una regla rechaza; 403 sin derecho; 404 si no existe o no es
visible. `code` es estable y está documentado; `message` sigue el idioma pedido.

### Capa común
- Las reglas de las entidades siguen en `prepareInputForAdd/Update`; las de política, en `ReviewPolicyConfig`. Cada
  rechazo o aviso pasa por un colector que guarda código y campo, además del mensaje de sesión que usa la pantalla.
  Los rechazos hoy silenciosos (por ejemplo en `Review`) reciben código. No se duplican reglas.
- Los controladores solo traducen petición ↔ servicio. Campos desconocidos o de solo lectura se rechazan
  (`unknown_field`, `read_only_field`) en lugar de ignorarse. Los valores fuera de lista (estado, tratamiento,
  velocidad, etc.) se rechazan (`invalid_value`). Estas validaciones estrictas valen **solo en las rutas `/ERM`**; la
  pantalla y la API vieja mantienen su comportamiento (criterio propio: no romper integraciones). En la API vieja el
  único cambio es el bloqueo de aceptación y la validación de `event_review_days`.
- **Simulación** (`dry_run=true`): se ejecuta la operación real dentro de una transacción y se deshace, así pasa
  por las mismas reglas. Hay que limpiar cachés estáticas y probar que no quedan datos, historial ni
  notificaciones en cola. Puede consumir identificadores autoincrementales (criterio propio).

### Pendientes de la pieza 1
- `saveMatrix`: `unknown_level` y `unknown_category` en lugar de descartar o aceptar; todo dentro de una transacción.
  `PUT` reemplaza las celdas enviadas; `null` = heredar; lo no enviado no cambia.
- `EntityConfig`: validar el rango de `event_review_days` en `prepareInput*`, para que valga también en la API vieja.

## Pruebas
Integración contra GLPI real, llamando al enrutador de la API: por cada ruta, permisos (sin derecho, solo lo propio,
otra entidad), regla rechazada con su código, simulación sin rastro; con la opción desactivada, aceptación bloqueada por las tres API y
permitida en pantalla; activada, aceptada por API con las mismas reglas; la opción no se cambia por API; OpenAPI incluye las rutas. `isAPI()` mira la ruta de la petición: las pruebas de aceptación
deben simularla (`REQUEST_URI`) o ir por HTTP real, o darían un falso verde. Unidad para el colector y la validación de entrada.

## Documentación
Guía de API (es, en, pt_BR): autenticación OAuth, cómo crear una cuenta de servicio sin derecho de aceptar, rutas,
tabla de códigos y ejemplos.

## Queda a cargo de quien implemente
Nombres de clases de la capa común, versión declarada en `RouteVersion`, forma exacta de los esquemas y reparto en
uno o varios controladores.
