# Guías rápidas por rol - ERM

Versión del plugin: 2.10.x · GLPI 12

Una página por rol: qué hacer, dónde y cada cuánto. Lo mismo está dentro de la herramienta en
**Riesgos corporativos (ERM) > Ayuda y glosario** (o **Guía de mi rol** en "Mi espacio ERM"). El detalle de cada pantalla está en
el [manual de usuario](user-manual.md) y un ejemplo completo en el [caso de punta a punta](full-case.md).

## Todo el personal

- **Reportar** algo que pasó, que casi pasa o que podría pasar: menú de la interfaz simplificada, **Reportar un riesgo
  o incidente**. Alcanza con contar qué pasó, dónde y cuándo.
- Seguir el estado en **Mis reportes**. El equipo de riesgos revisa todos los reportes.
- Reportar de buena fe nunca se sanciona.

## Dueño de riesgo

| Qué | Dónde | Cuándo |
|---|---|---|
| Registrar los riesgos del área | Tablero > **Registrar un riesgo paso a paso** o **Biblioteca de riesgos** | Al empezar y cuando aparece un riesgo nuevo |
| Atender las sugerencias de calidad | Ficha del riesgo, recuadro amarillo | Cada vez que se edita el riesgo |
| Definir el plan de tratamiento | Ficha del riesgo > pestaña **Plan de tratamiento** | Si la decisión es mitigar o transferir |
| Registrar eventos de pérdida | **Eventos de pérdida** > Agregar, vinculado al riesgo | Cuando algo pasa (aunque no haya pérdida) |
| Revisar el riesgo | Ficha > pestaña **Revisiones** > Registrar revisión | Cuando llega la fecha de próxima revisión (la fija la política de revisión) |

Todo lo pendiente está en **Mi espacio ERM**. Un riesgo propio no se puede aceptar: lo acepta el Comité (tampoco
quien integra el grupo responsable ni quien tiene una acción o un KRI del riesgo). Si cambiás algo de lo aceptado
(evaluación, impacto económico, tratamiento, dueño o grupo responsable), la aceptación se revoca sola y el Comité debe
aceptar de nuevo.

### Guía de una página: mis revisiones

**1. ¿Cada cuánto voy a revisar mis riesgos?** Cada riesgo tiene una **próxima revisión** que calcula el sistema según
su **nivel** y su **tipo**: por ejemplo, un riesgo financiero alto se revisa cada 3 meses y uno operativo bajo, cada 12.
La regla la define quien administra el ERM en tu entidad; si todavía no la configuró, rigen los valores iniciales
(entre 3 y 12 meses). No tenés que poner la fecha a mano: un riesgo nuevo ya evaluado la recibe solo.

**2. ¿Por qué esta fecha?** Debajo del campo **Próxima revisión** (en la ficha y en la pestaña **Revisiones**) hay una
frase que lo explica, por ejemplo "Alto + Financiero: cada 3 meses (política de la entidad ...)". Si la fecha es
anterior a lo que da la regla, es porque algo la adelantó; el historial del riesgo dice qué y cuándo.

**3. Qué adelanta mi fecha sin que haga nada:**

- El **nivel del riesgo empeora**.
- Se **vincula una pérdida o una casi pérdida** ocurrida en la fecha de la última revisión o después (por defecto la revisión pasa a
  estar dentro de 30 días).
- Nunca se atrasa sola: mejorar el nivel o vincular una ganancia no cambia nada.

**4. Qué pasa cuando registro una revisión** (ficha > **Revisiones**):

1. Si la evaluación cambió, actualizala primero en la pestaña principal.
2. Completá fecha, conclusión, participantes y comentarios.
3. Dejá la **próxima revisión** que propone el sistema o cambiala (si la dejás vacía se usa la de la política).
4. **Registrar revisión**: queda guardada la foto de la evaluación, y la fecha de próxima revisión del riesgo se
   actualiza. Contá con el aviso del resumen diario 14 días antes de que venza.

**5. Dónde veo cómo voy:** **Mi espacio ERM** (próxima revisión de cada riesgo) y, en el tablero, la tarjeta
**Revisiones al día**.

## Responsable de acciones o indicadores

