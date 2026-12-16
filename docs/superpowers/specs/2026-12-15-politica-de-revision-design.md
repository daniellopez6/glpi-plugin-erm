# Política de revisión de riesgos: diseño

Estado: **borrador para aprobación** · Pieza 1 de 4 del plan acordado (política de revisión, vista de flujo con
antigüedad y escalamiento, catálogo de normas, delegación a terceros) · Versión objetivo: 2.5.0

## 1. Intención y por qué

Hoy cada riesgo tiene una "próxima revisión" que se carga a mano, y el plugin sugiere 12 meses para todos. No hay
ninguna regla que diga cada cuánto se debe revisar un riesgo, y un riesgo crítico financiero no es lo mismo que uno
bajo operativo. Las normas que la organización necesita cubrir (ISO 9001, 37001, 37301, y la guía 26000) piden revisión
periódica y revisión ante cambios, y un auditor va a pedir ver **la regla** y **la evidencia de que se cumple**.

Lo que se quiere: que la organización defina cada cuánto se revisa un riesgo según su **nivel** y su **tipo**, que el
plugin proponga esa fecha solo, que la adelante cuando ocurre algo relevante, que se pueda mostrar cuántas revisiones
se hicieron a tiempo, y que quien lo usa entienda por qué una fecha es la que es y pueda configurarlo con ayuda.

Esta pieza es también la base de las siguientes: la vista de flujo necesita saber qué está atrasado, y el catálogo de
normas va a fijar frecuencias mínimas.

## 1.1 Contexto: orden de las piezas y principio "API primero, IA primero"

Orden acordado: (1) política de revisión (este documento), (2) **API del ERM** (controladores y esquemas OpenAPI sobre
la API de alto nivel de GLPI 12, y más adelante un servidor MCP en un componente aparte), (3) vista de flujo con
antigüedad y escalamiento, (4) catálogo de normas, (5) delegación a terceros. Muchos riesgos se van a cargar por API y
otras IA y tableros de presentación van a consumir el plugin, así que todo lo que se construye sigue estos principios:

- La lógica vive en clases que devuelven **resultados estructurados** (código, datos, mensaje) y la pantalla solo los
  muestra. Los mensajes de pantalla (`addMessageAfterRedirect`) no son un contrato para una máquina.
- Claves estables y neutras al idioma (`low`, `financial`, `source: entity`) junto al texto traducido.
- Las operaciones en bloque tienen **modo prueba** (devuelven qué harían) y aplican solo cuando se pide.
- Las reglas se cumplen igual venga el cambio de la pantalla o de la API (los disparadores están en los ganchos del
  propio objeto). Un usuario de servicio o agente de IA **no recibe el derecho de aceptar riesgos**: la aceptación
  formal es una decisión humana del Comité (segregación de funciones).
- Primer consumidor previsto de la API: lectura para tableros y otras IA; después un agente que redacta riesgos y
  eventos como borrador para que una persona los evalúe; los importadores masivos al final.

## 2. Objetivos, no objetivos y antiobjetivos

**Objetivos**
- Matriz de frecuencia (meses entre revisiones) por tipo de riesgo × nivel, configurable por entidad, con valores
  iniciales que trae el plugin y herencia entre entidades.
- La próxima revisión se calcula sola al crear un riesgo y al registrar una revisión.
- La revisión se adelanta cuando: se vincula un evento de pérdida al riesgo, o el nivel del riesgo empeora.
- Indicador de revisiones al día y de revisiones hechas a tiempo, con detalle, como evidencia de cumplimiento.
- Explicar por qué una fecha es la que es, en pantalla y como **dato estructurado** (nivel, tipo, meses, origen) ("Alto + Financiero → cada 3 meses, política de la entidad X").
- Documentación clara para la comunidad, completa en **español, inglés y portugués de Brasil** (manual, guía de
  administración, guías rápidas, ayuda en pantalla), y una guía paso a paso para configurar la política, ofrecida
  también en la lista de arranque del tablero.

