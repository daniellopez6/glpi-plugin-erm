# ERM sobre la superficie de integración de GRC Manager — plan

> Para agentes: ejecutar tarea por tarea (subagente por tarea + revisión independiente).

**Meta:** ERM deja de leer tablas de GRC Manager y lee solo por la superficie documentada
(`docs/INTEGRATION.md` de GRC, desde 2.113.0), con su test de contrato. Versión objetivo ERM **2.8.0**.

**Contexto:** el autor de GRC publicó la superficie (issue #1634, GRC 2.113.0; 2.114.0 trae `BusinessProcessCategory`).
Regla 1 de su página: "por las clases y sus derechos, nunca por las tablas". Reglas 2–3: solo lectura, siempre dentro
de una sesión de GLPI. Hoy ERM lee tablas en `src/Consolidated.php` (`glpi_plugin_grcmanager_risks`, `_supplierrisks`)
y `src/ControlFeed.php` (`_controls`, `_controls_risks`, `_controltests`). `GrcContractTest` verifica tablas y columnas.

## Restricciones globales
- Solo lectura sobre GRC: nada de `add()/update()/delete()`, nada de SQL contra tablas `glpi_plugin_grcmanager_*`.
- Derechos: `Clase::canView()` (vía `GrcAccess::canRead`) para la rubrica y `$obj->can($id, READ)` por objeto
  (`canViewItem()` solo mira entidades). Nunca nombres de derechos de GRC en el código.
- Campos estables que se pueden usar (solo estos): `Risk`: `id, entities_id, title, users_id, risk_level,
  residual_level`; `SupplierRisk`: `id, entities_id, title, suppliers_id, risk_level` (**sin `users_id`**: el titular de
  un riesgo de proveedor ya no se muestra); `Control`: `id, code`; `ControlTest`: `id, plugin_grcmanager_controls_id,
  test_date, result`; `BusinessProcess`: `id, entities_id, name, users_id, groups_id, businesscriticities_id,
  plugin_grcmanager_businessprocesscategories_id, mtpd_hours, rto_hours, rpo_hours` (horas, `0` = sin definir);
  `BusinessProcessCategory`: `id, name, comment`. Valores: niveles `low/medium/high/critical`; resultados
  `effective/partial/ineffective`.
- Métodos de lectura: `Control::getLinkedRisks(int $controlId)` → `[riskId => title]` (requiere
  `(new Control)->can($id, READ)` y `Risk::canView()`, limitado a las entidades de la sesión);
  `ControlTest::getForControl(int $controlId)` → filas, la más reciente primero (requiere `can($controlId, READ)` sobre
  el control).
- Si falta una clase, un método o un derecho: la sección se oculta (falla cerrado). Sin GRC, ERM funciona igual.
- Cron sin usuario (`Notifier`, `control_failed`): correr con la sesión del dueño del riesgo, igual que `cronErmkri`
  (`src/Indicator.php`: `Auth` + `Session::init`, restaurar `$_SESSION`, saltear dueños inactivos o borrados). Si el
  dueño no ve los controles, no hay aviso. El correo sigue llevando solo la cuenta.
- Documentación es/en/pt_BR; herramientas de locales (`tools/extract_locales.py`, `build_po.py`, `check_mo.py`,
  `check_docs.py`) tras cualquier cambio de texto; sin `__()` sueltos en tests.
- Laboratorio de pruebas: GRC **2.114.0** en la copia descartable. Tests por rsync + `erm-it-run.sh` (ver método).

## Revisión (modos de falla que el contrato debe cubrir)
- Usuario con derecho a Control pero no a Risk: `getLinkedRisks` no se llama (falla cerrado, sin controles).
- Control visible pero de otra entidad: no aparece.
- Dueño inactivo/borrado en el cron: se saltea sin error.
- GRC viejo (sin `getLinkedRisks`/`getForControl`): `ControlFeed::available()` es falso, nada se rompe.
- Riesgo ERM vinculado a un riesgo GRC que el lector no ve: no se lista ni se cuenta.

### Tarea 1: capa de lectura y migración
**Archivos:** crear `src/GrcReader.php`; modificar `src/Consolidated.php`, `src/ControlFeed.php`, `src/Notifier.php`,
`src/GrcAccess.php` (solo si hace falta); tests `tests/Unit/ControlFeedTest.php`, `tests/Integration/GrcSplitRightsTest.php`.
**Interfaces (producir):**
- `GrcReader::visibleRows(string $class, array $fields): list<array<string,mixed>>` — `find()` de la clase (no la
  tabla), filtra con `can($id, READ)`, devuelve solo `$fields` (todos de la lista estable).
- `GrcReader::controlRisks(): array<int, array<int,string>>` — control visible → `getLinkedRisks`.
- `GrcReader::lastTests(list<int> $controlIds): array<int, array{result:string,test_date:string}>` por
  `ControlTest::getForControl`.
- `ControlFeed::available(): bool` pasa a: plugin activo y `method_exists(Control::class,'getLinkedRisks')` y
  `method_exists(ControlTest::class,'getForControl')`.
- `Consolidated::grcSourceReadable` deja de mirar tablas y columnas (solo clase + `canView()`); `grcRisks()` usa
  `GrcReader::visibleRows`; las filas de proveedor llevan `owner = ''`.
- `ControlFeed::controlsByRisk(array $riskIds, bool $asViewer = true)`: mantiene la forma de salida. Con `$asViewer =
  false` ya no existe: `Notifier` itera por dueño con sesión de dueño (nueva función estática
  `Notifier::asOwner(int $userId, callable $fn)`, mismo patrón que `cronErmkri`).
**Pasos:**
- [ ] Tests primero (unitarios de la parte pura que quede + integración): control visible con derecho y sin derecho de
  Risk; controles de otra entidad; `Consolidated::grcRisks()` sin SQL de tablas (assert sobre que no se use `$DB`
  contra `glpi_plugin_grcmanager_*` mediante un grep de `src/` en un test: `testNoGrcTableIsReadBySource`).
- [ ] Implementar `GrcReader` y migrar `Consolidated`, `ControlFeed`; `Notifier` con sesión de dueño.
- [ ] Correr unit + integration + qa en el laboratorio; ajustar `GrcSplitRightsTest` a los nuevos nombres.
- [ ] Commit.

### Tarea 2: test de contrato sobre la superficie documentada
**Archivos:** reescribir `tests/Integration/GrcContractTest.php`.
- Verifica, por clase: existe, `canView()` estático público, campos estables presentes en `$obj->fields` de un objeto
  sembrado, valores `RiskScale::LEVELS` y `ControlTestRules::RESULTS`, firmas de `Control::getLinkedRisks`,
  `ControlTest::getForControl`, y que `BusinessProcess` tiene `mtpd_hours/rto_hours/rpo_hours` y la categoría.
- Ya no verifica tablas ni columnas. Mensajes de fallo: dicen qué cambió y qué archivo de ERM lo usa.
- Mantener el sembrado existente (sin `__()` sueltos).
- [ ] Correr en el laboratorio contra GRC 2.114.0. [ ] Commit.

### Tarea 3: categoría y objetivos de continuidad en los vínculos
**Archivos:** `src/Risk_Item.php` (pestaña de ítems vinculados), plantilla `templates/items_tab.html.twig`, tests.
- Para un vínculo a `GlpiPlugin\Grcmanager\BusinessProcess` que el lector puede ver, mostrar bajo el nombre:
  categoría (si `BusinessProcessCategory::canView()` y existe), y RTO/RPO/MTPD en horas (omitir los que valen `0`,
  etiqueta "sin definir" si los tres son `0`). Si falta la clase de categoría, se omite solo la categoría.
- Nada nuevo se guarda en ERM. Texto nuevo con `__()` y traducciones es/pt.
- [ ] Test de integración: proceso con categoría y objetivos se muestra; sin derecho de continuidad no se muestra el
  vínculo (como hoy); proceso con `0` muestra "sin definir". [ ] Commit.

### Tarea 4: documentación, versión y cierre
- Docs es/en/pt_BR (guía de administración sección 7): ERM lee GRC solo por la superficie documentada, requiere GRC
  **2.113.0** o superior para controles y riesgos, el titular de los riesgos de proveedor ya no se muestra, el aviso
  de controles fallidos usa la sesión del dueño. Mencionar RTO/RPO/MTPD y categoría en el manual.
- `CHANGELOG.md` `[2.8.0]` (Changed/Added), `PLUGIN_ERM_VERSION` y `plugin.xml` a 2.8.0, locales, `check_*`.
- Suite completa en el laboratorio: unit, integration, qa.
