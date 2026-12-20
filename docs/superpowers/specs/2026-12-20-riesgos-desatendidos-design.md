# Riesgos desatendidos: vista de flujo con antigüedad y escalamiento (ERM 2.9.0) — diseño

Hoja de ruta, pieza 3. Estado: borrador para aprobación (2026-12-20).

## Intención y por qué

Detectar los riesgos que los responsables no están tratando, por inacción o por el tipo de impacto, y que ponen en riesgo
el negocio. Hoy ERM sabe el estado de cada riesgo pero no cuánto lleva en él, ni avisa a nadie más que al responsable.

## Objetivos

- Un tablero de riesgos desatendidos ordenado por urgencia, con el motivo en lenguaje claro ("sin evaluar hace 45 días").
- Escalamiento por niveles con avisos por correo y registro de cada aviso.
- La misma información por API, estructurada, con simulación (dry-run).
- Plazos configurables por nivel de riesgo y por tipo de riesgo (categoría raíz), igual que la política de revisión.

## No objetivos / antiobjetivos

- No cambia estados ni toma decisiones sobre el riesgo; solo detecta y avisa (la aceptación sigue siendo humana).
- Las cuentas de servicio o de IA nunca son destinatarias del nivel Comité ni reciben el derecho de aceptar.
- No se ingieren datos de otros sistemas ni se guarda el estado de cada riesgo: la antigüedad se calcula.
- Sin texto de normas ISO.

## Restricciones

- GLPI 12, PHP del proyecto, es/en/pt_BR (el CI lo exige), pruebas en el laboratorio, locales regenerados.
- Respeta los derechos y entidades de ERM (`Rights::visibleRisksSubQuery`, derechos de lectura propios/todos).
- Lógica de decisión pura (sin GLPI ni base) para poder probarla en unitario, como `ReviewPolicy` y `Reminder`.

## Enfoques considerados

1. Calcular siempre desde el historial: simple, pero repite avisos y es lento con muchos riesgos.
2. Guardar el estado de cada riesgo (desde cuándo, nivel de escalamiento): rápido, pero exige migración y más código.
3. **Mixta (elegida por el usuario):** antigüedad calculada al consultar; solo se guarda una tabla de avisos enviados.

## Diseño

### Qué es "desatendido" (motivos)

Cada riesgo visible y no cerrado puede tener uno o más motivos, cada uno con su antigüedad en días:

- `stalled_state`: lleva N días en su estado actual (Identificado, Evaluado, En tratamiento) sin cambiar. Aceptado y Cerrado
  no cuentan; la aceptación vencida ya la cubre `AcceptanceState`.
- `overdue_review`: la fecha de revisión (política de revisión) está vencida hace N días.
- `overdue_action`: tiene acciones de tratamiento vencidas hace N días, o abiertas sin responsable.
- `no_treatment`: nivel alto o crítico, estado Evaluado, sin acciones enlazadas.

La fecha de entrada al estado actual sale del historial de GLPI (`glpi_logs`, campo `status`); si no hay entradas,
la fecha de creación del riesgo. Los motivos y su orden son un listado cerrado, definido en una clase pura.

### Plazos

Matriz de días hasta el primer aviso por nivel residual (`low/medium/high/critical`) y categoría raíz, con comodín `*`,
configurada igual que la política de revisión (por entidad, con herencia). Valores iniciales sugeridos: crítico 7,
alto 15, medio 45, bajo 90 días. Una categoría raíz puede acortar el plazo (impacto sensible). Mínimo 1 y máximo 365 días.
Los niveles 2 y 3 llegan al duplicar y triplicar el plazo (los múltiplos son una constante, ajustable en la matriz más adelante).

### Escalamiento

- Nivel 1: responsable del riesgo (`users_id`).
- Nivel 2: grupo responsable del riesgo; si no tiene grupo, supervisor del responsable.
- Nivel 3: Comité = usuarios con el derecho de aceptar en la entidad (`Rights::acceptorsOf`). ERM no marca cuentas de servicio o de IA: la garantía es que nunca se les otorga ese derecho (principio del proyecto), y la documentación lo dice.
- Un riesgo sube de nivel solo si sigue desatendido pasado el plazo del nivel siguiente. Si el motivo desaparece, no hay más avisos.
- Cada aviso queda en la tabla `glpi_plugin_erm_escalations` (riesgo, nivel, motivo, fecha, destinatarios) y en el historial
  del riesgo. No se repite el mismo nivel y motivo antes de `Reminder::REPEAT_DAYS`.

### Pantalla

`front/neglected.php`, listado ordenado por urgencia (nivel × antigüedad ÷ plazo), con el motivo, la antigüedad, el nivel de
escalamiento alcanzado y enlace al riesgo. Filtros por entidad, nivel y motivo. Cumple los patrones de ayuda contextual
y accesibilidad ya usados en 2.7.0.

### API

- `GET /Risk/Neglected`: lista estructurada (riesgo, motivos, días, nivel).
- `POST /Risk/Neglected/Escalate` con `dry_run=true|false`: calcula qué avisos saldrían; solo envía si `dry_run=false`.
  El envío real exige el derecho de administración de ERM que ya existe (no se crea un derecho nuevo ni se usa el de aceptar); el dry-run exige solo lectura.

### Cron

`Notifier::cronErmescalate` (registrado en `hook.php`, como `cronErmalerts`), diario, ejecuta cada nivel por riesgo con la sesión del responsable (patrón `Notifier::asOwner`),
respetando que no se habilitan notificaciones sin que el administrador las active.

## A criterio del constructor

Nombres de campos y tablas internas, textos exactos de los motivos, diseño visual del tablero, tests adicionales.

## Decisiones tomadas por el constructor (a validar)

- Nivel del riesgo: el mismo criterio que `DrillFilter::level` (residual; si falta, inherente; si faltan ambos, se trata como medio).
- Una sola matriz de plazos para todos los motivos; cada motivo mide su antigüedad contra ese plazo. Si más adelante hace falta separar, se agrega.
- Los niveles 2 y 3 cuentan desde que empezó el motivo (entrada al estado, vencimiento de revisión o de acción), no desde el aviso previo.
- Sin supervisor del responsable, el aviso sube directamente al Comité.
- La entrada al estado se lee de `glpi_logs` con una sola consulta por lote de riesgos, nunca una por riesgo.
- Almacén de plazos: mismo patrón que `ReviewPolicyConfig` (tabla nueva por entidad con herencia). Avisos enviados en `glpi_plugin_erm_escalations` (guarda nivel y destinatarios, que `glpi_plugin_erm_alerts` no guarda).
- Se agrega un evento de notificación nuevo en `NotificationTargetRisk`; se respeta que las notificaciones las activa el administrador.
- Valores iniciales de la matriz: 7/15/45/90 días (crítico/alto/medio/bajo), editables.