**No objetivos (esta pieza)**
- Los controladores y el esquema OpenAPI del ERM (pieza 2). Esta pieza deja la lógica lista para ser expuesta.
- Escalamiento cuando el dueño no revisa (pieza 2).
- Frecuencias mínimas por norma (pieza 3). El cálculo debe permitir sumar luego un mínimo por norma, sin rehacerlo.
- Vista de calendario o exportación a calendario. Las revisiones siguen apareciendo en "Mi espacio" y en los avisos.
- Cambiar los plazos de aviso (7 días para acciones, 14 días para revisiones).
- Adelantar revisiones por cambio de apetito, tolerancia o categoría del riesgo.
- Registrar excepciones formales a la política (campo de "excepción aceptada"). Un riesgo cuya fecha queda más lejos
  que la política sigue marcado como aviso de calidad; el motivo se documenta en el comentario de la revisión.

**Antiobjetivos (fallaría aunque funcione técnicamente)**
- Cambiar fechas existentes sin que nadie lo sepa. Al actualizar el plugin **no se toca ninguna fecha ya cargada**.
- Alargar una fecha automáticamente. Solo se adelanta; alargar ocurre al registrar una revisión.
- Pisar una fecha que una persona fijó a mano a una más cercana que la de la política.
- Una regla que el usuario no pueda explicar a un auditor.

## 3. Restricciones

- GLPI 12.0.x, PHP 8.2+, sin dependencias nuevas. Todo texto por `__('...', 'erm')` con traducciones ES (es_AR y es_ES),
  y PT_BR (tablas `tools/translations_es.py` y `tools/translations_pt.py`, luego `extract_locales.py` y `build_po.py`).
- El ERM sigue siendo independiente de GRC Manager.
- Las tablas del plugin se borran al desinstalar (`hook.php`); el job `integration` ya verifica que no quede ninguna
  tabla `glpi_plugin_erm_*`.
- Las tablas de configuración por entidad del plugin **no tienen `is_recursive`**: la herencia se resuelve recorriendo
  la cadena de entidades, igual que el apetito (`EntityConfig::entityChain()`, `AppetiteResolver`).
- Reglas de seguridad del repo: cambios por pull request, CI en verde (`checks` e `integration`), sin credenciales.
- Los derechos de acceso siguen el modelo existente (`Rights::CONFIG` para configurar, lectura general del ERM para ver).

## 4. Enfoques considerados

| Opción | Descripción | Resultado |
|---|---|---|
| A. Tabla fija en el código | Los plazos vienen cerrados en el plugin. | Descartada: no se adapta a cada organización. |
| **B. Matriz configurable por entidad** | Tipo × nivel en meses, valores iniciales editables, herencia entre entidades como el apetito. | **Elegida por el solicitante.** |
| C. Frecuencia libre en cada riesgo | Cada dueño elige su plazo. | Descartada: inconsistente y difícil de auditar. |

Para los disparadores por evento se evaluó recalcular todo con una tarea diaria. Se descartó: mueve fechas sin una
acción visible que lo explique. Se eligió calcular **en el momento del hecho** y dejar un registro en el historial.

## 5. Diseño

### 5.1 La matriz

- Filas: categorías raíz de la taxonomía (Estratégico, Financiero, Operacional, Cumplimiento, Fraude, Reputacional,
  ESG, IA y cualquier otra raíz que la organización haya creado). Columnas: los cuatro niveles (bajo, medio, alto,
  crítico). Cada celda son **meses entre revisiones**, entero de 1 a 36. Celda vacía = hereda.
- El nivel que manda es el actual del riesgo (`DrillFilter::level()`: residual, o inherente si no hay residual).
- El almacenamiento admite sobrescrituras en cualquier categoría (no solo raíz) y en cualquier entidad; la pantalla de
  la primera versión edita solo las raíces.
- Resolución de la frecuencia (clase pura, sin GLPI, con pruebas unitarias):
  1. Sobrescritura guardada: la categoría más cercana primero (cadena de categorías), y dentro de cada una la entidad
     más cercana (cadena de entidades). Es el mismo orden que usa `AppetiteResolver`.
  2. Valor inicial del plugin para la categoría raíz (por su `erm_key`) y el nivel.
  3. Valor general por nivel, para categorías sin clave estándar.
- Valores iniciales propuestos (meses; **llamada mía**, la organización los edita):

