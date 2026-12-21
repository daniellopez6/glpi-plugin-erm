# Catálogo de normas: cobertura de riesgos por norma (ERM 2.10.0) — diseño

Hoja de ruta, pieza 4. Estado: borrador para aprobación (2026-12-21).

## Intención y por qué

Una empresa puede aplicar varias normas a la vez: ISO 27001 (que ya gestiona en GRC Manager), ISO 9001, ISO 37001, ISO 37301,
ISO 26000, una de riesgos laborales y otras propias. Hoy ERM no sabe de qué norma habla cada riesgo. Se quiere responder, para cada norma
que aplica: **¿qué áreas están cubiertas por riesgos tratados y cuáles están al descubierto?**, para preparar auditorías sin armar nada a mano.

## Objetivos

- Catálogo de normas con **áreas temáticas** (unas 8 a 12 por norma), cada una con un resumen propio.
- Normas activas por entidad (con herencia); el catálogo se puede ampliar con normas propias de la empresa.
- Vincular cada riesgo a una o varias áreas, con sugerencia según la categoría del riesgo que la persona confirma.
- Pantalla de cobertura por norma, vista por riesgo y API con el mismo resultado estructurado.

## No objetivos / antiobjetivos

- **Nunca texto de ISO**: ni cláusulas, ni su numeración, ni frases copiadas o parafraseadas de cerca. Las áreas se nombran por tema
  y los resúmenes son propios. De cada norma solo se cita su número y título. La pantalla avisa que es una guía y no reemplaza la norma.
- No es un sistema de controles ni de evidencias (eso es GRC). La 27001 aparece como "gestionada en GRC Manager": informativa, sin áreas
  propias ni duplicar controles.
- No certifica ni puntúa cumplimiento: muestra cobertura de riesgos, no conformidad.

## Restricciones

- GLPI 12, es/en/pt_BR (el CI lo exige), derechos y entidades de ERM, lógica de decisión pura y testeable, pruebas en el laboratorio.
- Contenido enviado en `data/standards/{en,es,pt}.json` (patrón de `data/risk-library`), cargado como `RiskLibrary::load`.
- Lectura de GRC solo por su superficie documentada (nada de tablas).

## Enfoques considerados

1. Solo etiquetas de normas por riesgo: rápido, pero no puede mostrar áreas al descubierto.
2. **Catálogo por áreas (elegido por el usuario).**
3. Cláusula por cláusula con evidencias: demasiado contenido, duplica a GRC y roza el texto de ISO.

## Diseño

### Datos

- Normas y áreas enviadas: JSON por idioma, cada área con `key`, `name`, `summary` y `suggest_categories` (claves raíz de las categorías de
  ERM). Una norma tiene `key`, `number`, `title`, `managed_in_grc` (solo 27001).
- Normas propias: tabla `glpi_plugin_erm_standards` (entidad, claves con prefijo `custom:`, nombre, comentario) y
  `glpi_plugin_erm_standardareas`. Se administran en la pestaña de la entidad.
- Activación: `glpi_plugin_erm_standardsactive` (entities_id, standard_key, is_active), con herencia por entidad como la política de revisión.
- Vínculo: `glpi_plugin_erm_risks_standardareas` (risks_id, standard_key, area_key). Una sola tabla sirve para áreas enviadas y propias (claves de texto,
  sin polimorfismo).

### Cobertura (lógica pura)

Por norma activa y por área: riesgos visibles enlazados, cuántos están **sin tratar** (estado Identificado o Evaluado con nivel alto o crítico), cuántos
tratados (En tratamiento con acciones, Aceptado, Cerrado) y el estado del área: `uncovered` (sin riesgos), `at_risk` (hay sin tratar), `covered`.
Solo cuentan riesgos que el usuario puede leer.

### Sugerencias

Dada la categoría raíz de un riesgo, se proponen áreas de las normas activas cuyo `suggest_categories` la incluye. Nunca se enlaza solo:
la persona confirma. Puede descartar la sugerencia.

### Pantalla y API

- `front/standards.php`: tarjeta por norma activa con el conteo de áreas por estado y la tabla de áreas (resumen, riesgos, sin tratar); filtro por entidad.
- Pestaña "Normas" en el riesgo: áreas enlazadas, sugerencias para confirmar, quitar.
- API: `GET /ERM/Standards`, `GET /ERM/Standards/{key}/Coverage`, `GET`/`PUT /ERM/Risk/{id}/StandardAreas` (con `dry_run`), normas activas por entidad
  `GET`/`PUT /ERM/Entity/{id}/Standards`.
- Derechos: ver = leer riesgos; vincular = actualizar el riesgo; activar normas y administrar normas propias = derecho de configuración de ERM existente.
  No se crean derechos nuevos. Las cuentas de servicio o de IA nunca reciben el derecho de aceptar.

### Contenido enviado (lo más delicado)

ISO 9001, 37001, 37301 y 26000 (y 45001 como añadido propuesto por el constructor, a validar). Cada área se escribe por tema, con resumen propio.
Debe revisarlo una persona que conozca la norma antes de publicarse; el repositorio no incluye texto de las normas.

## A criterio del constructor

Nombres de tablas y campos internos, textos exactos de resúmenes (sujetos a revisión), diseño visual de las tarjetas, tests adicionales.

## Decisiones tomadas por el constructor (a validar)

- Tratado o no, con el nivel efectivo de `DrillFilter::level` (residual; si falta, inherente): Cerrado y Aceptado (con aceptación vigente según `AcceptanceState`) cuentan como tratados;
  En tratamiento con al menos una acción cuenta como tratado y sin acciones como sin tratar; Identificado o Evaluado es sin tratar si el nivel es alto o crítico y "pendiente" (ni una ni otra) si es bajo o medio.
  Una aceptación vencida cuenta como sin tratar. Estado del área: `uncovered` (sin riesgos), `at_risk` (algún sin tratar), `covered` (el resto).
- `suggest_categories` admite la clave raíz y claves hijas (por ejemplo `operational.technology`); una categoría sin clave (renombrada o propia) no genera sugerencia.
- Una entidad hija puede desactivar una norma que activó su padre (la fila explícita de la hija gana, como en la política de revisión). Las normas propias se heredan hacia abajo y su clave es única por entidad.
- La 27001 aparece como tarjeta "Gestionada en GRC Manager", con enlace a GRC si está instalado, sin áreas ni conteos.
- Se escribe una clase `StandardsLibrary` análoga a `RiskLibrary` (carga por idioma con la misma regla de idioma) para `data/standards/{en,es,pt}.json`.
- Una prueba automática falla si algún nombre o resumen del contenido enviado contiene patrones de numeración de cláusulas o de anexos ("4.1", "Anexo", "Annex", "Clause", "Cláusula", "Seção") o supera una longitud máxima por resumen.

## Resolución de los pendientes (2026-12-21, el usuario pegó la lista de normas)

- Normas enviadas: ISO 9001, ISO 37001, ISO 37301 e ISO 26000. No se incluye la 45001; la de riesgos laborales es una norma propia que cada empresa carga.
- Revisión del contenido: no hay revisor designado. La primera versión se marca en pantalla y en la documentación como "borrador a validar por quien conozca la norma".
