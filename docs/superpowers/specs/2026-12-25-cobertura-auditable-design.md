# Cobertura auditable por área (ERM 2.12.0) — diseño corto

## Intención
Un área de una norma figura "cubierta" cuando sus riesgos vinculados están tratados. Hoy eso no dice si se puede
demostrar. Quien audita pregunta "¿cómo demuestro que esta área está cubierta?". El mapa debe poder contestar con
datos que ERM ya guarda (revisiones y trabajo registrado en las acciones), sin cambiar los números ya publicados.

## Objetivos
- Un indicador de evidencia por área, al lado del estado actual (cubierta / parcial / sin cubrir).
- Visible en la pantalla "Normas" y en la API; con las mismas reglas de derechos que la cobertura actual.

## No objetivos / anti-objetivos
- No cambia `full` / `partial` / `none` ni `StandardsCoverage::areaState()`: nada de lo publicado en 2.11.0 cambia de valor.
- No va en el tablero principal (se mantiene liviano).
- No toca ISO 27001: sigue tomándose de GRC (ERM no compite con GRC). No hay vencimiento de pruebas de efectividad
  (punto aparte del backlog).
- Sin tablas nuevas, sin derechos nuevos.

## Enfoques considerados
1. **Indicador aparte (elegido):** `evidence` por área solo para áreas cubiertas. Pro: no rompe números ni la API
   existente; contra: una dimensión más para explicar.
2. Endurecer "cubierta" (sin evidencia pasa a "parcial"). Pro: un solo número; contra: cambia cifras ya publicadas y
   mezcla dos preguntas distintas (¿está tratado? / ¿se puede demostrar?).
3. Puntaje de 0 a 100 por área. Descartado: falsa precisión y reglas difíciles de explicar a un auditor.

## Reglas
Evidencia de un riesgo tratado (`StandardsCoverage::riskState() = treated`):
- `closed`: con evidencia (el cierre queda registrado).
- `accepted` con aceptación vigente: con evidencia (la aceptación con fecha ya es el registro).
- `in_treatment`: con evidencia solo si (a) tiene una revisión registrada (`last_review_date`) cuya próxima fecha no
  pasó (`ReviewCompliance::isCurrent`) y (b) tiene al menos una acción no cancelada con al menos un vínculo (ticket o
  tarea de proyecto) iniciado o cerrado (`ActionExecution`: `counts.started + counts.closed > 0`). Una fecha de
  próxima revisión completada por la política en un riesgo nunca revisado, o un ticket sin iniciar, no cuentan.
Evidencia de un área: solo se calcula si el estado del área es `covered`.
- `proven`: todos sus riesgos tratados tienen evidencia.
- `unproven`: al menos uno no la tiene (se lista cuál y qué le falta: `review` o `work`).
- sin valor (`null`) cuando el área es `at_risk` o `uncovered`.
El resumen de la norma suma `evidence: {proven, unproven}` sobre las áreas cubiertas.

## Interfaz y API
- "Normas": una insignia por área cubierta ("Demostrable" / "Sin respaldo") y una línea en el resumen; el detalle del
  riesgo sin respaldo indica qué falta.
- API: campo `evidence` en cada área y en el resumen de la ruta de cobertura existente; esquema actualizado.
- Documentación es / en / pt_BR y CHANGELOG; versión 2.12.0.

## Decisiones mías (a revisar)
- Cierre y aceptación vigente cuentan como evidencia sin pedir más (ya son registros fechados).
- "Revisión vigente" reutiliza la regla de `ReviewCompliance` en lugar de inventar un plazo nuevo, pero exige además una
  revisión registrada (decisión de la revisión final: el indicador responde a un auditor).
- Se mide el trabajo con `ActionExecution::forActions` en lote (sin consultas por acción); el implementador debe
  verificar que respete la misma visibilidad que el conteo de acciones actual.

- Un área cubierta solo con riesgos `pending` (ninguno tratado) es `unproven`: no hay nada que demostrar. Los riesgos
  `pending` junto a riesgos tratados no cuentan en contra ni a favor.
- Las listas de resumen del tablero y de `Overview` no calculan evidencia (`coverage()` con `withEvidence` en falso).
- La API devuelve los totales de evidencia en un objeto hermano `evidence_summary`; `summary` no cambia de forma.

## Queda para el implementador
Nombres internos, forma exacta del texto de las insignias (inglés como msgid, traducción es/pt_BR) y las pruebas
(unitarias de la regla pura; integración de extremo a extremo con una área cubierta con y sin respaldo).