| | Crítico | Alto | Medio | Bajo |
|---|---|---|---|---|
| Financiero | 3 | 3 | 6 | 12 |
| Operacional | 3 | 6 | 12 | 12 |
| Cumplimiento y Fraude | 3 | 3 | 6 | 12 |
| Estratégico, Reputacional, ESG, IA y general | 6 | 6 | 12 | 12 |

### 5.2 Cuándo se calcula la fecha

1. **Riesgo nuevo sin fecha de revisión:** `fecha = hoy + meses(política)`, solo si el nivel es conocido. Si el riesgo
   todavía no está evaluado, queda vacía como hoy y el control de calidad sigue avisando.
2. **Al registrar una revisión:** la "próxima revisión" se propone con la política (reemplaza los 12 meses fijos de
   `Review::showForRisk`). La persona puede cambiarla. Si la deja vacía, se usa la de la política (hoy queda la fecha
   vieja, es decir, vencida).
3. **Nivel que empeora:** al actualizarse un riesgo, si su nivel sube respecto del anterior, la próxima revisión pasa a
   `min(fecha actual, hoy + meses(nuevo nivel))`. Si baja, no se cambia nada.
4. **Evento vinculado:** al vincular a un riesgo un evento de **pérdida o casi-incidente** (no una ganancia), la
   próxima revisión pasa a `min(fecha actual, hoy + N días)`, con N configurable por entidad (valor inicial 30,
   rango 1–365). Solo cuenta si el evento ocurrió **después de la última revisión del riesgo** (o si el riesgo nunca
   se revisó): un evento anterior ya pudo ser considerado y cargar historia antigua no mueve fechas. Se aplica en
   cada vínculo, también cuando el riesgo se vincula al crear el evento.
