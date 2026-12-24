# Guía de administración - ERM (Gestión de Riesgos Corporativos)

Versión del plugin: 2.10.x · GLPI 12.0.x · PHP 8.2+

## 1. Instalación

1. Descargá el archivo de la versión (`glpi-erm-x.y.z.tar.bz2`) y descomprimilo en `glpi/plugins/`: debe quedar
   la carpeta `glpi/plugins/erm/` (el nombre de la carpeta no se puede cambiar).
2. Instalá y activá:
   ```bash
   cd /var/www/html/glpi
   sudo -u www-data php bin/console plugin:install -u glpi erm
   sudo -u www-data php bin/console plugin:activate erm
   sudo -u www-data php bin/console cache:clear
   ```
   También se puede hacer desde **Configuración → Complementos**.
3. La instalación crea las tablas `glpi_plugin_erm_*`, la taxonomía inicial de categorías con apetito y
   tolerancia (en el idioma del usuario que instala), las columnas por defecto del registro y los permisos con valores iniciales por perfil.
4. Los usuarios conectados deben **volver a iniciar sesión** (o cambiar de perfil) para ver el menú.

## 2. Actualización

1. Reemplazá la carpeta `glpi/plugins/erm/` por la nueva versión.
2. Ejecutá:
   ```bash
   sudo -u www-data php bin/console plugin:install -u glpi --force erm
   sudo -u www-data php bin/console plugin:activate erm
   sudo -u www-data php bin/console cache:clear
   ```
   La instalación es idempotente: crea lo que falta y **no modifica** permisos ni datos existentes.
3. Hacé un backup de la base de datos antes de cualquier actualización.

## 3. Permisos por rol

**Administración → Perfiles → (perfil) → pestaña "Riesgos corporativos (ERM)"**.

![Matriz de permisos](../screenshots/profile-rights.png)

| Fila | Columnas | Efecto |
|---|---|---|
| **Registro de riesgos corporativos** (`plugin_erm`) | Ver todos · Ver propios · Actualizar · Actualizar propios · Crear · Papelera · Purgar · Leer/Actualizar notas | "Propios" limita la lista, el tablero, los selectores y el acceso directo a los riesgos donde el usuario es dueño, pertenece al área responsable o tiene una acción o KRI asignado. |
| **Tratamiento y seguimiento** (`plugin_erm_treatment`) | Crear · Actualizar · Purgar | Acciones, indicadores y mediciones de los riesgos que el usuario puede ver. El registro "Planes de acción" respeta la misma visibilidad: con "Ver propios", sólo las acciones de sus riesgos o asignadas al usuario. |
| **Categorías, apetito y tolerancia** (`plugin_erm_config`) | Ver todos · Actualizar · Crear · Papelera · Purgar | Taxonomía y apetito. La taxonomía se puede **consultar** también con permiso de lectura del registro. Con **Actualizar** también se configura por entidad el apetito, los criterios de impacto y la **política de revisión** (ver 4.1). |
| **Eventos de pérdida e incidentes** (`plugin_erm_event`) | Ver todos · Actualizar · Crear · Papelera · Purgar · Leer/Actualizar notas | Registrar eventos, vincularlos con riesgos y tickets. Para que la mesa de ayuda pueda reportar eventos alcanza con "Ver todos + Crear". |
| **Sistemas de IA y evaluaciones de impacto** (`plugin_erm_ai`) | Ver · Actualizar · Crear · Papelera · Purgar · Notas · **Aprobar evaluaciones** | Inventario de IA y evaluaciones de impacto. "Aprobar" permite aprobar o rechazar evaluaciones enviadas, nunca las propias. |
| **Aceptación formal de riesgos** (`plugin_erm_accept`) | Aceptar riesgos | Aceptar o revocar una aceptación. Nunca sobre un riesgo propio: el dueño, los integrantes del grupo responsable y los responsables de acciones o KRI del riesgo tampoco pueden aceptarlo. Con sólo este permiso, el usuario edita decisión, estado, justificación y fechas de revisión. Una aceptación se **revoca sola** si después cambia lo aceptado (ver más abajo). |

**Aceptación y segregación de funciones.** Quien tiene el permiso "Aceptar riesgos" no puede aceptar un riesgo al que
está vinculado: lo excluyen ser el **dueño**, pertenecer al **grupo responsable** o ser **responsable de una acción o
de un KRI** del riesgo. Se verifica con los valores que quedan después de guardar, y la lista de posibles aceptantes ya
los excluye. Además, la aceptación **se revoca sola cuando cambia lo aceptado**: evaluación (inherente, residual u
objetivo), impacto económico, decisión de tratamiento, dueño o grupo responsable. El riesgo vuelve a "Evaluado" y el
Comité debe aceptarlo de nuevo; cambiar fechas de revisión o la justificación no la revoca. Las cuentas de servicio y
los agentes que escriben por la API no deben recibir el permiso de aceptar.

Sin ningún permiso, el usuario no ve el menú, el tablero, el registro ni la pestaña "Riesgos corporativos" en
otros objetos.

### Trabajo asociado a las acciones (2.7.0)

Las acciones se pueden vincular con tickets y tareas de proyecto de GLPI (no con proyectos enteros). Los vínculos
tienen su propia tabla (`glpi_plugin_erm_actions_items`); no se usa la tabla de tickets de GLPI y no se toca el núcleo.

