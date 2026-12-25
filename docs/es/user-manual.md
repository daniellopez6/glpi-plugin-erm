# Manual de usuario - ERM (Gestión de Riesgos Corporativos)

Versión del plugin: 2.10.x · GLPI 12

Este manual explica cómo usar el registro de riesgos corporativos día a día. La instalación y los permisos
están en la [guía de administración](admin-guide.md).

**¿Por dónde empiezo?**

- Si sólo necesitás saber qué te toca: [guías rápidas por rol](quick-guides.md) (una página por rol).
- Si querés ver cómo encaja todo: [caso completo de punta a punta](full-case.md).
- Si tenés una duda puntual: [preguntas frecuentes](#19-preguntas-frecuentes) al final de este manual.
- Dentro de la herramienta: **Riesgos corporativos (ERM) > Ayuda y glosario** (guía por rol, glosario y preguntas frecuentes).

## Ayuda dentro de la herramienta

No hace falta conocer la metodología para empezar:

- Cada campo de la ficha del riesgo tiene un **"?"** con una explicación y un ejemplo. La ayuda del impacto muestra los
  montos de tu empresa para cada nivel.
- Arriba de la ficha y de cada pestaña hay un recuadro **"¿Para qué sirve…?"**: hacé clic para leerlo.
- La ficha muestra **sugerencias para mejorar el riesgo** cuando falta información o algo no es coherente (por
  ejemplo, un residual mayor que el inherente o una decisión de mitigar sin acciones). No bloquean el guardado.
- El tablero cuenta los riesgos **con sugerencias de calidad**; un clic abre la lista.

### Registrar un riesgo paso a paso (asistente)

En el tablero o en "Mi espacio ERM", **Registrar un riesgo paso a paso** abre un asistente con cinco preguntas en
lenguaje simple:

1. ¿Qué podría pasar? (el evento, el área y quién lo gestiona)
2. ¿Por qué podría pasar y qué provocaría? (causas y consecuencias)
3. ¿Qué tan probable y qué tan grave, si nada nos protegiera? (con los montos de tu empresa)
4. ¿Qué nos protege hoy? (controles, si funcionan, y cómo queda el riesgo con ellos)
5. ¿Qué vamos a hacer? (decisión, primera acción y fecha de revisión)

El asistente completa la ficha del riesgo; después se puede ajustar todo en la ficha.

### Primeros pasos y metodología

Quien administra el ERM ve en el tablero la tarjeta **Primeros pasos**: criterios de impacto, apetito, perfiles
asignados, política de revisión, primeros riesgos, evaluaciones, KRI, primera revisión, primera foto y notificaciones. Cada paso se marca
solo cuando los datos lo cumplen, y la tarjeta desaparece al completarse.

**Descargar la metodología (PDF)** (en el tablero, en Informes y en la ayuda) genera el documento de metodología
con la configuración vigente: escalas con los montos de la empresa, matriz, apetito y tolerancia por categoría,
roles, aceptación, seguimiento y criterios de calidad. Sirve como evidencia para auditoría y como material de
capacitación.

**Biblioteca de riesgos**: 25 riesgos típicos de un contact center con clientes financieros y servicios de IA, con
causas, consecuencias, controles e indicadores habituales. **Usar esta plantilla** abre el asistente con los datos
precargados para adaptarlos.

## 1. Conceptos

| Concepto | Qué significa en el plugin |
|---|---|
| **Riesgo corporativo** | Evento incierto que puede afectar los objetivos de la organización (no sólo de TI). |
| **Categoría** | Clasificación jerárquica: Estratégico, Financiero, Operacional, Cumplimiento y legal, Fraude, Reputacional, ESG y climático. Se crea al instalar en el idioma de quien instala y se puede adaptar. |
| **Riesgo inherente** | Nivel del riesgo **sin** considerar los controles existentes. |
| **Riesgo residual** | Nivel del riesgo **después** de los controles existentes. Es el que se compara con el apetito. |
| **Apetito** | Nivel residual máximo que la organización **desea** asumir en una categoría. |
| **Tolerancia** | Nivel residual máximo **admisible**. Superarlo exige acción inmediata. |
| **Evento de pérdida** | Algo que ocurrió: un incidente con pérdida, una **casi pérdida** (ocurrió pero no costó) o una ganancia inesperada. Es la evidencia de que el riesgo se materializa. |
| **Riesgo propio** | Un riesgo del que sos dueño, de tu área, o donde tenés una acción o un indicador asignado. |

## 2. Dónde está

Menú **Riesgos corporativos (ERM)** (el plugin siempre tiene su propio menú de primer nivel, también cuando está instalado GLPI GRC Manager):

- **Riesgos corporativos (ERM)**: tablero.
- **Mi espacio ERM**: mis acciones, mis indicadores y mis riesgos.
- **Riesgos desatendidos**: riesgos que nadie está tratando, del más urgente al menos, con el motivo y el nivel de escalamiento.
- **Normas**: cobertura de los riesgos por las normas que sigue cada entidad (ISO 9001, 37001, 37301, 26000 y las propias), área por área.
- **Mapa integral de riesgos**: riesgos corporativos, de seguridad de la información y de proveedores juntos.
- **Informe de Directorio**: informe en PDF y fotos trimestrales.
- **Registro de riesgos corporativos**: lista y búsqueda.
- **Planes de acción**: todas las acciones de tratamiento.
- **Eventos de pérdida**: base de incidentes con efecto económico, casi pérdidas y ganancias inesperadas.
- **Reportes recibidos**: reportes de riesgos e incidentes enviados por el personal (para el equipo de riesgos).
- **Sistemas de IA**: inventario de sistemas de inteligencia artificial y sus evaluaciones de impacto.
- **Categorías y apetito (ERM)**: taxonomía, apetito y tolerancia.

Lo que ves depende de tu perfil: con "ver propios" sólo aparecen tus riesgos, y un aviso lo indica en el tablero.

## 3. Escalas de evaluación (matriz 5×5)

**Probabilidad**: 1 Rara (< 5% anual) · 2 Improbable (5-25%) · 3 Posible (25-50%) · 4 Probable (50-80%) ·
5 Casi cierta (> 80%).

**Impacto**: 1 Insignificante · 2 Menor · 3 Moderado · 4 Mayor · 5 Catastrófico. Cada organización define los
umbrales económicos de cada nivel en su metodología (por ejemplo, en la declaración de apetito); considerá también el
impacto legal, reputacional y operativo, no sólo el económico. Los importes se cargan en la moneda de la organización.

**Nivel** = probabilidad × impacto: **1-4 Bajo**, **5-9 Medio**, **10-16 Alto**, **20-25 Crítico**.

## 4. Registrar un riesgo

1. **Registro de riesgos corporativos → Agregar**.
2. **Identificación**: nombre del riesgo (redactalo como evento: "Deterioro de la cartera por…"), categoría,
   dueño, área responsable, descripción, **causas** y **consecuencias**. El código se asigna solo con el prefijo de tu empresa (por ejemplo RC-001 o CDV-001).
3. **Evaluación inherente**: probabilidad e impacto sin controles. El nivel se calcula al guardar. Completá la
   velocidad de materialización y el impacto económico mínimo y máximo (acepta `1.500.000,50` o `1500000.5`, en la moneda de la organización).
4. **Controles existentes y riesgo residual**: describí los controles, su eficacia y la tendencia; luego
   probabilidad e impacto residuales. Si GRC Manager está instalado, la ficha muestra el resultado de la última
   prueba de los controles del SGSI vinculados al riesgo (directamente o a través de los riesgos del SGSI
   vinculados): si alguno falló, revisá la eficacia y el residual. Se muestra la **posición frente al apetito** de la categoría.
5. **Riesgo objetivo**: probabilidad e impacto que el plan de tratamiento tiene que alcanzar, y la fecha.
   Normalmente, dentro del apetito de la categoría.
6. **Tratamiento**: elegí la decisión (Mitigar, Transferir, Evitar, Aceptar), el estado, la justificación y las
   fechas de revisión. Si no cargás la fecha de revisión de un riesgo nuevo y ya está evaluado, el sistema la completa
   con la [política de revisión](#91-política-de-revisión).
7. **Guardar**.

![Ficha del riesgo](../screenshots/risk-form.png)

## 5. Plan de tratamiento

Pestaña **Plan de tratamiento** del riesgo. Arriba, la **eficacia del tratamiento**: inherente → residual →
objetivo, el avance del plan (acciones cerradas) y el estado:

| Estado | Significado |
|---|---|
| Objetivo alcanzado | El residual ya está en el nivel objetivo o por debajo. |
| Tratamiento en curso | Quedan acciones abiertas. |
| Plan terminado sin alcanzar el objetivo | Todas las acciones se cerraron pero el residual no bajó: hay que revisar el plan o los controles. |
| Sobre el objetivo sin plan | El residual supera el objetivo y no hay acciones. |


- **Agregar**: descripción, responsable, vencimiento y costo estimado.
- **Actualizar**: cambiá el estado (Planificada, En curso, Realizada, Cancelada). Al marcar "Realizada" se
  completa la fecha si no la indicaste.
- Las acciones vencidas se resaltan en rojo y aparecen en el tablero.
- Un riesgo a **mitigar o transferir no se puede cerrar** sin al menos una acción.
- Cada acción tiene su propia ficha (descripción, responsable, vencimiento, estado, costo, comentarios e
  historial): hacé clic en la descripción.

**Planes de acción** (menú): reúne las acciones de todos los riesgos que podés ver, con el buscador de GLPI
(filtros por responsable, estado, vencimiento, entidad o nivel del riesgo; exportación a Excel/PDF; búsquedas
guardadas). Desde el tablero, "Ver todos los planes de acción" abre las acciones vencidas.

![Planes de acción](../screenshots/action-plans.png)

### 5.1 Trabajo asociado y ejecución verificada

Una acción puede indicar **qué trabajo la lleva a cabo**. En la pestaña **Trabajo asociado** de la acción vinculás
**tickets** y **tareas de proyecto** de GLPI (tareas, no proyectos enteros). Así el estado que declarás se contrasta con
lo que realmente pasó en esos tickets y tareas. En el ticket o la tarea de proyecto aparece la pestaña **Acciones ERM**
con las acciones que lo usan (solo las de riesgos que podés ver). Cada una de estas pantallas, y la tarjeta del tablero, tiene un texto de ayuda breve sobre cómo leerla.

- **Vincular**: hay un selector de tickets y otro de tareas de proyecto, con un comentario opcional. Solo ofrecen lo
  que podés ver, también de otra entidad. No se vinculan plantillas de tarea y el mismo trabajo no se puede vincular
  dos veces a una acción. Hace falta poder actualizar la acción.
- **Quitar un vínculo** no borra el ticket ni la tarea.
- **Crear ticket**: el botón abre una ventana con el título (el nombre de la acción) y la descripción (la de la acción,
  el riesgo y un enlace) para editar. El ticket queda a tu nombre como solicitante, con el responsable de la acción como
  asignado, en la entidad de la acción y **sin fecha de vencimiento** (la define el SLA). Si el responsable no se puede
  asignar, el ticket se crea sin asignado y se avisa. El ticket y el vínculo se crean juntos o no se crea nada. Las
  reglas de negocio de tickets de GLPI se aplican después y pueden, por ejemplo, mover el ticket a otra entidad.
  El botón aparece si podés crear tickets y editar la acción.

**Estado de cada vínculo** (se lee siempre de GLPI, no se guarda):

| Estado | Ticket | Tarea de proyecto |
|---|---|---|
| Sin iniciar | Nuevo o en aprobación | Sin avance ni fecha real de inicio |
| En curso | Asignado, planificado o en espera | Con avance mayor que 0 o con fecha real de inicio |
| Cerrado | Resuelto o cerrado | Avance 100 % o un estado de proyecto "terminado" |
| En la papelera | En la papelera | En la papelera |
| Eliminado de GLPI | Ya no existe | Ya no existe |

La fecha de cierre es la de resolución del ticket (o, si falta, la de cierre) y la fecha real de fin de la tarea. Un
ticket en espera cuenta como en curso y pendiente, con el vencimiento guardado en el ticket.

**Estado de ejecución.** A partir de los vínculos, ERM calcula un estado y lo muestra junto al estado declarado. Se
aplica la primera regla que corresponde (los vínculos en la papelera o eliminados no cuentan como trabajo pendiente ni
como evidencia):

| Estado | Cuándo |
|---|---|
| Sin evidencia | No hay vínculos válidos |
| Realizada | Todo el trabajo válido está cerrado |
| Demorada | Hay trabajo pendiente y venció la fecha de la acción o el vencimiento propio de algún pendiente |
| En curso | Hay trabajo iniciado o cerrado, y no se dan los casos anteriores |
| Planificada | Hay trabajo vinculado, nada iniciado y nada vencido |

**El estado calculado es solo informativo: nunca cambia el estado declarado de la acción**, no deja historial ni entra
en la eficacia del tratamiento. Se calcula para cualquier estado declarado, incluso "Cancelada" (esas acciones no
cuentan en los indicadores ni en las discrepancias). Si se reabre un ticket, la acción deja de estar "Realizada" sola.

**Avisos.** Junto al estado aparecen, en este orden, los que correspondan:

| Aviso | Cuándo |
|---|---|
| Declarada como realizada, pero el trabajo vinculado sigue abierto | Estado declarado "Realizada" y hay trabajo válido sin cerrar |
| Todo el trabajo vinculado está cerrado, pero la acción no está marcada como realizada | Calculada "Realizada" y declarada "Planificada" o "En curso" |
| Vencida y sin trabajo vinculado | La acción no está realizada ni cancelada, venció y no tiene trabajo |
| Parte del trabajo vinculado fue eliminado o está en la papelera | Algún vínculo en la papelera o eliminado (informativo) |
| Parte del trabajo se cerró sin una fecha registrada | Calculada "Realizada" y algún cierre sin fecha |

Los tres primeros son **discrepancias** entre lo declarado y lo real.

**A tiempo.** Para las acciones calculadas "Realizada" se compara la fecha de cierre más tardía del trabajo con el
vencimiento de la acción: "A tiempo" o "Con retraso". No hay resultado si la acción no tiene vencimiento o si algún
cierre no tiene fecha. Es independiente de la fecha de realización que se declaró.

Qué conviene tener presente:

- **El cierre prueba que el trabajo terminó, no su calidad.** GLPI no tiene un estado "cancelado": un ticket cerrado por
  "no corresponde" cuenta como cerrado.
- **El aviso de acción vencida no cambia**: sigue saliendo (resumen diario, tablero) mientras el estado declarado no sea
  "Realizada" ni "Cancelada", aunque todo el trabajo esté cerrado. Es lo que lleva a actualizar la acción.
- **Quién ve qué**: el estado calculado y los contadores se calculan con todos los datos reales y los ve cualquiera que
  vea la acción. El tipo, el título, el estado y el vencimiento de cada vínculo se muestran solo si podés ver ese ticket
  o tarea; del resto solo aparece la cantidad ("N elementos asociados que no podés ver").
- **Historial**: la acción registra "Trabajo asociado: Ticket #123 vinculado", "desvinculado", "creado desde la acción" o
  "eliminado de GLPI", con el tipo y el número, nunca el título. Si un ticket o una tarea se purga en GLPI, el vínculo
  se borra solo y queda esa línea de historial.
- También se ve la ejecución en la columna **Ejecución** del plan de tratamiento y de la lista de acciones, en el resumen
  del plan (cantidad de discrepancias) y en **Mi espacio ERM**.

### 5.2 Riesgos desatendidos (2.9.0)

Un riesgo está **desatendido** cuando sus responsables no lo están tratando: lleva demasiado tiempo en el mismo estado, su
revisión o sus acciones de tratamiento están vencidas, o tiene un impacto alto y ninguna acción para tratarlo. ERM no
cambia nada del riesgo ni decide por nadie: **muestra** esos riesgos, del más urgente al menos, y **avisa** a los
responsables por niveles.

Dónde: menú **Riesgos corporativos (ERM) > Riesgos desatendidos**. Hace falta permiso para ver riesgos; con "ver propios"
sólo aparecen los tuyos.

**Los cuatro motivos.** Un riesgo puede tener varios a la vez. Los riesgos cerrados y los aceptados nunca cuentan.

| Motivo | Cuándo se da | Los días se cuentan desde |
|---|---|---|
| Detenido en su estado actual | El riesgo está abierto (Identificado, Evaluado o En tratamiento) y su estado no cambió | El último cambio de estado en su historial; si no hay ninguno, la fecha de creación |
| Revisión vencida | Pasó la fecha de la próxima revisión | Esa fecha |
| Acción de tratamiento vencida o sin responsable | Una acción que no está hecha ni cancelada pasó su fecha de vencimiento, o no tiene responsable | La fecha de vencimiento más antigua entre las vencidas; para una acción sin responsable que no está vencida, la fecha de creación del riesgo |
| Impacto alto sin acción de tratamiento | El riesgo es Alto o Crítico, está en estado **Evaluado** y no tiene ninguna acción | El día en que entró al estado Evaluado |

**Plazo y niveles.** Cada riesgo tiene un plazo en días que depende de su **nivel** (el residual; si falta, el inherente;
si faltan los dos, Medio) y de su **tipo** (la categoría raíz). Los valores iniciales son Crítico 7, Alto 15, Medio 45 y
Bajo 90 días, y el administrador puede cambiarlos en cada entidad (guía de administración, 4.2). Un riesgo aparece en la
lista cuando los días de alguno de sus motivos alcanzan el plazo, y el **nivel de escalamiento** es el más alto que
alcanzó alguno de sus motivos, contando desde el día en que ese motivo empezó:

| Nivel | Se alcanza a | A quién se avisa |
|---|---|---|
| 1 | El plazo | Al dueño del riesgo |
| 2 | El doble del plazo | Al grupo responsable o, si no hay, al supervisor del dueño (también se avisa al dueño) |
| 3 | El triple del plazo | Al Comité (los usuarios que pueden aceptar riesgos) |

Si el dueño no tiene supervisor y el riesgo no tiene grupo, el aviso va directo al Comité.

**La pantalla.** Se filtra por entidad, nivel y motivo. Cada fila es un riesgo, del más urgente al menos (la urgencia
crece con el nivel del riesgo y con las veces que superó su plazo). Las columnas son: **Riesgo** (enlace al formulario),
**Entidad**, **Nivel**, **Por qué está desatendido** (cada motivo con sus días; si pasás el cursor sobre los días ves la
fecha en que empezó; debajo, el plazo del riesgo), **Escalamiento** (1/3, 2/3 o 3/3 con su texto) y **Dueño** ("Sin
responsable" si no tiene). Quien tiene el derecho "Categorías, apetito y tolerancia" ve además los avisos que enviaría la
próxima ejecución. Desde esta pantalla no se envía nada.

**Avisos.** Una vez por día ERM envía los avisos que corresponden, pero sólo si el administrador activó las
notificaciones (guía de administración, 5.1). El mismo aviso no se repite antes de 7 días, y si el motivo desaparece no
hay más. Sólo recibís avisos de riesgos que podés ver, y cada uno queda en el historial del riesgo.

**Qué hacer.** Tratar la causa: cambiar el estado cuando realmente cambió, registrar la revisión, darle a cada acción un
responsable y una fecha de vencimiento, agregar una acción a un riesgo Alto o Crítico que no tiene ninguna. Cuando el
motivo desaparece, el riesgo sale de la lista.

### 5.3 Catálogo de normas (2.10.0)

El catálogo de normas responde una pregunta que aparece antes de cada auditoría: **de cada norma que aplica a mi
organización, ¿qué áreas están cubiertas por riesgos tratados y cuáles quedan al descubierto?** No certifica nada ni
puntúa el cumplimiento: muestra cómo los riesgos del registro cubren los temas de cada norma.

**Qué trae.** ISO 9001 (calidad), ISO 37001 (antisoborno), ISO 37301 (cumplimiento) e ISO 26000 (responsabilidad
social). Cada una tiene de 10 a 11 **áreas**, nombradas por tema en palabras simples ("Confiabilidad de los proveedores",
"Conflictos de intereses"), cada una con un resumen breve de redacción propia. ERM **no guarda texto de ninguna norma**:
de cada una sólo se cita su número y su título público. **El contenido es un borrador a validar por quien conozca la
norma, y una guía que no reemplaza a la norma**; la pantalla lo avisa. ISO/IEC 27001 aparece como una tarjeta **Gestionada
en GRC Manager**: sus controles y evidencias están allí y ERM no define áreas para ella. Quien administra puede agregar
normas propias (por ejemplo una de seguridad laboral): guía de administración, 4.3.

**Las normas empiezan inactivas.** No se ve nada hasta que quien administra activa las normas que aplican a la entidad.

**Dónde.**
- Pantalla: menú **Riesgos corporativos (ERM) > Normas**. Hace falta permiso para ver riesgos. Una tarjeta por cada
  norma activa, con la cantidad de áreas en cada estado y una tabla con, por cada área, su nombre y resumen, su estado
  (texto e ícono, nunca sólo color), los riesgos vinculados (con enlace a la ficha) y cuántos están tratados, sin tratar
  o pendientes. El filtro **Entidad** muestra la entidad y sus hijas (sólo las que podés ver).
- Pestaña **Normas** de cada riesgo: las áreas a las que el riesgo está vinculado.

**Vincular un riesgo con áreas (pestaña Normas del riesgo).**
- **Áreas vinculadas**: norma y área, con un botón para quitar el vínculo. Cambiar vínculos requiere el derecho de
  actualizar el riesgo; sin él la pestaña es de sólo lectura.
- **Áreas sugeridas**: ERM propone las áreas de las normas activas que suelen relacionarse con la categoría del riesgo
  (o con su categoría padre). **Una sugerencia es sólo una propuesta: no se vincula nada hasta que la confirmes con
  Confirmar.** "Descartar por ahora" no vincula ni guarda nada: la sugerencia vuelve a aparecer la próxima vez. Una
  categoría sin clave interna (renombrada o propia) no da sugerencias.
- **Vincular otra área**: elegí cualquier área de las normas activas de la entidad del riesgo.
- Si después se desactiva la norma, los vínculos **se conservan** y se muestran como "norma no activa para esta
  entidad"; un área que salió del catálogo se muestra como "área que ya no está en el catálogo". No cuentan en la
  pantalla de cobertura.

**Cómo se calculan los estados.** Sólo se cuentan o listan los riesgos que **podés leer**. Cada riesgo vinculado está:

| Estado del riesgo | Cuándo |
|---|---|
| Tratado | Cerrado; o Aceptado con aceptación vigente (vigente o por vencer); o En tratamiento con al menos una acción (las canceladas no cuentan) |
| Sin tratar | En tratamiento sin acciones; o Aceptado con la aceptación vencida o sin fecha de aceptación; o Identificado o Evaluado con nivel Alto o Crítico |
| Pendiente | Identificado o Evaluado con nivel Bajo o Medio (o sin nivel), y cualquier otro estado: todavía no es ni una cosa ni la otra |

El nivel que se usa es el residual; si falta, el inherente. Cada **área** queda así:

| Estado del área | Cuándo |
|---|---|
| Al descubierto | No tiene ningún riesgo legible vinculado |
| En riesgo | Al menos un riesgo vinculado está sin tratar |
| Cubierta | Tiene riesgos vinculados y ninguno está sin tratar (los pendientes no ponen el área en riesgo) |

Un área sin riesgos está "al descubierto", que no es lo mismo que en riesgo: significa que nadie se preguntó todavía si
ese tema aplica. Usá la lista de áreas al descubierto para preparar una auditoría.

**La tarjeta Gestionada en GRC Manager.** Para ISO/IEC 27001 la tarjeta no tiene áreas propias: dice que la norma se
gestiona en GRC Manager y, si tenés cifras de GRC disponibles, agrega una tabla por tema del Anexo A (A.5 a A.8) con los
controles en Cubierta completa, Cubierta parcial y Sin cubrir, y una línea con los **Otros controles** (los de código
fuera de A.5 a A.8; cuentan en el total pero en ningún tema). Enlaza a GRC Manager sólo si GRC Manager está activo y
podés ver sus riesgos.

**Mapa de cobertura por norma (2.11.0).** Además del detalle por área, el tablero principal tiene un bloque
**Cobertura por norma** (con un enlace a la pantalla Normas): una barra por norma activa con cuántas áreas o controles
están **Cubierta completa**, **Cubierta parcial** o **Sin cubrir**. Las reglas son estas:

| Base | Completa | Parcial | Sin cubrir |
|---|---|---|---|
| ISO 27001, por pruebas de efectividad (GRC Manager), por control | La última prueba de efectividad del control fue efectiva | Tiene pruebas pero la última fue parcial o no efectiva | No tiene ninguna prueba |
| Normas del catálogo, por área vinculada a riesgos | Tiene riesgos vinculados y ninguno está sin tratar | Algún riesgo vinculado está sin tratar | No tiene riesgos vinculados |

**GRC Manager es la fuente de verdad para ISO 27001 y ERM no compite con él.** Las cifras de 27001 se leen de GRC
Manager cuando está activo y el usuario puede leerlo; se muestran por tema del Anexo A (A.5 organizacionales, A.6
personas, A.7 físicos, A.8 tecnológicos) en la pantalla Normas y en el tablero. Sin GRC Manager (o sin permiso para
leerlo) la fila de 27001 no aparece en el tablero ni en la API y ERM muestra sólo sus propias normas; la pantalla Normas
conserva la tarjeta "Gestionada en GRC Manager" sin cifras. ERM no escribe nada en GRC.

**Indicador de evidencia (2.12.0).** En la pantalla Normas, cada área que ya está **Cubierta** muestra además si esa
cobertura se puede demostrar ante quien audita:

- **Demostrable**: todos los riesgos tratados del área tienen respaldo. Un riesgo cerrado, o aceptado con una
  aceptación vigente, cuenta como respaldado (el cierre o la aceptación con fecha ya es el registro). Un riesgo en
  tratamiento solo tiene respaldo si tiene una **revisión registrada cuya próxima fecha no pasó** (una próxima fecha
  completada automáticamente en un riesgo que nunca se revisó no cuenta) y **trabajo registrado**: al menos una acción
  no cancelada con un ticket o una tarea de proyecto vinculados, iniciados o cerrados (un ticket sin iniciar, o
  eliminado, no cuenta).
- **Sin respaldo**: al menos un riesgo tratado no lo tiene. Debajo de ese riesgo la pantalla indica qué falta:
  **Falta revisión** o **Falta trabajo registrado**. Un área cubierta solo por riesgos todavía pendientes (ninguno
  tratado) también queda Sin respaldo, porque no hay nada que demostrar.

Las áreas parciales o sin cubrir no muestran indicador. La línea sobre la tabla suma las áreas demostrables y las
que no tienen respaldo. El indicador **no cambia** los estados de cobertura ni las cifras de 2.11.0, **no es una medida
de cumplimiento**, y ISO 27001 (gestionada en GRC Manager) no muestra nada nuevo.

**Límites que conviene conocer.**
- "Por pruebas de efectividad" **no es una medida de cumplimiento ni de implementación**: dice qué controles tienen una
  prueba y cómo salió la última, nada más.
- GRC Manager no documenta la aplicabilidad ni la implementación de un control: un control que no aplica y no tiene
  pruebas cuenta como **Sin cubrir**.
- Las pruebas **todavía no vencen**: una prueba efectiva de hace años sigue contando como cubierta completa.
- Las cifras de controles de 27001 (completa, parcial, ninguna y total) son **globales a la instalación de GRC Manager,
  no por entidad de ERM** (los controles no tienen entidad). Los **vínculos con riesgos** de cada tema son los riesgos de
  GRC que ves en las entidades activas de tu sesión y con tu derecho sobre Riesgos de GRC. El filtro Entidad no cambia
  ninguna de las dos cosas: sólo afecta a las normas del catálogo.
- "Vínculos con riesgos" cuenta vínculos control-riesgo: un riesgo vinculado a dos controles de un tema cuenta dos veces.
- Los controles cuyo código está fuera de A.5 a A.8 cuentan en el total pero en ningún tema; la pantalla los muestra como
  **Otros controles**.

## 6. Indicadores clave de riesgo (KRI)

Pestaña **Indicadores (KRI)**:

1. **Nuevo indicador**: nombre, unidad, sentido ("mayor es peor" o "menor es peor"), umbral de alerta, umbral
   crítico y frecuencia.
2. **Registrar valor**: fecha, valor y comentario. El gráfico muestra las últimas 12 mediciones en verde
   (normal), naranja (alerta) o rojo (crítico).

Los KRI en alerta o críticos aparecen en el tablero.

**KRI automáticos**: al crear el indicador, elegí la fuente "Búsqueda guardada de GLPI" y una búsqueda guardada
propia (por ejemplo, incidentes abiertos de una categoría); quien administra la configuración del ERM puede usar
cualquier búsqueda visible. El valor es la cantidad de resultados: se mide solo según la
frecuencia (acción automática ermkri) o con **Medir ahora**.

![Indicadores](../screenshots/kri.png)

## 7. Aceptación formal de un riesgo

Aceptar un riesgo es una decisión de la Dirección o del Comité de riesgos:

1. El dueño propone la decisión **Aceptar** con su justificación.
2. Un usuario con el permiso **Aceptar riesgos** abre el riesgo, deja la decisión "Aceptar", cambia el
   estado a **Aceptado** y guarda.
3. El sistema registra automáticamente **quién y cuándo** aceptó.

**Validez**: la aceptación vale hasta la fecha "Aceptación válida hasta" (12 meses por defecto, la fija el Comité).
30 días antes el dueño recibe un aviso y el tablero la muestra en "Aceptaciones a renovar". Para renovarla, el Comité
extiende la fecha: queda registrada como una nueva aceptación.

Reglas:

- **Segregación de funciones**: no puede aceptar el riesgo nadie que esté vinculado a él: ni el **dueño**, ni quienes
  integran el **grupo responsable**, ni los **responsables de sus acciones o de sus KRI**. Se controla con los valores
  que quedan después de guardar, así que entregar el riesgo a otra persona en la misma operación no habilita a quien
  acepta. La lista de quienes pueden aceptar ya excluye a esas personas.
- Sin el permiso, la opción "Aceptado" no aparece; revocar una aceptación también requiere el permiso.
- El Comité sólo puede modificar la decisión, el estado, la justificación y las fechas de revisión: la evaluación
  queda bloqueada.
- **La aceptación se revoca sola cuando cambia lo aceptado.** Si después de aceptado cambia la evaluación (inherente,
  residual u objetivo), el impacto económico, la decisión de tratamiento, el dueño o el grupo responsable, el riesgo
  vuelve a "Evaluado", se borran quién, cuándo y la vigencia de la aceptación, y el Comité debe aceptarlo de nuevo.
  El sistema avisa en pantalla cuando eso ocurre. Cambiar la fecha de revisión o la justificación no la revoca.

## 8. Vincular con otros elementos

Pestaña **Elementos relacionados**: elegí el tipo (riesgo o proceso del SGSI, control, obligación, proveedor,
contrato, aplicación, equipo, proyecto, grupo, cambio) y el elemento. Desde esos objetos, la pestaña
**Riesgos corporativos** muestra el camino inverso. Ejemplo: el riesgo de ciberataque corporativo vinculado a los
riesgos de ransomware y phishing del SGSI.

Cuando el elemento es un proceso de negocio de GRC Manager que podés ver, la pestaña muestra bajo el nombre la
categoría y el RTO, RPO y MTPD en horas (los que valen 0 se omiten; "Sin definir" si ninguno está definido). ERM sólo
los lee; se mantienen en GRC Manager.

## 9. Revisiones del riesgo

Pestaña **Revisiones**: cada revisión periódica (taller, comité) queda registrada como evidencia.

1. Si la evaluación cambió, actualizala primero en la pestaña principal.
2. En **Revisiones**, completá fecha, **conclusión** (evaluación confirmada, actualizada, escalada al Comité o
   propuesta para cierre), **participantes**, comentarios y la **próxima revisión**. El campo viene propuesto con la
   [política de revisión](#91-política-de-revisión) y debajo muestra [por qué esa fecha](#93-por-qué-esta-fecha).
3. **Registrar revisión**: se guarda una foto de la evaluación de ese momento (inherente, residual, objetivo, estado
   y decisión). Las revisiones no se pueden modificar. La fecha de última y próxima revisión del riesgo se actualizan.

Si dejás vacía la próxima revisión, el sistema usa la que da la política, contada desde la fecha de la revisión que
registraste. Si el riesgo todavía no tiene nivel (no está evaluado), no hay política que aplicar y se propone una fecha
a 12 meses.

El gráfico **Evolución del riesgo** muestra cómo cambiaron el inherente, el residual y el objetivo en cada revisión.

### 9.1 Política de revisión

La **política de revisión** define **cada cuánto se revisa un riesgo** según su **nivel** actual (el residual; si no
tiene residual, el inherente) y su **tipo** (la categoría raíz: Financiero, Operacional, etc.). Se expresa en **meses
entre revisiones** (de 1 a 36). La define quien administra el ERM en cada entidad (ver la
[guía de administración](admin-guide.md#41-política-de-revisión)); mientras nadie la configure, rigen los **valores
iniciales** que trae el plugin (meses entre revisiones):

| Tipo de riesgo | Bajo | Medio | Alto | Crítico |
|---|---|---|---|---|
| Financiero | 12 | 6 | 3 | 3 |
| Operacional | 12 | 12 | 6 | 3 |
| Cumplimiento y Fraude | 12 | 6 | 3 | 3 |
| Estratégico, Reputacional, ESG, IA y cualquier otra categoría | 12 | 12 | 6 | 6 |

Un riesgo alto financiero se revisa entonces cada 3 meses y uno bajo, una vez al año. Una entidad puede cambiar estos
valores y sus subentidades los heredan.

**Cuándo se calcula la fecha de la próxima revisión:**

- **Riesgo nuevo sin fecha de revisión**: el sistema le pone hoy más los meses de la política, siempre que el riesgo
  ya tenga nivel. Si todavía no está evaluado, queda sin fecha y la ficha sigue mostrando la sugerencia de calidad
  hasta que se evalúe; al evaluarlo, la fecha se completa sola con la política.
- **Al registrar una revisión**: la próxima revisión se propone con la política, contada desde la fecha de esa
  revisión. Podés cambiarla; si la dejás vacía se usa la de la política.

Al actualizar el plugin **no se modifica ninguna fecha ya cargada**.

### 9.2 Disparadores que adelantan la fecha

Además, el sistema **adelanta** la próxima revisión cuando ocurre algo relevante, sin que nadie tenga que acordarse:

| Qué pasa | Qué hace el sistema |
|---|---|
| **El nivel del riesgo empeora** (por ejemplo, de Medio a Alto) | La próxima revisión pasa a ser la más cercana entre la fecha actual y hoy más los meses del **nuevo** nivel. |
| **Se vincula un evento de pérdida o una casi pérdida** al riesgo | La próxima revisión pasa a ser la más cercana entre la fecha actual y hoy más los **días para eventos** de la entidad (30 por defecto). |
| **Se crea un riesgo sin fecha** | Recibe la fecha de la política (ver 9.1). |

Reglas que conviene conocer:

- **Sólo se adelanta, nunca se atrasa.** Si la fecha que ya tiene el riesgo es más cercana (por ejemplo, una que
  pusiste a mano), no se toca. Alargar un plazo sólo ocurre al registrar una revisión.
- **Un nivel que mejora no cambia nada.** Tampoco una ganancia inesperada: sólo cuentan las **pérdidas** y las
  **casi pérdidas**.
- **El evento tiene que haber ocurrido en la fecha de la última revisión o después de ella** (o el riesgo no haberse revisado nunca): un
  evento anterior ya pudo ser considerado en esa revisión, así que cargar historia antigua no mueve fechas. Un evento
  sin fecha de ocurrencia cuenta como reciente. Se aplica en cada vínculo, también cuando el riesgo se vincula al crear
  el evento.
- **Cambiar la categoría del riesgo no dispara nada.**
- **Cada cambio automático deja una línea en el historial del riesgo** con el motivo, por ejemplo "Próxima revisión
  adelantada al 2027-03-01: el nivel aumentó". Si la fecha ya era anterior, no se hace nada ni se registra nada.
- Funciona igual cuando el cambio viene de la pantalla o de la API: no depende de que alguien tenga el navegador
  abierto.
- Un riesgo con aceptación vigente sigue las mismas reglas: adelantar la fecha de revisión no revoca la aceptación
  (ver el capítulo 7), pero un empeoramiento del nivel sí la revoca, porque cambia la evaluación.

### 9.3 Por qué esta fecha

Junto al campo **Próxima revisión** de la ficha del riesgo y de la pestaña **Revisiones** aparece una explicación corta
de qué regla da el plazo y de dónde viene. Por ejemplo:

- "Alto + Financiero: cada 3 meses (política de la entidad Empresa SA)": el plazo viene de lo que guardó esa entidad.
- "Alto + Financiero: cada 3 meses (valor inicial)": nadie configuró esa celda y se usa el valor que trae el plugin.

Es lo que hay que mostrar a un auditor para justificar una fecha: nivel, tipo, meses y de qué entidad viene la regla.
No aparece mientras el riesgo no tiene nivel. La explicación habla de la **regla**: la fecha que figura en el campo
puede ser anterior si un disparador la adelantó (el historial del riesgo dice cuándo y por qué).

### 9.4 Aviso "fecha de revisión más allá de la política"

Entre las sugerencias de calidad de la ficha aparece: *"La fecha de revisión está más lejos de lo que permite la
política de revisión para este nivel: adelantá la fecha o revisá el riesgo ahora."* Marca los riesgos cuya próxima
revisión supera hoy más los meses de su política (por ejemplo, una fecha puesta a mano a 12 meses en un riesgo que debe
revisarse cada 3).

- **Sólo aparece después de que la entidad del riesgo, o una superior, guardó una política.** Una entidad que nunca la
  configuró no tiene regla y, por lo tanto, no recibe este aviso: al actualizar el plugin el tablero no se llena de
  avisos de un día para el otro.
- Es una sugerencia de calidad, como las demás: no bloquea el guardado y no genera correo. Los riesgos sin nivel o sin
  fecha no reciben este aviso (los sin fecha ya tienen el suyo).
- No hay un campo de "excepción aceptada": si dejás una fecha más lejos a propósito, dejá el motivo en el comentario de
  la revisión.

### 9.5 Tarjeta "Revisiones al día" del tablero

La tarjeta **Revisiones al día** del tablero resume el cumplimiento con dos números:

- **Riesgos activos con fecha de revisión vigente**, por ejemplo `42 / 50`: de los riesgos activos (no cerrados ni
  eliminados), cuántos tienen la próxima revisión **sin vencer**. Un riesgo sin fecha cuenta como no vigente. Al
  hacer clic en el número (o en **Ver riesgos sin fecha de revisión vigente**, que aparece cuando falta alguno) se abre
  la lista de los riesgos que faltan, con el botón para volver al tablero.
- **Revisiones de los últimos 12 meses hechas a tiempo**, por ejemplo `18 / 20` (los dos números de la tarjeta abren un detalle: este, cuando hay alguna fuera de plazo, lista los riesgos que la tienen): una revisión es **a tiempo** si se
  registró en la fecha que tenía fijada el riesgo, o antes. Se compara con el plazo que estaba vigente **cuando se
  registró** la revisión (incluidos los adelantos por eventos o por nivel y las fechas puestas a mano): ese plazo se
  guarda en cada revisión. Para las revisiones anteriores a esta función se usa la próxima revisión que había fijado la
  revisión anterior del mismo riesgo, y la primera revisión de un riesgo cuenta como a tiempo.

Los números se ponen en naranja cuando hay riesgos o revisiones fuera de plazo. Sirven como evidencia de que la regla se
cumple.

## 10. Avisos por correo

Si el administrador activó las notificaciones de GLPI, el plugin avisa por correo:

- **Al asignarte un riesgo** como dueño, o **una acción de tratamiento** como responsable (no si te lo asignás vos).
- **Cuando se cumple una acción de tu riesgo** (si sos el dueño). Si era la última acción abierta, el aviso dice si
  el riesgo alcanzó su objetivo o si hay que revisar la evaluación o el plan.
- **Resumen diario** por riesgo, a su dueño y a los responsables de las acciones e indicadores involucrados:
  acciones vencidas o que vencen en 7 días, revisión vencida o en los próximos 14 días, residual sobre el apetito o
  la tolerancia, KRI en alerta o con medición pendiente, plan terminado sin alcanzar el objetivo y evaluación por
  debajo del historial de pérdidas. La misma alerta se repite como máximo una vez por semana.
- **Escalamiento de riesgos desatendidos**, si el administrador activó esa notificación: se avisa por niveles al dueño, al
  grupo o supervisor y al Comité cuando un riesgo sigue desatendido (ver 5.2). El mismo aviso se repite como máximo cada
  7 días.

Todo eso también está siempre a la vista en **Mi espacio ERM** y en el tablero.

## 11. Mapa integral e informe de Directorio

**Mapa integral de riesgos**: reúne los riesgos corporativos (ERM) con los de seguridad de la información y de
proveedores de GRC Manager (si está instalado y tenés acceso), contados por nivel, con la lista de riesgos altos y
críticos de todos los orígenes. El control de **coherencia** marca los riesgos corporativos evaluados por debajo de
los riesgos del SGSI o de proveedores vinculados: un riesgo corporativo los agrega, así que no debería ser menor.

**Informe de Directorio** (PDF): elegí con qué trimestre comparar y descargalo. Incluye resumen ejecutivo con la
variación, cambios del período (riesgos que subieron, bajaron, nuevos, que salieron o volvieron al apetito,
cerrados), mapa de calor residual, riesgos fuera del apetito, los diez principales, tratamiento, pérdidas y la
visión integral. Se genera para la entidad elegida en GLPI.

![Informe de Directorio](../screenshots/board-report.png)

Las **fotos trimestrales** guardan la evaluación de todos los riesgos al comienzo de cada trimestre (acción
automática) y permiten comparar períodos. Quien tiene el permiso de configuración puede tomarla a mano.

## 12. Reportar un riesgo o un incidente

Cualquier persona puede reportar algo que salió mal, que casi sale mal o que podría salir mal. En la interfaz
simplificada está en el menú **Complementos → ERM**; en la interfaz estándar, en **Mi espacio ERM → Reportar un
riesgo o un incidente**. Se elige el tipo (pasó algo con pérdida, casi pasa, podría pasar), se describe y se envía.
En **Mis reportes** se sigue el estado: recibido, tomado en cuenta o cerrado sin acción (con el motivo).

La lista opcional **Tipo de riesgo** indica al equipo de riesgos de qué clase de riesgo se trata ("No lo sé" es válido).
Si su organización usa el plugin GLPI GRC Manager, la seguridad de la información no está en la lista: debajo verá "¿Es un
tema de seguridad de la información? Repórtelo aquí" (solo si su perfil puede usar el reporte de autoservicio de GRC
Manager), que lo lleva a ese reporte. Si GRC Manager está activo pero su perfil no puede usar ese reporte, la seguridad de la
información no se ofrece en la lista ni se enlaza: elija "No lo sé" y el equipo de riesgos la clasificará.

El equipo de riesgos los revisa en **Reportes recibidos** y los registra como **evento de pérdida** (incidentes y
casi pérdidas) o como **riesgo corporativo** a evaluar, o los cierra explicando por qué. El tablero avisa cuántos
esperan revisión.

## 13. Sistemas de IA y evaluaciones de impacto

**Inventario** (menú **Sistemas de IA**): para cada sistema, su propósito y caso de uso, tipo (IA generativa, voz,
analítica, predicción, visión, decisión automática), despliegue y proveedor, modelo, dueño, datos personales o
sensibles, personas afectadas, supervisión humana y **clase según el AI Act** (mínimo, limitado, alto, prohibido).

**Evaluación de impacto** (pestaña del sistema, ISO/IEC 42001 6.1.4): para nueve dimensiones (sesgo, privacidad,
transparencia, seguridad, fiabilidad y alucinaciones, supervisión humana, uso indebido, impacto social, cumplimiento
legal) se puntúa el impacto del 1 al 5 con su fundamento. El **nivel general** sigue a la peor dimensión (y sube a
crítico con tres dimensiones significativas). Se cargan las mitigaciones, el impacto residual y la próxima
evaluación.

Circuito: **borrador → enviada a aprobación → aprobada o rechazada**. La aprueba alguien con el permiso "Aprobar
evaluaciones" (Comité de IA o de riesgos) **distinto del autor**; una evaluación aprobada no se modifica (se crea una
nueva). Desde una evaluación aprobada de nivel medio o superior, **Crear riesgo corporativo** registra el riesgo en
la categoría "Inteligencia artificial", vinculado al sistema.

**Brechas de gobierno** (en la ficha y en el tablero): sistemas en desarrollo o producción de riesgo limitado o alto
sin evaluación aprobada vigente, y prácticas prohibidas.

## 14. Eventos de pérdida e historial

La ISO 31000 pide que el análisis se apoye en información confiable. Los eventos de pérdida son esa evidencia.

**Registrar un evento**: menú **Eventos de pérdida → Agregar**, o mejor desde donde se gestionó: pestaña
**Eventos de pérdida → Registrar evento de pérdida** de un ticket, problema, cambio o riesgo. El formulario se
completa con los datos del origen (nombre, descripción, fecha, entidad) y el evento queda vinculado.

![Registrar desde un ticket](../screenshots/event-from-ticket.png)

- **Tipo**: pérdida, casi pérdida o ganancia inesperada. Sólo las pérdidas cuentan para la probabilidad; las
  casi pérdidas muestran que el riesgo está activo.
- **Fechas** de ocurrencia (obligatoria) y de detección.
- **Pérdida bruta y recuperos** (seguros, reclamos). La **pérdida neta** se calcula sola.
- **Causa raíz**, para aprender del evento.
- Pestaña **Riesgos y elementos vinculados**: un evento puede materializar varios riesgos y estar asociado a
  varios tickets.
- Al vincular una pérdida o casi pérdida a un riesgo, su próxima revisión puede adelantarse (ver
  [9.2](#92-disparadores-que-adelantan-la-fecha)).

**Qué dice el historial** (pestaña **Eventos de pérdida** del riesgo):

![Historial del riesgo](../screenshots/risk-loss-history.png)

- **Frecuencia anual**: eventos con pérdida de los últimos 3 años, dividido 3.
- **Probabilidad anual**: probabilidad de que ocurra al menos un evento en el año (1 − e^−frecuencia), llevada a
  la escala: 1 evento en 3 años ≈ 28% (Posible); 4 eventos en 3 años ≈ 74% (Probable).
- **Impacto sugerido**: la mayor pérdida neta frente a los **criterios de impacto económico** de la entidad.
- Se compara con la evaluación **residual**. Si el historial sugiere un nivel mayor, aparece una alerta: revisá
  la evaluación, o dejá documentado por qué el historial ya no es representativo (por ejemplo, se reforzaron los
  controles después de los eventos).

El sistema **sugiere**, no cambia la evaluación: la decisión es del dueño del riesgo.

**Análisis cuantitativo** (misma pestaña):

- **Pérdida esperada anual según la evaluación**: centro de la franja de probabilidad × centro del rango de impacto
  económico.
- **Pérdida esperada anual según el historial**: frecuencia anual × pérdida neta promedio de los eventos.
- **Simulación Monte Carlo**: 10.000 años simulados con la frecuencia observada y las pérdidas registradas; muestra
  la mediana, el **P90** (en 9 de cada 10 años la pérdida es menor) y el P99. Sirve para dimensionar seguros,
  previsiones o el apetito en dinero.

Si la pérdida esperada según el historial es mucho mayor que la de la evaluación, aparece un aviso.

![Registro de eventos](../screenshots/loss-events.png)

## 15. Mi espacio ERM

Pantalla personal con lo que tenés que hacer:

- **Mis acciones pendientes**, ordenadas por vencimiento (en rojo las vencidas, en naranja las que vencen en
  los próximos 30 días). Podés cambiar el estado sin abrir el riesgo.
- En cada acción, junto al estado, la **ejecución** calculada a partir del trabajo vinculado (ver 5.1).
- **KRI a mi cargo**: último valor, **próxima medición** según la frecuencia y un campo para registrar el valor
  en el momento.
- **Riesgos a mi cargo** (como dueño o por tu área), con su nivel, la posición frente al apetito y la próxima
  revisión.

## 16. Tablero

![Tablero](../screenshots/dashboard.png)

- **Indicadores** por nivel residual y exposición económica máxima total.
- **Mapas de calor** inherente y residual: cada celda muestra cuántos riesgos y sus códigos (pasá el mouse para
  verlos todos). Comparar ambos mapas muestra el efecto de los controles.
- **Riesgos y exposición por categoría**.
- **Fuera del apetito**: riesgos residuales sobre el apetito (naranja) o sobre la tolerancia (rojo).
- **Top 10 residuales**, **acciones vencidas** y **KRI en alerta**.
- **Todos los números se pueden cliquear**: las tarjetas por nivel, cada celda de los mapas de calor, cada
  categoría, los contadores por entidad, "fuera del apetito" y "KRI en alerta" abren la lista de los riesgos que
  hay detrás, con el filtro aplicado a la vista y un botón para volver al tablero.

![Detalle desde el tablero](../screenshots/drilldown.png)

- **Evaluación vs. historial de pérdidas**: los riesgos cuya evaluación es menor que lo que sugiere su historial,
  y las pérdidas netas de los últimos 12 meses.
- **Eficacia del tratamiento**: cuántos riesgos alcanzaron el objetivo, están en curso, terminaron el plan sin
  alcanzarlo o están sobre el objetivo sin plan ("Ver riesgos a atender" abre la lista).
- **Revisiones al día**: cuántos riesgos activos tienen la próxima revisión vigente y cuántas revisiones de los
  últimos 12 meses se hicieron a tiempo (ver 9.5).
- **Ejecución verificada**: sobre las acciones no canceladas de los riesgos activos que podés ver, cuántas tienen
  **evidencia** (trabajo vinculado), cuántas de las realizadas se cerraron **a tiempo** ("A tiempo (a de b)") y cuántas
  son **discrepancias** entre lo declarado y lo real. Cada número se puede cliquear y abre la lista de los riesgos con
  acciones sin evidencia, con trabajo terminado fuera de plazo o con discrepancias. Las mismas cifras van en una línea
  del informe de Directorio.
- **Riesgos por entidad**: si tu perfil ve varias empresas, una tabla compara sus indicadores; el nombre de cada
  entidad lleva al registro filtrado. Para trabajar sobre una sola empresa, elegila en el selector de entidad de GLPI.

## 17. Categorías y apetito

**Categorías y apetito (ERM)** (requiere el permiso de configuración para modificar): cada categoría tiene
apetito, tolerancia y declaración de apetito por defecto. Si una subcategoría no los define, **hereda** los de la
superior. Cada empresa puede ajustarlos en la pestaña "Riesgos corporativos (ERM)" de su entidad.
Cambiar el apetito actualiza inmediatamente la posición de todos los riesgos de esa categoría.

## 18. Buenas prácticas

- Revisá cada riesgo con la frecuencia que fija la política de tu organización (la fecha de "Próxima revisión" la
  calcula el sistema) y siempre ante un cambio relevante.
- Un riesgo sobre la tolerancia debe tener un plan de tratamiento con fechas, o una aceptación formal justificada.
- Registrá **todos** los eventos, también las casi pérdidas: sin datos, la probabilidad es sólo una opinión.
- Usá los KRI para anticipar: un indicador que se acerca al umbral de alerta es una señal para el dueño.
- Los riesgos de seguridad de la información se gestionan en detalle en el SGSI (GRC Manager); en el ERM,
  vinculalos a un riesgo corporativo agregado (por ejemplo, "Ciberataque con paralización del negocio").

## 19. Preguntas frecuentes

**No sé qué probabilidad poner.** Elegí tu mejor estimación y explicá por qué en la descripción. Si ya pasó en los
últimos años, es al menos Posible. Los eventos de pérdida y las revisiones la van a ajustar.

**¿Qué diferencia hay entre inherente y residual?** El inherente es sin controles; el residual, con los controles que
funcionan hoy. La diferencia muestra cuánto aportan los controles.

**Mi riesgo aparece fuera del apetito. ¿Está mal?** No: significa que hay que decidir. Mitigalo con acciones hasta el
objetivo, o pedí al Comité que lo acepte formalmente con una justificación.

**¿Por qué no puedo aceptar mi propio riesgo?** Por segregación de funciones: quien gestiona el riesgo no puede
decidir por sí solo convivir con él. Eso incluye al dueño, al grupo responsable y a quienes tienen una acción o un KRI
del riesgo.

**El riesgo estaba aceptado y volvió a "Evaluado". ¿Qué pasó?** Cambió algo de lo que se aceptó (evaluación, impacto
económico, decisión de tratamiento, dueño o grupo responsable) y la aceptación se revocó sola. El Comité tiene que
aceptarlo de nuevo.

**¿Qué hago con las sugerencias de calidad?** Leelas en la ficha y completá lo que falta. No bloquean nada.

**¿Cada cuánto hay que revisar un riesgo?** Lo dice la política de revisión de tu entidad según el nivel y el tipo del
riesgo (con los valores iniciales, entre 3 y 12 meses). Antes, si ocurre una pérdida o casi pérdida, si el nivel empeora
o si cambian los controles. Ver el capítulo 9.

**¿Por qué la próxima revisión tiene esta fecha?** Mirá la explicación debajo del campo: indica nivel, tipo, meses y
de qué entidad viene la regla. Si la fecha es anterior a la que da la regla, un evento o un empeoramiento del nivel la
adelantó; el historial del riesgo lo registra.

**No me llegan los avisos por correo.** Dependen de la configuración de correo de GLPI: consultá con el
administrador.

**¿Dónde veo lo que tengo que hacer?** En **Mi espacio ERM**.

**¿Por qué mi riesgo está en Riesgos desatendidos?** Mirá la columna **Por qué está desatendido**: dice el motivo y los
días. Tratá la causa (actualizá el estado, registrá la revisión, dale a cada acción un responsable y una fecha de
vencimiento, agregá una acción si un riesgo Alto o Crítico no tiene ninguna) y el riesgo sale de la lista.

**¿Por qué mi supervisor o el Comité recibió un aviso de mi riesgo?** Porque el riesgo siguió desatendido el doble (grupo
o supervisor) o el triple (Comité) de su plazo. El plazo depende del nivel y del tipo del riesgo y lo define el
administrador para cada entidad.

El glosario completo está en **Ayuda y glosario** dentro de la herramienta.