5. Los puntos 3 y 4 **solo adelantan**, escriben directamente en la tabla (no pasan por la validación del formulario)
   y dejan una línea en el historial del riesgo con el motivo ("Próxima revisión adelantada a 2027-03-01: nivel
   Alto, Financiero → cada 3 meses"). Si la fecha ya era anterior, no se hace nada ni se registra nada.

Un cambio de **categoría** del riesgo no dispara nada. La política que se aplica es la de la cadena de entidades del
propio riesgo, desde su entidad hacia arriba.

Un riesgo con aceptación vigente sigue las mismas reglas. La fecha de revisión no forma parte de lo que revoca la
aceptación, y un empeoramiento del nivel ya la revoca por su cuenta.

### 5.2.1 Riesgos que llegan por API

Los disparadores viven en los ganchos del riesgo, el evento y la revisión, así que se ejecutan igual con la pantalla,
la API clásica o la futura API del ERM, y no dependen de una sesión de navegador. Un riesgo creado **sin evaluar**
(sin nivel) queda sin fecha de revisión y el control de calidad lo marca; en cuanto se evalúa, el cambio de nivel
calcula la fecha. Las operaciones nuevas de esta pieza devuelven resultados estructurados:
`ReviewPolicyConfig::saveMatrix` (errores por celda con código), `explain` (datos más texto) y el adelanto en bloque
(`moved`, `skipped`, `ids`, con modo prueba por defecto).

### 5.3 Control de calidad y evidencia

- Nuevo aviso en `MethodChecks`: la próxima revisión está **más lejos de lo que permite la política** (para detectar
  fechas puestas a mano más allá del plazo). **Solo existe cuando la entidad del riesgo (o una superior) ya guardó una
  política**: una entidad que nunca la configuró no tiene regla, y por lo tanto no tiene aviso. Así la
  actualización no llena el tablero de avisos de un día para el otro; al guardar la política el asistente muestra
  cuántos riesgos quedan fuera y permite corregirlos. El aviso es de calidad (como los otros del método), no genera
  correo.
- Tarjeta del tablero **"Revisiones al día"** con dos números, ambos con detalle navegable:
  - Riesgos activos (no cerrados ni eliminados) con la próxima revisión vigente (no vencida), sobre el total de
    riesgos activos. Un riesgo sin fecha cuenta como no vigente.
  - Revisiones hechas **a tiempo** en los últimos 12 meses: la revisión es a tiempo si su fecha es igual o anterior al
    **plazo que estaba vigente cuando se registró**. Ese plazo (el que tenía el riesgo en ese momento, incluidos los
    adelantos por eventos o por nivel y las fechas puestas a mano) se guarda en la revisión al crearla. Para las
    revisiones anteriores a la 2.5.0 se usa la "próxima revisión" que había fijado la revisión anterior del mismo
    riesgo, y la primera revisión de un riesgo cuenta como a tiempo. Cálculo puro, con pruebas unitarias.
- Fechas de revisión visibles con su explicación: en el formulario del riesgo y en la pestaña Revisiones, un texto
  corto indica qué regla da el plazo y de qué entidad viene.

### 5.4 Pantalla de configuración y asistente

- Nueva sección **Política de revisión** en la pestaña ERM de la entidad (derecho de configuración para editar).
  Matriz editable, campo de días para eventos, y para cada celda se ve el valor efectivo y de dónde viene.
- **Asistente en tres pasos** en esa pestaña: (1) elegir un punto de partida: *Estándar* (los valores iniciales),
  *Exigente* (mitad de plazo, mínimo 1 mes) o *Mínimo anual* (todo a 12 meses); (2) ajustar la matriz con una
  explicación al lado de cada fila; (3) vista previa: cuántos riesgos activos tienen hoy la próxima revisión más
  lejos de lo que permitiría la política, con un botón **"Adelantar esas fechas"**. Los puntos de partida y las
  sugerencias son llamada mía.
- Al guardar, el asistente escribe **todas las celdas de forma explícita** (también las del punto de partida
  *Estándar*), de modo que la política de la entidad queda registrada y auditable y no cambia si el plugin cambia sus
  valores iniciales. Las celdas que la persona deja vacías heredan de la entidad superior.
- **"Adelantar esas fechas"** actúa sobre los riesgos activos de la entidad y de sus subentidades, aplicando a cada
  riesgo la política que le corresponde (la de su propia cadena). Pide confirmación, solo adelanta, deja una línea
  de historial por riesgo, y exige el derecho de configuración **y** poder actualizar cada riesgo: los que la persona
  no puede actualizar se omiten y se informa cuántos fueron. La vista previa cuenta lo mismo que se aplicaría.
- Nuevo paso en la **lista de arranque** del tablero (`Onboarding`): "Definir la política de revisión", que lleva al
  asistente. Se marca como hecho cuando existe al menos una celda guardada en la cadena de entidades.

### 5.5 Datos

- Tabla nueva `glpi_plugin_erm_reviewpolicies`: entidad, categoría (0 = general), nivel, meses; clave única
  (entidad, categoría, nivel). Se crea en la instalación y en la migración a 2.5.0; se borra al desinstalar.
- Campo nuevo `event_review_days` en la configuración por entidad (`glpi_plugin_erm_entityconfigs`), nulo = hereda,
  valor inicial 30.
- Campo nuevo `due_date` (fecha, nulo permitido) en `glpi_plugin_erm_reviews`: el plazo vigente del riesgo en el
  momento de registrar la revisión. Las revisiones, que no se modifican, lo reciben al crearse. Sin cambios en
  `glpi_plugin_erm_risks`.

### 5.6 Qué cambia en el código existente (ubicaciones conocidas)

- `Review::showForRisk()` (sugerencia de próxima fecha), `Review::prepareInputForAdd()` (guarda `due_date`) y
  `Review::post_addItem()` (fecha vacía).
- `Risk::prepareInputForAdd()` o `post_addItem()` (fecha inicial) y `Risk::post_updateItem()` (nivel que empeora).
- `Event_Item::post_addItem()` (vínculo con un riesgo; solo cuando el elemento vinculado es un riesgo del ERM).
- `MethodChecks` (aviso nuevo), `Dashboard` (tarjeta), `Onboarding` (paso nuevo), `EntityConfig` (sección y guardado,
  con registro en el historial de la entidad como el apetito).
- Clases puras nuevas: resolución de la política y cálculo de cumplimiento (con pruebas unitarias).

## 6. Documentación (parte de la entrega, no un extra)

- **Idiomas y estructura.** Español, inglés y portugués de Brasil, con el mismo nombre de archivo en `docs/es/`,
  `docs/en/` y `docs/pt_BR/` (los archivos actuales se mueven con `git mv` y se actualizan los enlaces del README y
  de la ayuda). Hoy toda la documentación está solo en español y una traducción a medias confunde, así que esta
  entrega incluye el **juego completo en inglés** (manual de usuario, guía de administración, guías rápidas, caso
  completo y revisión de seguridad) y en portugués el manual y las guías. El portugués lo traduce quien construye y
  conviene que lo lea una persona nativa (por ejemplo, quien aportó la traducción de la interfaz).
- **Regla de mantenimiento** en `CONTRIBUTING.md`: un cambio en la documentación de un idioma no se publica sin
  actualizar los otros dos.
- `manual-usuario`: sección de revisiones reescrita con la política, el "por qué esta fecha" y los disparadores.
- `guia-administracion`: configuración de la política, asistente, vista previa, derechos.
- `guias-rapidas`: una página para el dueño del riesgo y otra para quien administra.
- Ayuda en pantalla (`data/help/es.json`, `en.json`, `pt.json`): cajas en la pestaña Revisiones y en la configuración.
- **Corrección pendiente de la 2.4.0**: el manual no dice que la aceptación se revoca sola al cambiar lo aceptado, ni
  que la segregación de funciones incluye al grupo responsable y a los responsables de acciones y KRI. Se corrige en
  la misma entrega.
- `CHANGELOG.md`, `docs/revision-seguridad.md` (derechos de la nueva configuración).

## 7. Pruebas

- **Unitarias** (sin GLPI): resolución con herencia de entidades y categorías, valores iniciales, rango 1–36, mínimo
  entre fecha actual y fecha de la política, cálculo de revisiones a tiempo (primera revisión, fecha igual, atraso).
- **De integración** (GLPI real, en el CI): riesgo nuevo recibe fecha; registrar una revisión sin fecha usa la
  política; empeorar el nivel adelanta y mejorar no cambia nada; vincular un evento adelanta y vincular a un riesgo
  que ya vence antes no cambia nada; una fecha manual anterior a la de la política no se pisa; herencia entre entidad
  y subentidad; sin derecho de configuración no se edita; el aviso de "más lejos que la política" (y que no existe
  mientras la entidad no guardó una política); eventos de ganancia y eventos anteriores a la última revisión no
  adelantan; `due_date` guardado al registrar una revisión; la acción "Adelantar esas fechas" omite los riesgos que
  la persona no puede actualizar; la tabla nueva desaparece al desinstalar. Un chequeo en el CI de que existan los
  tres juegos de documentación con los mismos archivos.
- Verificación manual en el laboratorio antes de publicar, y CI completo en verde.

## 8. Lo que queda a criterio de quien construye

Nombres exactos de columnas y clases, diseño visual del asistente y de la tarjeta, textos de ayuda, orden de los
pasos de la lista de arranque, y cómo mostrar de forma compacta el origen de cada celda de la matriz.

## 9. Decisiones y llamadas

**Decidido por el solicitante:** frecuencia según nivel y tipo de riesgo; enfoque de matriz configurable; que
la documentación sea completa y que haya un asistente que ayude a entender y configurar.

**Decidido por el solicitante (segunda ronda):** todo debe ser API primero e IA primero; la pieza 2 es la API del
ERM; los agentes no aceptan riesgos.

**Llamadas mías para revisar:** los tres idiomas de la documentación y el juego completo en inglés; el aviso de
fecha lejana solo después de guardar una política (sin avisos masivos al actualizar); sin campo de excepciones;
eventos de pérdida y casi-incidente (no ganancias) y solo si son posteriores a la última revisión; guardar el plazo
vigente en cada revisión (`due_date`) para medir "a tiempo" sin flatear; el asistente escribe todas las celdas; el
alcance de "Adelantar esas fechas" (entidad y subentidades, solo riesgos que la persona puede actualizar); valores
iniciales de la matriz; los tres puntos de partida del asistente; 30 días para
eventos; solo adelantar y nunca alargar automáticamente; no tocar fechas existentes al actualizar; la tarjeta con dos
números; el rango de 1 a 36 meses; editar solo categorías raíz en la primera versión; no incluir cambio de apetito
como disparador.