- **Para vincular o quitar**: el derecho de actualizar de "Tratamiento y seguimiento", poder actualizar la acción (lo que
  exige ver el riesgo) y poder **ver** el ticket o la tarea. Se acepta trabajo de **otra entidad** si la persona lo ve.
  Para quitar un vínculo cuyo trabajo ya no existe o está en la papelera no hace falta verlo. Con derechos limitados
  ("solo míos") el selector de tareas ofrece solo las que el usuario puede ver por sus derechos sobre proyectos.
- **Quién ve qué**: el estado calculado y los contadores los ve cualquiera que vea la acción, aunque no tenga derechos
  sobre los tickets o proyectos; el tipo, título, estado y vencimiento de cada vínculo solo con permiso sobre ese
  trabajo. Los tableros, el informe y la API de alto nivel cuentan con todos los datos reales (la acción se ve igual
  para todos); no muestran títulos ni ids del trabajo que el usuario no ve.
- **Crear un ticket desde la acción** necesita el derecho de crear tickets y acceso a la entidad (la comprobación es la
  de GLPI). El asignado (responsable de la acción) se omite, con un aviso, si quien crea no tiene el derecho de asignar o
  el usuario no se puede asignar en esa entidad. Qué conviene saber: GLPI **no exige los campos obligatorios de las
  plantillas de ticket** cuando el ticket se crea por código desde la acción (se observó con una categoría obligatoria);
  revise el ticket creado. Y las **reglas de negocio de tickets** (RuleTicket) pueden mover el ticket a otra entidad
  después de las verificaciones de ERM.
- **Purga**: al purgar un ticket o una tarea de proyecto se borra el vínculo y la acción deja la línea de historial
  "Ticket #id" (sin título). Al purgar una acción o un riesgo se borran sus vínculos. Al desinstalar el plugin, la tabla
  se elimina con el resto.
- **API vieja de GLPI**: igual que la API de alto nivel de ERM, no devuelve `itemtype`, `items_id` ni el comentario de los
  vínculos con trabajo que el usuario no puede ver (por lo tanto tampoco el título); la lista de la API vieja solo devuelve los vínculos con trabajo que el usuario puede leer; los demás no se listan ni se cuentan. La lista replica solo las reglas de visibilidad del núcleo de GLPI; las restricciones que agregan otros plugins con el gancho de permisos del ítem no se replican (un vínculo leído directamente sigue sin revelarse).
- **El estado calculado es informativo**: no cambia el estado declarado ni los avisos de acción vencida. No hay avisos
  por correo nuevos.

### Perfiles listos para asignar

La instalación crea seis perfiles de **interfaz estándar sin acceso al inventario** (equipos, software, redes,
etc.): sólo gestión de riesgos y lo mínimo de GLPI para cada rol. Se asignan en **Administración → Usuarios →
(usuario) → Autorizaciones**, por entidad.

| Perfil | Para quién | Registro | Tratamiento | Categorías | Aceptación | Eventos | GLPI |
|---|---|---|---|---|---|---|---|
| ERM - Gestor de riesgos | Responsable del proceso (CRO) | Todo + notas | Todo | Todo | — | Todo + notas | Documentos, tickets/problemas/cambios (lectura), entidades, usuarios y grupos (lectura) |
| ERM - Dueño de riesgo | Gerentes dueños de riesgos | Ver y actualizar propios | Crear + Actualizar | — | — | Ver + Crear | Documentos, tickets/problemas/cambios (lectura) |
| ERM - Responsable de tratamiento | Quien ejecuta acciones o mide KRI | Ver propios | Crear + Actualizar | — | — | Ver + Crear | Documentos |
| ERM - Comité de riesgos | Directorio / Comité | Ver todos + notas | — | Ver + Actualizar | Aceptar | Ver | Documentos (lectura) |
| ERM - Responsable de IA | Quien mantiene el inventario de IA | Ver y actualizar propios | Crear + Actualizar | — | — | Ver + Crear | Documentos; IA: crear, actualizar y notas (no aprueba) |
| ERM - Auditoría interna | Auditores | Ver todos + notas | — | Ver | — | Ver + notas | Documentos y tickets/problemas/cambios (lectura) |

En IA: el Gestor tiene todo menos aprobar, el Comité ve y **aprueba evaluaciones**, Auditoría lee. Todos incluyen base de conocimientos, preferencias personales y cambio de contraseña. Cada perfil se crea **una
sola vez** (se reconoce por una marca `[erm:...]` en el comentario, aunque se le cambie el nombre) y la instalación
**nunca lo modifica**: se puede adaptar libremente (la única excepción es el caso de reinstalar, ver la sección 10). Si se borra, se vuelve a crear en la próxima actualización;
para evitarlo, conservá la marca en otro perfil. La desinstalación no borra los perfiles (pueden tener usuarios
asignados) pero sí sus permisos del plugin; al reinstalar, los perfiles que quedaron sin ninguno recuperan los permisos
por defecto de su rol.

### Configuración sugerida

