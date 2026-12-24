# Control de cambios - ERM (Gestión de Riesgos Corporativos)

Este documento describe cómo se controlan los cambios del plugin: cómo se clasifican, qué se verifica antes de
publicarlos, cómo se publican y qué debe hacer quien administra la instalación al actualizar. Describe lo que se
hace hoy; si el proceso cambia, se actualiza acá en el mismo cambio.

Versión del plugin: 2.10.x · GLPI 12.0.x · PHP 8.2+ · Estado: **beta**

## 1. Alcance y responsabilidades

- **Mantenedor:** `daniellopez6` (propietario del repositorio y de las versiones publicadas). Es el único que
  aprueba y publica; `CODEOWNERS` lo asigna a todo el repositorio.
- **Quien administra la instalación:** decide cuándo actualizar, hace el backup y aplica la guía de la sección 6.
- **Vulnerabilidades:** se informan en privado, según `SECURITY.md`. Solo la última versión recibe correcciones de
  seguridad.

## 2. Clasificación de los cambios

Las versiones siguen el versionado semántico (`X.Y.Z`).

| Tipo | Versión | Qué incluye | Qué debe pasar |
|---|---|---|---|
| Corrección | `Z` | Errores y ajustes sin cambio de funcionamiento. | Pruebas y controles automáticos. |
| Funcionalidad | `Y` | Funciones nuevas, tablas nuevas, cambios de comportamiento documentados. | Lo anterior, más documentación en los tres idiomas y revisión independiente. |
| Seguridad | `Z` o `Y` | Cambios en permisos, aceptación de riesgos, entradas externas o API. | Lo anterior, más revisión de seguridad; se registra en `Security` del changelog. |
| Con cambio de comportamiento | `Y` | Algo que antes funcionaba de una manera y ahora no. | Se destaca en negrita en el changelog, en la sección `Changed`. |

Si un cambio agrega o modifica tablas de la base de datos, la versión sube (`Y`) y el plugin las crea al
instalar (ver sección 6).

## 3. Qué se verifica antes de publicar

Todo cambio entra por una *pull request* contra `main`. La rama `main` está protegida: no admite subidas directas
ni reescritura del historial, exige que la rama esté al día y que pasen los controles `checks` e `integration`
(también rige para el administrador del repositorio).

**Controles automáticos (CI en cada pull request):**
- Sintaxis PHP, pruebas unitarias, estilo de código (PSR-12) y análisis estático (PHPStan).
- Que los catálogos de idiomas compilados (`.mo`) coincidan con los `.po`, y que los `.po` estén al día con el
  código.
- Que exista la documentación en todos los idiomas (`tools/check_docs.py`).
- **Integración** sobre un GLPI 12 real con MySQL: instala el plugin, corre las pruebas de permisos y de la API,
  desinstala y vuelve a instalar.
- Análisis de calidad y seguridad del código (SonarCloud).

**Revisión:** el cambio se revisa antes de mergear. Los cambios funcionales y de seguridad tienen además una
revisión independiente del código y una revisión final de toda la rama.

**Documentación y textos:** cada cambio visible actualiza el `CHANGELOG.md`, las guías (es, en, pt_BR) y las
traducciones en el mismo cambio.

**Reglas de código** (`CONTRIBUTING.md`): acceso a la base solo por el iterador de GLPI, control de permisos en
cada punto de entrada, plantillas Twig sin `|raw` sobre datos del usuario, y funcionamiento sin GRC Manager.

## 4. Publicación

1. Se mergea la pull request a `main` con todos los controles en verde.
2. Se actualizan la versión (`setup.php`, `plugin.xml`) y el `CHANGELOG.md` con la fecha de publicación.
3. Se crea la etiqueta de git con el número de versión (por ejemplo `2.6.0`) sobre el commit mergeado.
4. Se publica la *release* en GitHub con el archivo `glpi-erm-X.Y.Z.tar.bz2` y las notas tomadas del changelog.
   El archivo no incluye pruebas ni herramientas de desarrollo.
5. Se verifica que el archivo se descargue desde la URL pública y que sea idéntico al generado.

La versión de `plugin.xml` apunta al archivo de la release, por eso la publicación se hace junto con el merge. El
estado del plugin (`beta` o estable) figura en `plugin.xml` y en el `README.md`.

## 5. Vuelta atrás

- Cada versión publicada sigue disponible en las *releases*; se vuelve a una versión anterior reemplazando la
  carpeta del plugin.
- **Antes de actualizar hacé un backup de la base de datos.** Las actualizaciones agregan tablas y columnas pero no
  borran datos; sin embargo, una versión anterior no conoce las tablas nuevas. Si hace falta volver atrás después de
  haber usado funciones nuevas, restaurá el backup.
- Una corrección de un error grave se publica como versión `Z` nueva sobre `main`; no se reescriben versiones ya
  publicadas.

## 6. Guía para quien actualiza

1. Backup de la base de datos.
2. Reemplazar la carpeta `glpi/plugins/erm/` por la nueva versión.
3. Ejecutar `plugin:install -u glpi --force erm`, `plugin:activate erm` y `cache:clear` (ver la
   [guía de administración](admin-guide.md), sección 2). La instalación es idempotente: crea lo que falta y no
   modifica permisos ni datos existentes.