- **Mi espacio ERM** muestra las acciones asignadas y los indicadores a medir.
- Actualizar el estado y el avance de cada acción; cargar la evidencia como documento.
- Registrar el valor de cada indicador en su fecha.
- Avisar al dueño del riesgo si una acción no se va a cumplir a tiempo (y cambiar la fecha con su acuerdo).
- Vincular a cada acción los **tickets o tareas de proyecto** que la llevan a cabo (pestaña **Trabajo asociado**) o crear el
  ticket desde la acción. El estado de ejecución se calcula solo; si dice "Demorada" o muestra una discrepancia, actualizar
  la acción o el trabajo.

## Gestor de riesgos (CRO)

- **Semanal**: tablero (fuera del apetito, sin evaluar, con sugerencias de calidad, acciones vencidas) y reportes del
  personal (convertirlos en evento o riesgo, o descartarlos con motivo).
- **Trimestral**: tomar la foto (**Informe de Directorio > Tomar ahora la foto de ...**) y descargar el informe de Directorio.
- **Anual**: revisar con el Comité el apetito y la tolerancia de cada categoría, los criterios de impacto económico y
  la metodología (**Informe de Directorio > Descargar la metodología (PDF)**).
- La tarjeta **Primeros pasos** del tablero indica qué falta para que el proceso funcione completo.
- Controlar mensualmente la tarjeta **Revisiones al día** (riesgos con revisión vigente y revisiones hechas a tiempo) y
  la sugerencia "fecha de revisión más allá de la política".
- Revisar la tarjeta **Ejecución verificada** (acciones con evidencia, hechas a tiempo y discrepancias entre lo declarado
  y el trabajo real) y abrir el detalle de cada número.
- Mirar semanalmente la pantalla **Riesgos desatendidos** (riesgos que nadie está tratando, con el motivo y el nivel de
  escalamiento) y definir sus plazos en la entidad.
- Revisar la pantalla **Normas** antes de cada auditoría: las áreas **al descubierto** y **en riesgo** de cada norma activa, y
  verificar que los riesgos estén vinculados a las áreas correctas.

### Guía de una página: configurar la política de revisión en cinco minutos

Dónde: **Administración > Entidades > (tu entidad) > pestaña "Riesgos corporativos (ERM)" > Política de revisión**
(hace falta el derecho "Categorías, apetito y tolerancia" con Actualizar). También lo lleva el paso **Definir la
política de revisión** de **Primeros pasos**.

1. **Elegí un punto de partida (paso 1).** **Estándar (valores iniciales)** si no sabés cuál usar; **Exigente (la mitad
   del tiempo)** si la organización necesita revisar más seguido; **Anual (todo una vez al año)** para el mínimo.
   Sólo completa la tabla: todavía no cambia nada.
2. **Ajustá la tabla (paso 2).** Cada celda son meses entre revisiones (1 a 36) por tipo de riesgo y nivel; abajo de
   cada una ves el valor vigente y su origen (Esta entidad, Heredado, Valor inicial). Dejá vacío lo que quiera heredar de
   la entidad superior. Revisá los **días para que un evento adelante una revisión** (30 por defecto) y presioná
   **Guardar**.
3. **Mirá la vista previa (paso 3).** Cuenta cuántos riesgos activos tienen hoy la revisión más lejos de lo que permite
   la política. Con **Adelantar esas fechas** se abre una confirmación que dice cuántas fechas se mueven y cuántos
   riesgos se omiten porque no podés actualizarlos; **Confirmar y adelantar** las aplica (sólo adelanta, nunca alarga, y
   deja una línea de historial por riesgo).
4. **Comprobá el resultado.** El paso de Primeros pasos queda hecho y la tarjeta **Revisiones al día** del tablero
   muestra el avance.

### Guía de una página: riesgos desatendidos y su escalamiento en cinco pasos