| Rol | Registro | Tratamiento | Categorías | Aceptación | Eventos |
|---|---|---|---|---|---|
| Colaborador (autoservicio) | — | — | — | — | — |
| Mesa de ayuda / técnicos | Ver propios | Crear + Actualizar | — | — | Ver + Crear |
| Dueño de riesgo | Ver propios + Actualizar propios | Crear + Actualizar | — | — | Ver + Crear |
| Gestor de riesgos / CRO | Todo | Todo | Todo | — | Todo |
| Comité de riesgos / Directorio | Ver todos + Leer notas | — | Ver + Actualizar | Aceptar | Ver |
| Auditoría interna | Ver todos + Leer notas | — | Ver | — | Ver + Leer notas |

Valores que asigna la instalación a los perfiles estándar: Super-Admin (todo, incluida la aceptación), Admin
(todo menos aceptar), Supervisor (ver, actualizar y crear), Technician (ver/actualizar propios y tratamiento),
Observer y Read-Only (ver todos).

## 4. Entidades y varias empresas

Cada riesgo pertenece a una entidad (con opción de visibilidad en sub-entidades). Los permisos se asignan por
entidad en **Usuarios → (usuario) → Autorizaciones**: un consultor puede gestionar varias empresas y el personal de
cada cliente sólo la suya.