4. Leer en el [changelog](../../CHANGELOG.md) la versión nueva, en especial `Changed` (cambios de comportamiento) y
   `Security`.
5. Verificar con dos perfiles (acceso total y "solo riesgos propios") que las pantallas afectadas funcionan.

**Versiones con impacto para quien administra** (resumen; el detalle está en el changelog):

| Versión | Qué revisar |
|---|---|
| 2.11.0 | Sin cambios de esquema ni migración de datos y sin derechos nuevos: bloque **Cobertura por norma** en el tablero, cobertura de ISO 27001 por tema del Anexo A (leída de GRC Manager, solo si está activo y el usuario puede leerlo) en la pantalla **Normas** y ruta nueva `GET /Standards/Overview`. ERM no escribe en GRC. |
| 2.10.1 | Sin cambios de esquema ni migración de datos: solo cambia la pantalla **Normas** cuando no hay ninguna norma activa (aviso destacado con un botón *Activar normas* hacia la pestaña de la entidad). Sin derechos nuevos. |
| 2.10.0 | Cuatro tablas nuevas: `glpi_plugin_erm_standards` y `glpi_plugin_erm_standardareas` (normas propias y sus áreas), `glpi_plugin_erm_standardsactive` (activación por entidad) y `glpi_plugin_erm_risks_standardareas` (vínculos entre riesgos y áreas); las crea la actualización del plugin (`plugin:install --force erm` después de reemplazar la carpeta), no se modifica ni se borra nada existente y se eliminan al desinstalar. **Todas las normas empiezan inactivas**: no se ve nada nuevo hasta que quien administra activa normas en la pestaña de la entidad. Sin derecho de perfil nuevo ni migración de datos. Pantalla nueva **Normas**, pestaña **Normas** en el riesgo, sección en la pestaña de la entidad y cinco rutas de la API de alto nivel. El contenido que trae el plugin (ISO 9001, 37001, 37301, 26000) es un borrador a validar por quien conozca la norma. |
| 2.9.1 | Columna nueva, que admite nulos, `glpi_plugin_erm_concerns.category_key` (tipo de riesgo elegido en el reporte de autoservicio); la agrega automáticamente la actualización del plugin (`plugin:install --force erm` después de reemplazar la carpeta), se puede repetir sin riesgo y se elimina con la tabla al desinstalar. Los reportes existentes quedan vacíos. Sin derecho nuevo ni otra migración de datos. |
| 2.9.0 | Tablas nuevas `glpi_plugin_erm_neglectpolicies` (plazos por entidad, categoría y nivel) y `glpi_plugin_erm_escalations` (avisos enviados); las crea la actualización del plugin (`plugin:install --force erm` después de reemplazar la carpeta) y se eliminan al desinstalar. Acción automática nueva `ermescalate` (diaria) y evento de notificación nuevo `erm_escalation`, **creado inactivo**: un administrador debe activarlo (y las notificaciones de GLPI) para que salgan correos; mientras está inactivo no se registra nada como enviado, y la primera ejecución después de activarlo puede avisar de todo el atraso. Sin derecho de perfil nuevo ni migración de datos. Pantalla nueva **Riesgos desatendidos**, sección de plazos en la pestaña de la entidad y cuatro rutas nuevas de la API de alto nivel. |
| 2.8.0 | Sin cambios de esquema. ERM lee GRC Manager sólo por su superficie documentada y requiere GRC Manager 2.113.0 o superior para los controles de cada riesgo (versiones anteriores: esos controles se ocultan; el mapa integral y los riesgos de GRC siguen funcionando). Ya no se muestra el titular de los riesgos de proveedores; el aviso por correo de controles fallidos usa la sesión del dueño del riesgo. |
| 2.7.0 | Tabla nueva `glpi_plugin_erm_actions_items` (vínculos entre acciones y tickets o tareas de proyecto); se crea con `plugin:install --force erm` después de reemplazar la carpeta; no hay migración de datos; se elimina al desinstalar. Estado de ejecución calculado (informativo), tarjeta "Ejecución verificada", `execution` y tres rutas nuevas en la API de alto nivel. |
| 2.6.1 | Los datos de GRC Manager en el mapa integral, el informe de Directorio y los controles de cada riesgo siguen los derechos que el propio GRC Manager exige para cada sección (riesgos, riesgos de proveedores, controles). Sin cambios de esquema. |
| 2.6.0 | Tabla nueva `glpi_plugin_erm_settings`. Aceptar, revocar o prorrogar la aceptación de un riesgo por cualquier API de GLPI queda bloqueado salvo que se habilite la opción "Permitir aceptar riesgos por API" (apagada de fábrica). El rango de `event_review_days` se valida. |
| 2.5.0 | Política de revisión: las fechas de revisión se calculan también sin una política guardada. |

## 7. Compatibilidad

| Componente | Soporte |
|---|---|
| GLPI | `~12.0.0` (probado en CI con 12.0.2). |
| PHP | 8.2 o superior. |
| GLPI GRC Manager | Opcional. ERM funciona sin él; si está instalado, ERM lee sus datos en solo lectura. |

La compatibilidad con GLPI se declara en `plugin.xml` y se prueba en CI. Frente a GRC Manager todavía no hay una
prueba automática: se verifica a mano al actualizar cualquiera de los dos plugins.
