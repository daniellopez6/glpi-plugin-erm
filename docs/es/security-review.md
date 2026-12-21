# Revisión de seguridad - ERM

Autorrevisión de 2.0.2 (22/11/2026) y revisión externa de 2.3.2 hecha por el equipo del catálogo de GLPI
([issue #1](https://github.com/daniellopez6/glpi-plugin-erm/issues/1)), con sus correcciones en 2.4.0. Última
actualización: 17/12/2026 (trabajo asociado a las acciones, 2.7.0). Alcance: todo el código del plugin (`setup.php`, `hook.php`, `src/`, `front/`, `templates/`).

## Método

1. **Búsqueda de patrones de riesgo**: SQL armado a mano, salida sin escapar, funciones peligrosas (`eval`, `exec`,
   `unserialize`, `include` dinámico), manejo de archivos y red, uso de variables globales de la petición.
2. **Revisión de autorización** de los 17 controladores web y de cada clase cuando se usa por la **API REST de GLPI**
   (que no pasa por los controladores): alta, lectura, listado, modificación y borrado.
3. **Revisión de reglas de negocio con impacto en seguridad**: segregación de funciones (aceptación de riesgos,
   aprobación de evaluaciones de IA), alcance por entidad y por "ver sólo propios", tareas automáticas que cambian de
   sesión.
4. **Dependencias**: `composer audit` y contenido del paquete que se instala.
5. **Verificación en una instancia real** (GLPI 12.0.2) con usuarios de distintos perfiles.

## Resultado general

| Área | Resultado |
|---|---|
| Inyección SQL | Sin hallazgos. Todas las consultas usan el constructor de consultas de GLPI (parámetros escapados); el único SQL literal es el DDL fijo de la instalación. |
| XSS | Sin hallazgos. Las plantillas Twig escapan por defecto; cada `\|raw` recibe HTML generado con escape (insignias, enlaces y desplegables de GLPI). Los correos los escapa el motor de notificaciones de GLPI. El PDF escapa cada valor. |
| CSRF | Sin hallazgos. Todas las acciones son POST y GLPI 12 valida el token CSRF de cada petición por su cuenta (GLPI 12 ya no usa la declaración `csrf_compliant`). Los GET sólo leen. |
| Funciones peligrosas, archivos, red | No se usan. No hay carga de archivos propia (se usan los documentos de GLPI). |
| Autorización en la interfaz web | Correcta: cada controlador verifica el permiso y la entidad antes de actuar. |
| Autorización por la API REST | **Hallazgos corregidos en 2.0.2** (ver abajo). |
| Segregación de funciones | Correcta y probada: nadie vinculado al riesgo (dueño, grupo responsable, responsables de sus acciones y KRI) lo acepta, y un cambio en lo aceptado anula la aceptación; quien escribe o edita una evaluación de IA no la aprueba; las evaluaciones enviadas o aprobadas y las revisiones no se modifican. |
| Dependencias | Sin dependencias en ejecución. `composer audit`: sin vulnerabilidades conocidas en las de desarrollo, que no se incluyen en el paquete. |
| Secretos | El repositorio se revisa antes de cada publicación (contraseñas, tokens, direcciones internas). |

## Hallazgos corregidos

| # | Hallazgo | Severidad | Corrección |
|---|---|---|---|
| 1 | Por la API, los listados de indicadores, mediciones, revisiones y vínculos (tablas sin entidad propia) mostraban registros de todas las entidades y de riesgos ajenos a perfiles "ver sólo propios". | Media | Filtro de visibilidad por riesgo o evento visible, aplicado por GLPI a la API y al buscador (2.0.2). |
| 2 | Por la API se podían crear, modificar o borrar vínculos de riesgos y eventos sin permiso sobre el riesgo o el evento, y cambiar a qué riesgo apuntaba un vínculo. | Media | Permisos por registro delegados al riesgo o evento; sólo el comentario de un vínculo es modificable (2.0.2). |
| 3 | Por la API se podía mover un indicador o una medición a otro riesgo, y un riesgo, evento, sistema de IA o configuración a una entidad sin acceso. | Media | El riesgo de un indicador y el indicador de una medición no cambian; mover a otra entidad exige acceso a ella (2.0.2). |
| 4 | Los reportes del personal se podían crear o cambiar de estado por la API sin pasar por su circuito. | Baja | Sólo se crean y revisan por su circuito (2.0.2). |
| 5 | La tarea de KRI automáticos ejecutaba la búsqueda con los permisos de su dueño aunque estuviera desactivado. | Baja | No se ejecuta para usuarios desactivados o eliminados (2.0.2). |
| 6 | Hallazgos de versiones anteriores, ya corregidos: acciones movidas de riesgo (1.4.1), estadísticas con eventos de otras entidades (1.5.1), alcance de las fotos trimestrales (1.8.1), KRI con búsquedas ajenas (1.9.1 y 1.9.2), evaluaciones de IA editables tras el envío y lista de editores truncable (2.0.0 y 2.0.1). | Media | Ver CHANGELOG. |

## Revisión externa de 2.3.2 (corregida en 2.4.0)

El equipo del catálogo de GLPI encontró 8 hallazgos de severidad baja y ninguno más grave. Todos están corregidos y
verificados en una instancia real de GLPI 12.0.2 con usuarios de distintos perfiles.

| # | Hallazgo | Corrección |
|---|---|---|
| 1 | Los códigos y resultados de prueba de los controles de GRC Manager se mostraban (y se enviaban por correo) sin exigir el derecho de GRC Manager. | Se exige el derecho que el propio GRC Manager pide para los controles y la visibilidad de cada control (desde 2.6.1 ERM le consulta a GRC Manager cada sección en lugar de comprobar un solo derecho); los correos llevan sólo una cantidad. |
| 2 | El formulario de nueva evaluación de IA mostraba el nombre de sistemas de otras entidades. | Se muestra sólo si el usuario puede ver el sistema. |
| 3 | La desinstalación dejaba notas, historial y perfiles, y la documentación decía que borraba todo. | Se borran notas, historial, documentos y preferencias de todos los elementos; los perfiles de rol se conservan a propósito, están documentados y recuperan sus permisos al reinstalar. |
| 4 | Una migración usaba SQL escrito a mano. | Usa el constructor de consultas de GLPI. |
| 5 | Un riesgo aceptado podía cambiar (evaluación, tratamiento, dueño) conservando la aceptación. | El cambio de lo aceptado anula la aceptación y el Comité debe aceptar de nuevo. |
| 6 | La segregación de funciones sólo excluía al dueño. | Excluye también al grupo responsable y a los responsables de acciones y KRI, antes y después del cambio. |
| 7 | Un perfil "ver propios" con papelera o purga podía borrar riesgos que no veía. | Mover a la papelera y purgar exigen poder ver el riesgo. |
| 8 | La pestaña "Elementos relacionados" mostraba nombres de objetos de otras entidades. | Sólo lista objetos que el usuario puede ver (derecho del tipo y visibilidad). |

Además se aplicaron todas las notas de calidad del informe (textos sin traducir, validación de valores recibidos como
arreglo, reconocimiento de Super-Admin por derecho y no por nombre, limpieza de alertas al purgar, reglas de negocio
repetidas en el servidor, historial de apetito y de revisión de reportes, comentarios en inglés).

## Derechos de la política de revisión (2.5.0)

La política de revisión (matriz de meses por tipo de riesgo y nivel, días para eventos y adelanto en bloque de fechas) no
agrega un derecho nuevo: usa los existentes.

| Operación | Quién puede hacerla |
|---|---|
| Ver la política y su vista previa | Quien ve la configuración de la entidad (pestaña "Riesgos corporativos (ERM)"). |
| **Guardar la política** (matriz y días para eventos) | Derecho **Categorías, apetito y tolerancia** (`plugin_erm_config`) con **Actualizar** y acceso a la entidad. Se controla en el servidor, no sólo en la pantalla. Cada celda se valida (entero de 1 a 36; días de 1 a 365) y, si alguna es inválida, no se guarda nada. Cada cambio queda en el historial de la entidad. |
| **Adelantar fechas en bloque** ("Adelantar esas fechas") | El mismo derecho de configuración **y** poder actualizar cada riesgo. Los riesgos que la persona no puede actualizar se omiten y se informa cuántos; los cerrados y eliminados quedan fuera. Pide confirmación, tiene simulación previa, sólo adelanta y deja una línea de historial por riesgo. |
| Adelantos automáticos (nivel que empeora, evento vinculado) | Los hace el sistema al guardar el riesgo o vincular el evento; no requieren ningún derecho extra de quien dispara el cambio, sólo adelantan (nunca alargan) y quedan en el historial. |

**Operación por API y cuentas de servicio.** Las reglas de revisión viven en el propio objeto (riesgo, evento, revisión),
así que se cumplen igual cuando el cambio llega por la API de GLPI. Las cuentas de servicio y los agentes de IA que cargan
riesgos o eventos por API **no deben recibir el derecho "Aceptar riesgos"**: la aceptación formal es una decisión humana
del Comité y la segregación de funciones depende de eso (ver los hallazgos 5 y 6 de la revisión externa). Las
estadísticas de "Revisiones al día" respetan la visibilidad del usuario, igual que el resto del tablero.

## API de alto nivel (2.6.0)

El plugin agrega rutas bajo `/ERM` a la API de alto nivel de GLPI (vea la [guía de la API](api-guide.md)). Qué se
verificó:

- **Mismos derechos que la pantalla.** Las lecturas pasan por las condiciones de fila de los esquemas ("ver propios" y
  entidades, también en GraphQL); un registro que no se ve se responde como uno que no existe, y ninguna respuesta trae
  ids de riesgos que el usuario no ve (las listas de riesgos movidos u omitidos al adelantar revisiones se filtran; queda
  solo el total).
- **Aceptar riesgos por una API está desactivado por defecto.** Todo pedido que entre por la API vieja, la de alto nivel o
  GraphQL se rechaza si pone o saca el estado "Aceptado" o cambia su vigencia, salvo que se haya activado la opción
  "Permitir aceptar riesgos por API". La opción se guarda en una tabla propia, solo se cambia en pantalla con el derecho de
  configuración sobre la entidad raíz y cada cambio queda registrado; ninguna API puede escribirla. Esto **cambia el
  comportamiento de la API vieja**, que antes podía aceptar. La ruta del pedido se normaliza antes de compararla.
- **Las escrituras** se validan de forma estricta (campos desconocidos y de solo lectura, valores fuera de lista,
  registros relacionados que la pantalla no ofrecería) y se pueden simular: la operación real corre en una transacción que
  se deshace.
- Corregido en el camino: las categorías de otras entidades se mostraban en la pantalla de la política de revisión y en
  sus mensajes; ahora solo aparecen las que la entidad puede usar.
- Recomendación que queda: no dar a las cuentas de servicio o de IA el derecho "Aceptar riesgos", y saber que el perfil
  Comité de riesgos puede activar la opción.

## Trabajo asociado a las acciones (2.7.0)

Cada acción puede vincularse con tickets y tareas de proyecto (tabla propia `glpi_plugin_erm_actions_items`). Qué se
verificó:

- **Vincular, quitar y crear tickets** exigen el derecho de actualizar tratamiento, poder actualizar la acción (que exige
  ver el riesgo) y, para vincular, ver el trabajo. Los destinos inexistentes, ocultos o plantillas dan la misma respuesta
  (`invalid_target`), sin revelar si existen. Crear un ticket usa la comprobación de GLPI (derecho de crear y entidad)
  y es todo o nada.
- **Qué ve quien no ve el trabajo**: el estado de ejecución calculado y los contadores (decisión del responsable: se
  calculan con todos los datos reales, de lo contrario la misma acción tendría estados distintos según quién mira). Nunca
  títulos del trabajo (ni en pantalla, historial, tablero, informe, API de alto nivel ni en la API REST vieja de GLPI). Los ids
  figuran solo en la línea del historial `<Tipo> #id` y para trabajo eliminado de GLPI (ya no hay nada que proteger). La
  API REST vieja de GLPI lista solo los vínculos con trabajo que el usuario puede leer: los vínculos con trabajo que no
  ve (o con plantillas o trabajo que ya no existe) no se listan ni se cuentan, así que filtrar u ordenar esa lista no los
  revela. Como defensa adicional, un vínculo leído directamente también omite `itemtype`, `items_id` y el comentario
  cuando el trabajo no es legible. La lista replica solo las reglas de visibilidad del núcleo de GLPI: las restricciones que
  otros plugins agregan con el gancho de permisos del ítem no se replican en ella (un vínculo leído directamente sigue sin
  revelarse, porque esa comprobación usa `can()`).
- El estado calculado es solo informativo: no escribe nada, no deja historial y no cambia los avisos de acción vencida.
- Los tableros y la API cuentan solo las acciones de los riesgos que el usuario ve.
- GLPI no exige los campos obligatorios de las plantillas de ticket al crear un ticket por código, y sus reglas de
  negocio pueden mover el ticket de entidad; se documenta en la guía de administración.

## Riesgos desatendidos (2.9.0)

La pantalla de riesgos desatendidos, el escalamiento y sus rutas de API no agregan ningún derecho de perfil. Qué se diseñó y se probó:

- **La lista y la simulación** usan las reglas del registro (derechos, entidades, "ver propios"): nadie ve un riesgo que no
  podría ver en el registro, ni en pantalla ni por la API.
- **Un escalamiento real por la API** exige el derecho de modificar la configuración de ERM (`plugin_erm_config` con
  Actualizar) en cada entidad a la que se avisaría, y nunca el derecho de aceptar riesgos; así, las cuentas de servicio y
  de IA, que no deben tener este último, no reciben por ahí un camino para aceptar nada. La simulación sólo exige
  lectura y no envía ni escribe nada.
- **Destinatarios**: nadie recibe un aviso de un riesgo que no puede ver (cada candidato se verifica en su propia
  sesión). El Comité sale sólo de perfiles que no son Super-Admin y que tienen el derecho de aceptar; no hay
  alternativa de Super-Admin.
- **La acción diaria** lee todas las entidades sin usuario y avisa sólo a las personas anteriores; la notificación se
  crea inactiva para que activarla sea una decisión del administrador.
- Los avisos registran sólo identificadores, nivel, motivo y fecha (ningún texto libre del riesgo más allá de lo que el
  correo muestra a sus destinatarios).

## Catálogo de normas (2.10.0)

La pantalla de normas, la pestaña del riesgo y sus rutas de API no agregan ningún derecho de perfil. Qué se diseñó y se probó:

- **Sólo cuentan los riesgos legibles.** La cobertura (pantalla y API) y la pestaña del riesgo usan las mismas reglas de
  visibilidad que el registro (derechos, entidades, "ver propios"): un riesgo que el usuario no puede leer no se lista
  ni se cuenta, y no se muestra un vínculo hacia él. Las lecturas no hacen una consulta por riesgo.
- **Derechos.** Ver = leer riesgos. Vincular un riesgo con áreas = el derecho de actualizar ese riesgo (también como
  simulación por la API). Activar normas y definir normas propias = el derecho de configuración de ERM
  (`plugin_erm_config` con Actualizar) en la entidad. Nada usa el derecho de aceptar riesgos.
- **Entidades.** La activación se hereda hacia abajo en el árbol de entidades y una subentidad puede desactivar una
  norma; una norma propia sólo es visible en su entidad y, si se comparte, en sus subentidades, y su clave es única en
  el árbol. Una entidad fuera de alcance se rechaza (403), con la misma respuesta que una que no existe.
- **No se guarda texto de ninguna norma.** Los archivos que trae el plugin tienen sólo el número y el título público de
  cada norma y nombres de áreas y resúmenes de redacción propia, sin numeración de cláusulas; una prueba automática
  falla si un nombre o resumen muestra un patrón de numeración, está vacío o supera los 280 caracteres. Los resúmenes
  de las normas propias los escribe la organización y están limitados a 280 caracteres.
- **El contenido es un borrador** a validar por quien conozca la norma antes de apoyarse en él, y una guía que no
  reemplaza a la norma; las pantallas y la documentación lo dicen. ERM muestra cómo los riesgos cubren temas: no
  certifica ningún cumplimiento.
- **Regla de numeración de cláusulas.** El contenido que trae el plugin nunca usa números de cláusulas ni de anexos
  ("4.1", "Anexo", "Cláusula" y sus traducciones); lo hacen cumplir las pruebas automáticas y debe mantenerse en
  cualquier cambio del contenido.
- **Las sugerencias nunca escriben.** Una sugerencia se calcula al leer; sólo una confirmación explícita (o un `PUT`
  con `dry_run=false`) crea un vínculo, y deja una línea en el historial del riesgo. La API lista los pares que un
  `PUT` quita o quitaría.
- **Salida.** Los nombres y resúmenes los escapan las plantillas; los datos de la tarjeta de ISO 27001 salen de GRC
  Manager sólo por su superficie documentada y sólo si el usuario puede verlos.

## Controles automáticos

Cada cambio entra por pull request y la rama principal está protegida: no se publica nada con la integración continua
en rojo (sintaxis, PHPUnit, estilo PSR-12, PHPStan, catálogos de idioma al día y binarios `.mo` iguales a su `.po`).
SonarQube Cloud analiza cada cambio, las acciones de la integración continua están fijadas por commit, y GitHub revisa
secretos y dependencias.

## Riesgos residuales y recomendaciones de operación

- **Permisos de GLPI**: la seguridad depende de asignar bien los perfiles por entidad. Usar los perfiles "ERM - ..."
  como base y revisar periódicamente quién tiene "Aprobar evaluaciones", "Aceptar riesgos" y "Configuración".
- **API REST**: habilitarla sólo si se usa, con clientes API restringidos por IP y tokens personales.
- **Notificaciones**: los correos incluyen el nombre de los riesgos; usar un servidor SMTP con TLS.
- **Desinstalación**: borra las tablas del plugin y las filas que GLPI guarda de sus elementos (notas, historial, documentos vinculados, preferencias, permisos y notificaciones); conserva a propósito los perfiles de rol «ERM - …» (ver la guía de administración); hacer un backup antes.
- **Historial**: GLPI registra los cambios, pero su historial no es inmutable a nivel de base de datos; si se
  requiere, enviar los registros a un SIEM.

Para reportar una vulnerabilidad, ver [SECURITY.md](../../SECURITY.md).