En **Administración → Entidades → (entidad) → pestaña "Riesgos corporativos (ERM)"** (permiso "Categorías, apetito y
tolerancia") se configura por empresa:

- **Prefijo del código**: los riesgos nuevos se numeran `PREFIJO-001`, `PREFIJO-002`... de forma independiente en
  cada entidad. Vacío = hereda el de la entidad superior (por defecto `RC`). El código es único dentro de la entidad.
- **Apetito y tolerancia por categoría**: ajustan los valores por defecto de la taxonomía para esa empresa, con su
  propia declaración de apetito. Lo que se deja en "Heredado" toma el valor de la entidad superior o el de la
  categoría. La columna "Vigente" muestra el resultado.
![Configuración ERM de la entidad](../screenshots/entity-config.png)

- **Criterios de impacto económico**: pérdida neta mínima de cada nivel de impacto (Menor, Moderado, Mayor,
  Catastrófico) en la moneda de la organización. Dan una vara común a la evaluación y permiten sugerir el impacto
  desde el historial de pérdidas. Vacíos = se heredan de la entidad superior. Los montos deben crecer con el nivel.

![Criterios de impacto](../screenshots/impact-criteria.png)

- **Política de revisión**: cada cuánto se revisa cada tipo de riesgo según su nivel (ver 4.1).
- **Plazos de riesgos desatendidos**: cuántos días puede pasar un riesgo sin atención antes de considerarse desatendido
  y de que empiecen los avisos, según su nivel y su tipo (ver 4.2).
- **Categorías propias**: una empresa puede tener subcategorías propias creándolas en su entidad (por ejemplo,
  "Habilitaciones sanitarias" para una clínica).

Cuando un usuario ve varias entidades a la vez, el tablero agrega la tabla **Riesgos por entidad** (riesgos por
nivel, fuera del apetito, acciones vencidas, KRI en alerta y exposición), con acceso al registro filtrado.

![Riesgos por entidad](../screenshots/dashboard-entities.png)

### 4.1 Política de revisión

La sección **Política de revisión** de la pestaña "Riesgos corporativos (ERM)" de la entidad define cada cuánto debe
revisarse un riesgo según su nivel y su tipo. De ella salen la fecha de próxima revisión de los riesgos nuevos, la
propuesta al registrar una revisión y los plazos que adelantan los disparadores (el detalle desde el punto de vista de
quien usa la herramienta está en el [capítulo 9 del manual](user-manual.md#9-revisiones-del-riesgo)).

**La matriz.** Una fila por cada **categoría raíz** de la taxonomía (Estratégico, Financiero, Operacional,
Cumplimiento y legal, Fraude, Reputacional, ESG y climático, Inteligencia artificial y las raíces que la organización
haya creado) más una fila **General (categorías sin valor propio)**, y una columna por nivel (Bajo, Medio, Alto,
Crítico). Cada celda son los **meses entre revisiones**: un número entero de 1 a 36. Bajo cada celda se ve el **valor
vigente** y su **origen**:

| Origen | Significa |
|---|---|
| **Esta entidad** | La entidad guardó ese valor. |
| **Heredado** | Lo guardó una entidad superior. |
| **Valor inicial** | Nadie lo configuró: rige el valor que trae el plugin. |

Una celda vacía hereda; el valor vigente aparece como sugerencia en gris dentro de la celda. Los valores iniciales son
(meses para Bajo / Medio / Alto / Crítico): Financiero 12/6/3/3; Operacional 12/12/6/3; Cumplimiento y Fraude
12/6/3/3; Estratégico, Reputacional, ESG, IA y cualquier otra raíz 12/12/6/6. Un valor fuera de 1 a 36, con decimales o
que no sea un número se rechaza con un mensaje y no se guarda nada. Al guardar, cada cambio queda en el historial de la
entidad.

**Herencia.** Para cada riesgo se busca el valor en este orden: primero la **categoría más cercana** del riesgo (la suya
y después sus categorías superiores hasta la raíz) y, dentro de cada una, la **entidad más cercana** (la del riesgo y
después sus entidades superiores); si no hay ningún valor guardado, el **valor inicial** de la categoría raíz y, para
raíces sin valores propios, el de la fila General. La política que se aplica a un riesgo es siempre la de la cadena de
entidades **del propio riesgo**. La pantalla edita sólo las categorías raíz.

**Días para eventos.** El campo **Días para que un evento adelante una revisión** (1 a 365; 30 si está vacío y nadie
superior lo definió) fija el plazo al que se lleva la próxima revisión cuando se vincula una pérdida o casi pérdida al
riesgo (hoy más esos días, si es más cercano que la fecha actual). Vacío hereda.

**El asistente de tres pasos.** Pensado para configurar la política en pocos minutos:

1. **Paso 1: elegir un punto de partida.** Tres botones que sólo completan la tabla de abajo (no guardan nada hasta que
   se presiona **Guardar**):
   - **Estándar (valores iniciales)**: los valores iniciales de la tabla anterior.
   - **Exigente (la mitad del tiempo)**: la mitad de cada valor inicial, con mínimo de 1 mes (por ejemplo, Financiero
     alto pasa de 3 a 1 mes).
   - **Anual (todo una vez al año)**: 12 meses en todas las celdas.
2. **Paso 2: ajustar los meses entre revisiones.** Editar las celdas que hagan falta y **Guardar**. Al guardar con un
   punto de partida cargado se escriben **todas las celdas** (también las del Estándar), así la política de la entidad
   queda registrada y no cambia si una versión futura del plugin cambia los valores iniciales. Las celdas que se dejan
   vacías heredan.
3. **Paso 3: fechas de revisión más allá de la política.** Con una política guardada, la vista previa indica cuántos
   riesgos activos (no cerrados ni eliminados, de la entidad y de sus subentidades) tienen hoy la próxima revisión más
   lejos de lo que permite la política que les corresponde. Sin política guardada la sección dice que primero hay que
   guardarla. El botón **Adelantar esas fechas** no cambia nada todavía: abre una **confirmación** que informa, antes
   de aplicar (simulación previa), cuántas fechas se adelantarían y cuántos riesgos quedarían como están porque la
   persona no puede actualizarlos. **Confirmar y adelantar** las aplica y **Cancelar** descarta la operación.

Qué hace "Adelantar esas fechas":

- Lleva la fecha de cada riesgo a **hoy más los meses de su política**; nunca alarga una fecha.
- Aplica a cada riesgo la política que le corresponde (la de su propia cadena de entidades) y deja una línea en el
  historial de cada riesgo movido.
- Mueve sólo los riesgos que la persona **puede actualizar**; los demás se omiten y el mensaje final informa cuántos
  fueron ("Fechas de revisión adelantadas: N. Riesgos que quedaron como estaban: M").
- La vista previa cuenta los riesgos que se moverían sin mirar los permisos de quien la pide: si entre ellos hay riesgos
  que esa persona no puede actualizar, la confirmación los informa como omitidos. Los riesgos sin nivel o sin fecha no se tocan.

**Derechos necesarios.** Guardar la política y ejecutar el adelanto exigen el derecho **Categorías, apetito y
tolerancia** (`plugin_erm_config`) con **Actualizar** y acceso a la entidad. Para mover la fecha de un riesgo, además, la
persona debe poder **actualizar ese riesgo**. Quien sólo tiene lectura ve la matriz, pero los campos y botones están
deshabilitados u ocultos (el botón **Adelantar esas fechas** no se muestra).

**Aviso de calidad y lista de arranque.** Una vez que la entidad (o una superior) guardó una política, los riesgos con
la revisión más lejos de lo permitido reciben la sugerencia "fecha de revisión más allá de la política"; antes no hay
regla y por lo tanto no hay aviso. Además, el tablero suma a la tarjeta **Primeros pasos** el paso **Definir la política
de revisión: cada cuánto se revisa cada tipo de riesgo**, que lleva a esta pestaña y se marca como hecho cuando hay al
menos una celda guardada en la entidad o en una superior. El resultado se mide en la tarjeta **Revisiones al día** del
tablero.

**Al actualizar el plugin** no se modifica ninguna fecha de revisión existente: los cambios automáticos sólo adelantan
y dejan una línea en el historial del riesgo.

### 4.2 Plazos de riesgos desatendidos (2.9.0)

La sección **Plazos de riesgos desatendidos** de la misma pestaña define cuántos días puede estar un riesgo sin atención
antes de considerarse desatendido y de que salga el primer aviso. Qué significa "desatendido" para quienes usan la
herramienta está en la [sección 5.2 del manual](user-manual.md#52-riesgos-desatendidos); cómo salen los avisos, en la
[sección 5.1 de esta guía](#51-escalamiento-de-riesgos-desatendidos-290).

**La matriz.** Tiene el mismo formato que la política de revisión: una fila por cada **categoría raíz** más la fila
**General (categorías sin valor propio)**, y una columna por nivel (Bajo, Medio, Alto, Crítico). Cada celda es una
cantidad de **días**, un entero de **1 a 365**. Debajo de cada celda se ve el valor efectivo y su origen (Esta entidad,
Heredado, Valor inicial); una celda vacía hereda. Los valores iniciales son iguales para todas las categorías:
**Crítico 7, Alto 15, Medio 45 y Bajo 90** días.

**Qué plazo rige para un riesgo.** El nivel que se usa es el residual; si falta, el inherente; si faltan los dos, Medio.
El plazo es el primer valor que se encuentra, en este orden: la celda de la categoría raíz del riesgo en la entidad del
riesgo y después en sus entidades superiores; la fila General en la entidad y después en las superiores; el valor
inicial. Hay una sola matriz para todos los motivos (detenido en su estado, revisión vencida, acción vencida, sin
tratamiento): cada motivo se mide contra el mismo plazo. El aviso del nivel 2 corresponde al **doble** del plazo y el del
nivel 3 al **triple** (múltiplos fijos), siempre contados desde el día en que empezó el motivo, no desde el aviso
anterior.

**Derechos.** Los mismos que la política de revisión: **Categorías, apetito y tolerancia** (`plugin_erm_config`) con
**Actualizar** y acceso a la entidad; con sólo lectura, los campos están deshabilitados. Un valor que no sea un entero de
1 a 365 se rechaza con un mensaje y no se guarda nada; cada cambio queda en el historial de la entidad. No se guarda
nada por riesgo, así que el cambio rige de inmediato: acortar un plazo puede volver desatendidos a algunos riesgos, o
subirles el nivel, la próxima vez que se muestre la lista o corra la acción automática.

**Vista previa.** Quien tiene Actualizar en ese mismo derecho ve además, debajo de la lista de la pantalla **Riesgos
desatendidos**, los avisos que enviaría la próxima ejecución (hasta 50; desde la pantalla no se envía nada). Sirve para
comprobar el efecto de un cambio antes de activar las notificaciones.

### 4.3 Catálogo de normas (2.10.0)

El catálogo y lo que significa para quienes lo usan están en la [sección 5.3 del manual](user-manual.md#53-catálogo-de-normas-2100).
Quien administra decide qué normas aplican a cada entidad y puede agregar las propias de la organización.

**Derechos.** Ningún derecho nuevo. Quien administra necesita **Categorías, apetito y tolerancia** (`plugin_erm_config`)
con **Actualizar** y acceso a la entidad (el mismo derecho que la política de revisión y los plazos de riesgos
desatendidos); con sólo lectura los campos se muestran deshabilitados y no aparece Guardar. Quien puede leer riesgos ve
la pantalla Normas; vincular un riesgo con áreas requiere el derecho de actualizar ese riesgo. No hace falta cambiar
ningún perfil después de actualizar.

**Activar normas.** En **Administración > Entidades > (tu entidad) > pestaña "Riesgos corporativos (ERM)" > Normas del
catálogo**, cada norma tiene tres opciones: **Heredar**, **Activada** y **Desactivada**, y la pantalla muestra qué rige y
de dónde viene (inactiva por defecto, definida en esta entidad, heredada de la entidad padre).
- Gana la elección explícita de la entidad más cercana, así que una **subentidad puede desactivar** una norma que activó
  su padre (y al revés). Sin ninguna elección, una norma está **inactiva**.
- ISO/IEC 27001 se puede activar para mostrar la tarjeta "Gestionada en GRC Manager": no tiene áreas propias y, si el usuario tiene cifras de GRC,
  agrega una tabla por tema del Anexo A.
- Cada cambio queda en el historial de la entidad.
- Desactivar una norma no borra nada: los vínculos de los riesgos se conservan (y se muestran como inactivos), y la norma
  deja de aparecer en la pantalla de cobertura y en los selectores.

**Normas propias.** En la misma pestaña, sección **Normas propias**:
- **Clave**: de 2 a 53 caracteres, letras minúsculas, dígitos, `_` o `-`; ERM agrega el prefijo `custom:`. No se puede
  cambiar después y es **única en todo el árbol de entidades** (no la usa un ancestro ni una subentidad). **Nombre**
  (obligatorio, hasta 255 caracteres) y comentario.
- **Áreas**: hasta 40, cada una con clave (misma regla, única dentro de la norma), nombre, un **resumen de hasta 280
  caracteres** y **categorías sugeridas** opcionales (las categorías de la biblioteca de riesgos cuyos riesgos suelen
  pertenecer a esa área). El formulario ofrece tres filas en blanco; dejá vacías las que no uses. **La clave de un área existente
  se muestra como texto y no se puede cambiar. Un área con riesgos vinculados no se puede quitar ni renombrar: el guardado se
  rechaza con un mensaje que nombra el área y la cantidad de riesgos vinculados; desvinculá primero esos riesgos.**
- **También para subentidades**: una norma definida en una entidad la ven esa entidad y, si lo tildás, sus subentidades,
  que pueden activarla o no. En una subentidad se muestra como "definida en la entidad ...; sólo se puede cambiar allí".
- Todo se valida antes de guardar y no se guarda nada si algo está mal: cada error dice qué clave o campo.
- **Eliminar** pide una confirmación y **borra** la norma, sus áreas, sus activaciones y los vínculos de los riesgos con
  sus áreas (en la entidad y las subentidades que alcanzaba). No se puede deshacer.
- Escribí con tus propias palabras: el contenido que trae el plugin también es de redacción propia y nadie debería pegar
  aquí el texto de una norma. Lo que escribas se guarda en tu base de datos.

**Actualización.** La actualización del plugin crea cuatro tablas (`glpi_plugin_erm_standards`,
`glpi_plugin_erm_standardareas`, `glpi_plugin_erm_standardsactive`, `glpi_plugin_erm_risks_standardareas`; el contenido
que trae el plugin está en sus archivos, no en la base) y las elimina al desinstalar. No se modifica ni se borra nada
existente y **todas las normas empiezan inactivas**, así que no aparece nada nuevo hasta que actives alguna. Purgar un
riesgo elimina sus vínculos.

**Idiomas.** El contenido que trae el plugin existe en español, inglés y portugués de Brasil y sigue el idioma de cada
usuario; las normas propias se muestran como las escribiste.

## 5. Notificaciones por correo

La instalación crea cinco notificaciones del tipo **Riesgo corporativo** (Configuración → Notificaciones →
Notificaciones), con su plantilla, y las acciones automáticas **ermalerts** y **ermescalate** (Configuración → Acciones automáticas,
diaria entre las 6 y las 8):

| Notificación | Cuándo | Destinatarios por defecto |
|---|---|---|
| Alertas de riesgos corporativos | Resumen diario por riesgo (ermalerts) | Dueño del riesgo, responsables de las acciones y de los KRI alertados |
| Se te asignó un riesgo corporativo | Al crear el riesgo o cambiar el dueño | Dueño del riesgo |
| Se te asignó una acción de tratamiento | Al crear la acción o cambiar el responsable | Responsable de la acción |
| Se cumplió una acción de tratamiento de tu riesgo | Al marcar una acción como Realizada (si es la última, informa si el riesgo alcanzó el objetivo) | Dueño del riesgo |
| Un riesgo corporativo no está siendo tratado (escalamiento) | Diaria (ermescalate), por cada motivo que sigue vencido; ver 5.1 | Personas del nivel de escalamiento: dueño, grupo o supervisor, Comité. **Se crea inactiva** |

También está disponible el destinatario "Área responsable del riesgo". Los textos se crean en el idioma de quien
instala; se pueden editar en las plantillas. La misma alerta se repite como máximo una vez por semana
(tabla `glpi_plugin_erm_alerts`).

Para que se envíen:

1. **Configuración → Notificaciones**: activar el seguimiento por notificaciones y por correo, y configurar el
   servidor SMTP (pestaña Configuración de correo electrónico).
2. **Configuración → General → URL de la aplicación**: la dirección real de GLPI (se usa en los enlaces del
   correo).
3. El cron de GLPI debe estar activo (`php bin/console glpi:cron` cada minuto), porque ermalerts y ermescalate corren en modo
   externo.

### 5.1 Escalamiento de riesgos desatendidos (2.9.0)

La acción automática **ermescalate** (Configuración → Acciones automáticas, diaria entre las 6 y las 8, modo externo)
busca todos los días, en todas las entidades, los riesgos desatendidos (ver la
[sección 5.2 del manual](user-manual.md#52-riesgos-desatendidos)) y envía los avisos que corresponden. ERM sólo detecta
y avisa: nunca cambia el estado de un riesgo ni acepta nada.

**Paso del administrador: la notificación se crea INACTIVA y hay que activarla.** Mientras esté inactiva no sale ningún
correo sobre riesgos desatendidos. El motivo es que la antigüedad de un riesgo se cuenta desde el día en que empezó su
motivo, así que en una instalación con atraso la primera ejecución después de activarla puede avisar de **todo el
atraso de una vez**, cada riesgo en el nivel que ya alcanzó (incluido el Comité en el nivel 3). Activala a conciencia:

1. Revisá la pantalla **Riesgos desatendidos** (es la misma lista que usa la ejecución) y la vista previa **Avisos que
   enviaría la próxima ejecución**, o simulá por la API (`POST /ERM/Risk/Neglected/Escalate`, que es una simulación
   salvo que envíes `dry_run=false`). Ajustá los plazos si quedan demasiado cortos (sección 4.2).
2. Comprobá que las notificaciones de GLPI y el correo estén activados y configurados (sección 5, pasos 1 a 3).
3. **Configuración → Notificaciones → Notificaciones**: abrí **Un riesgo corporativo no está siendo tratado
   (escalamiento)** y ponela en **Activa**. Una actualización del plugin nunca toca una notificación existente, esté
   activa o no.

Mientras la notificación esté inactiva, o las notificaciones de GLPI desactivadas, **no se envía nada ni se registra nada
como enviado**: los avisos salen cuando las activás, en el nivel que cada riesgo haya alcanzado para entonces.

| Nivel | Corresponde a | Quién lo recibe |
|---|---|---|
| 1 | El plazo | El dueño del riesgo |
| 2 | El doble del plazo | El dueño más los integrantes del grupo responsable del riesgo; sin grupo, el supervisor del dueño (el campo *Supervisor* del usuario de GLPI); sin ninguno de los dos, el Comité |
| 3 | El triple del plazo | El Comité |

- El **Comité** son los usuarios activos que tienen el derecho **Aceptar riesgos** (`plugin_erm_accept`) en la entidad
  del riesgo o, de forma recursiva, en una entidad superior, a través de un perfil que **no** es de Super-Admin;
  los perfiles Super-Admin nunca se usan como alternativa. ERM no marca las cuentas de servicio ni de IA: la
  garantía es que a esas cuentas nunca se les otorga el derecho de aceptar (guía de la API, sección 2), por lo que nunca
  forman parte del Comité.
- **Nadie recibe un aviso de un riesgo que no puede ver.** Cada posible destinatario se verifica con sus propios derechos
  y entidades (un usuario deshabilitado o eliminado no lo recibe). Si no queda nadie, un aviso de nivel 1 o 2 va al Comité
  y uno de nivel 3 a quien avisaría el nivel 2; si tampoco hay nadie, no se envía ni se registra nada.
- Hay un aviso por riesgo **y motivo** (un riesgo con dos motivos puede recibir dos). El mismo nivel del mismo motivo
  **no se repite antes de 7 días**, y nunca se envía un nivel menor después de uno mayor dentro del mismo episodio (un
  episodio empieza cuando empieza el motivo; si el motivo desaparece y vuelve, empieza de nuevo). Cuando el motivo
  desaparece, no hay más avisos.
- Cada aviso se genera con la sesión del dueño del riesgo cuando ese usuario puede tenerla, y un fallo con un riesgo no
  detiene a los demás (queda en el registro de ERM).
- Cada aviso enviado se registra en la tabla `glpi_plugin_erm_escalations` (riesgo, nivel, motivo, fecha y
  destinatarios) y deja una línea en el historial del riesgo ("Aviso de escalamiento nivel N enviado: ...").

## 6. Reportes del personal

La interfaz simplificada (autoservicio) muestra la entrada **Complementos → ERM** para reportar riesgos e incidentes.
Cualquier usuario autenticado puede reportar (en su entidad activa) y ver sus propios reportes. Los revisan quienes
tienen el permiso de crear eventos de pérdida o riesgos.

## 7. Integración con GLPI GRC Manager (opcional)

ERM es **independiente**: se instala y funciona sin GRC Manager, con su propio menú **Riesgos corporativos (ERM)**.
Si GRC Manager está activo:

- ERM mantiene su propio menú de primer nivel, separado del de GRC Manager;
- los riesgos corporativos se pueden vincular con riesgos, procesos de negocio, controles, objetivos, obligaciones y
  riesgos de proveedores del SGSI;
- el **mapa integral** y el **informe de Directorio** suman los riesgos del SGSI y de proveedores, sólo lectura y
  sólo para usuarios que tengan el derecho que el propio GRC Manager exige para cada sección (riesgos del SGSI,
  riesgos de proveedores, controles); ERM le consulta a GRC Manager, de modo que si GRC Manager divide sus derechos
  por sección, ERM lo sigue. Quien puede ver sólo algunas secciones ve sólo esas.

ERM lee GRC Manager **sólo por su superficie de integración documentada**: sus clases, sus derechos (`canView()` y
`can(READ)` sobre cada objeto) y sus métodos de lectura documentados; nunca por las tablas. Es de sólo lectura y nunca
escribe en GRC Manager. Los controles de cada riesgo requieren **GRC Manager 2.113.0 o superior**; con una versión anterior
esos controles se ocultan, mientras el mapa integral y los riesgos de GRC Manager siguen funcionando.

- El **titular de los riesgos de proveedores** ya no se muestra en el mapa integral, porque GRC Manager no lo declara
  como campo estable.
- El **aviso por correo de controles fallidos** corre con la sesión del dueño del riesgo corporativo: si el riesgo no
  tiene dueño, o su dueño no tiene acceso a los controles en GRC Manager, no se envía el aviso. El correo sigue
  llevando sólo la cuenta. El aviso depende de que el perfil predeterminado del dueño (el que está activo en esa
  sesión) dé acceso a los controles, en cualquiera de las entidades de sus derechos.
- Los vínculos a procesos de GRC muestran, bajo el nombre, la categoría del proceso y el RTO, RPO y MTPD en horas (un
  valor 0 no se muestra; "Sin definir" si ninguno está definido).

La acción automática **ermkri** (diaria, entre la 1 y las 5) mide los KRI automáticos cuya próxima medición
corresponde, ejecutando su búsqueda guardada con los permisos del dueño de la búsqueda (igual que las alertas de
búsquedas guardadas de GLPI).

La acción automática **ermsnapshot** (diaria, entre las 2 y las 5) toma la foto trimestral del perfil de riesgos
la primera vez que corre en cada trimestre.

## 8. API REST

Desde la 2.6.0 el plugin también publica sus datos y operaciones en la **API de alto nivel** de GLPI (prefijo `/ERM`,
OAuth 2, OpenAPI), con simulación y códigos de error: vea la [guía de la API](api-guide.md). **Aceptar riesgos por
cualquier API de GLPI, la vieja incluida, está bloqueado por defecto**: solo se permite si alguien activa en pantalla
"Permitir aceptar riesgos por API", en la pestaña ERM de la entidad raíz (requiere el derecho de configuración; cada
cambio queda en el historial de la entidad). Además, la API vieja ahora valida el rango de `event_review_days` (1 a 365).

Sobre la API vieja:

Los objetos están disponibles en la API v1 de GLPI con los nombres de clase completos (codificados en la URL):
`GlpiPlugin\Erm\Risk`, `Category`, `Action`, `Indicator`, `IndicatorValue`, `Risk_Item`. La API respeta los mismos
permisos y validaciones que la interfaz, y las reglas de revisión (fecha inicial, adelanto por nivel o por evento)
se aplican igual cuando el cambio llega por la API. Las cuentas de servicio no deben recibir el permiso de aceptar
riesgos: la aceptación es una decisión humana del Comité. Ejemplo:

```
GET /api.php/v1/GlpiPlugin%5CErm%5CRisk?range=0-49
```

## 9. Biblioteca de riesgos y ayuda

Las plantillas del asistente están en `data/risk-library/es.json` (español), `pt.json` (portugués de Brasil) y `en.json` (resto de los idiomas). Cada
plantilla tiene una clave, la clave de su categoría (por ejemplo `operational.technology` o `ai.reliability`), la
decisión de tratamiento sugerida, el nombre, la descripción, las causas, las consecuencias, los controles y los KRI.
Se pueden editar o ampliar para la realidad de la organización (conviene versionar los cambios, porque una
actualización del plugin reemplaza estos archivos).

La ayuda (guías por rol, glosario y preguntas frecuentes) está en `data/help/es.json`, `pt.json` y `en.json`, con el mismo
criterio: se puede adaptar a la organización. Los enlaces de cada tarea usan claves fijas (`dashboard`, `myspace`,
`wizard`, `library`, `risks`, `actions`, `events`, `concern`, `ai`, `consolidated`, `report`, `categories`,
`methodology`).

Las categorías estándar se reconocen por una clave interna, aunque se cambie su nombre. Si una categoría se creó o
renombró antes de la versión 2.2, sus plantillas usan la categoría principal.

## 10. Desinstalación

**Configuración → Complementos → ERM → Desinstalar** (o `php bin/console plugin:uninstall erm`).
**Elimina todas las tablas y datos del plugin** (riesgos, eventos, acciones, indicadores, evaluaciones de IA), sus
notificaciones y acción automática, sus permisos, preferencias de visualización, vínculos de documentos, **notas** e
historial. Hacé un backup antes: reinstalar **no recupera los datos**.

**Lo que se conserva a propósito:** los perfiles de rol «ERM - …» (pueden tener usuarios asignados). Quedan sin permisos
del plugin y, al reinstalar, vuelven a recibir los permisos por defecto de su rol, siempre que no les quede ninguna
fila de permisos del plugin (un perfil cuyos permisos fueron puestos en cero a mano no se modifica). Si no querés
conservarlos, borrá esos perfiles desde **Administración → Perfiles**.

## 11. Idiomas

El plugin está en inglés, español de Argentina (`es_AR`), español de España (`es_ES`) y portugués de Brasil (`pt_BR`); se muestra en el idioma
de cada usuario. Para agregar un idioma, crear un `.po` a partir de `locales/erm.pot` y compilarlo a `.mo`.

## 12. Solución de problemas

| Síntoma | Causa y solución |
|---|---|
| No aparece el menú después de instalar | El menú se guarda en la sesión: cerrar sesión y volver a entrar. |
| Cambios de pantalla no se ven después de actualizar | Ejecutar `php bin/console cache:clear` (plantillas compiladas). |
| "No tenés permiso para realizar esta acción" | Revisar la matriz del perfil y la entidad del usuario; con "Ver propios" sólo se accede a riesgos propios. |
| No llegan los correos | Revisar que las notificaciones y el correo estén activos, el SMTP, la cola (Administración → Cola de notificaciones), que el usuario tenga correo y perfil en la entidad del riesgo, y que el cron de GLPI corra. |
| Un usuario del Comité no puede aceptar | Necesita el permiso "Aceptar riesgos", la decisión debe ser "Aceptar" y no puede ser el dueño del riesgo, integrar su grupo responsable ni ser responsable de una de sus acciones o KRI. |
| Un riesgo aceptado volvió a "Evaluado" | Se cambió algo de lo aceptado (evaluación, impacto económico, tratamiento, dueño o grupo responsable): la aceptación se revoca sola y hay que aceptarlo de nuevo. |
| No puedo guardar la política de revisión ni adelantar las fechas | Hace falta el derecho "Categorías, apetito y tolerancia" con Actualizar y acceso a la entidad. Cada valor debe ser un entero de 1 a 36 (días para eventos: 1 a 365). Los riesgos que no podés actualizar se omiten en el adelanto. |
| No sale ningún correo sobre riesgos desatendidos | La notificación de escalamiento se crea **inactiva**: activala (sección 5.1), junto con las notificaciones de GLPI y el correo. Mientras esté desactivada no se envía ni se registra nada. Comprobá también que la acción automática **ermescalate** esté activa y que los destinatarios puedan ver el riesgo. |
| Un riesgo que esperaba no aparece en Riesgos desatendidos | Aparece sólo cuando un motivo alcanza su plazo; los riesgos cerrados y aceptados nunca cuentan; con "Ver propios" sólo ves los tuyos. Revisá el plazo de su nivel y tipo en su entidad (un riesgo sin nivel residual ni inherente usa el de Medio). |
| No puedo guardar los plazos de riesgos desatendidos | Hace falta el mismo derecho que para la política de revisión: "Categorías, apetito y tolerancia" con Actualizar y acceso a la entidad. Cada valor debe ser un entero de 1 a 365. |