Dónde: **Riesgos corporativos (ERM) > Riesgos desatendidos**; los plazos, en **Administración > Entidades > (tu entidad)
> pestaña "Riesgos corporativos (ERM)" > Plazos de riesgos desatendidos** (requiere el derecho "Categorías, apetito y
tolerancia" con Actualizar).

1. **Mirá la lista.** Cada fila dice por qué el riesgo está desatendido y desde hace cuántos días; el nivel 1, 2 o 3
   indica a quién se avisa.
2. **Ajustá los plazos.** Días por nivel y tipo de riesgo (1 a 365; valores iniciales Crítico 7, Alto 15, Medio 45, Bajo
   90). Dejá vacío lo que deba heredarse. Rigen de inmediato.
3. **Revisá la vista previa.** "Avisos que enviaría la próxima ejecución" lista a quién se avisaría y en qué nivel. Desde
   la pantalla no se envía nada.
4. **Activá la notificación (administrador).** **Configuración > Notificaciones > Notificaciones > Un riesgo corporativo
   no está siendo tratado (escalamiento)** se crea inactiva: ponela en Activa cuando la vista previa te convenza, porque
   la primera ejecución puede avisar de todo el atraso. Las notificaciones de GLPI y el correo deben estar activados.
5. **Hacé el seguimiento.** Los dueños tratan sus riesgos; cada aviso enviado queda en el historial del riesgo. El mismo
   aviso no se repite antes de 7 días.

### Guía de una página: normas y su cobertura en cinco pasos

Dónde: **Riesgos corporativos (ERM) > Normas**; la activación, en **Administración > Entidades > (tu entidad) > pestaña
"Riesgos corporativos (ERM)" > Normas del catálogo** (requiere el derecho "Categorías, apetito y tolerancia" con
Actualizar).

1. **Activá las normas que aplican** (administración): **Activada** en cada una; las subentidades heredan o la
   desactivan. Empiezan inactivas. El contenido es un borrador a validar por quien conozca la norma.
2. **Agregá las propias** si necesitás una que no está en el catálogo (por ejemplo seguridad laboral): clave, nombre y
   hasta 40 áreas con un resumen en tus palabras.
3. **Vinculá los riesgos.** En la pestaña **Normas** de cada riesgo, confirmá las sugerencias que correspondan o elegí
   las áreas a mano. Nada se vincula sin que una persona lo confirme.
4. **Leé la cobertura.** Las áreas al descubierto no tienen riesgos; las en riesgo tienen algún riesgo sin tratar
   (identificado o evaluado como Alto o Crítico, en tratamiento sin acciones, o con la aceptación vencida).
5. **Actuá.** Tratá los riesgos sin tratar y decidí si las áreas al descubierto aplican a la organización. ISO/IEC 27001
   se gestiona en GRC Manager.

## Comité de riesgos o Directorio

- Aprobar el apetito y la tolerancia por categoría.
- **Aceptar** formalmente los riesgos que no se tratarán: ficha del riesgo, tratamiento "Aceptar", justificación y
  vigencia. La aceptación vence a los 12 meses y debe renovarse.
- Aprobar las evaluaciones de impacto de los sistemas de IA (nunca las propias).
- Analizar en cada reunión el informe trimestral y el mapa integral.
- Mirar la pantalla **Riesgos desatendidos** en cada reunión: los avisos de nivel 3 llegan al Comité cuando un riesgo
  sigue sin tratarse después del triple de su plazo. El Comité decide; ERM no acepta ni cambia nada.

## Auditoría interna

- Acceso de lectura a todo el registro, las revisiones, el historial de cambios y los eventos.
- Verificar: aceptaciones vigentes y no tomadas por el dueño, acciones vencidas, riesgos sin revisar en el año,
  evidencias de las acciones cerradas, aprobaciones de IA por terceros.
- Evidencia descargable: metodología en PDF (con la fecha de generación) e informes trimestrales.
- Contrastar el estado declarado de las acciones con el trabajo asociado (ejecución verificada y discrepancias); el cierre
  de un ticket prueba que el trabajo terminó, no su calidad.

## Responsable de IA

- Registrar cada sistema de IA (propósito, datos, proveedor, clase según el AI Act) en **Sistemas de IA**.
- Completar la evaluación de impacto y enviarla a aprobación; quien aprueba no puede haberla escrito ni editado.
- Si el impacto es significativo, **Crear riesgo corporativo** desde la evaluación.
- Repetir la evaluación una vez al año o cuando el sistema cambia.
