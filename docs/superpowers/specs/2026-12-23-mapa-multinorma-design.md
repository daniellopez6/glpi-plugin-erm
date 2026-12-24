# Mapa de cobertura multi-norma (ERM 2.11.0) — diseño

Hoja de ruta: mejora de la pieza 4 (catálogo de normas). Estado: aprobado por el usuario en el chat (2026-12-23); maqueta
vista y aceptada.

## Intención y por qué

Una empresa que gestiona ISO 27001 en GRC Manager y además ISO 9001, 37001, 37301 o 26000 en ERM hoy ve dos mundos: la
tarjeta de 27001 en "Normas" solo dice "gestionada en GRC". Necesita una sola vista que diga, por norma, cuánto está
cubierto, y verla en el tablero principal.

## Objetivos

- Tarjeta "Cobertura por norma" en el tablero principal: una barra por norma activa con tres estados y los números.
- Detalle de ISO 27001 en "Normas" por tema del Anexo A (A.5 organizacionales, A.6 personas, A.7 físicos, A.8 tecnológicos).
- Los mismos datos por API.

## No objetivos / antiobjetivos

- No escribe en GRC; no muestra texto de normas; no mide implementación ni aplicabilidad (GRC no las documenta).
- No hay vencimiento de pruebas en esta versión (mejora futura anotada).
- NIST/CIS/NIS2 quedan fuera (tablas propias de GRC).
- Sin derechos nuevos.

## Reglas de cobertura (decididas por el usuario)

- **ISO 27001** (medidas de GRC): completa = la última prueba de la medida fue `effective`; parcial = tiene pruebas pero la
  última fue `partial` o `ineffective`; sin cubrir = ninguna prueba. El tema sale del código de la medida (`A.5.x` a `A.8.x`);
  una medida cuyo código no encaja en A.5 a A.8 cuenta en el total pero no en ningún tema ("otras").
- **Normas propias del catálogo** (9001, 37001, 37301, 26000 y las personalizadas): por área; completa = `covered`
  (con riesgos vinculados y ninguno sin tratar), parcial = `at_risk` (alguno sin tratar), sin cubrir = `uncovered` (sin riesgos).
  Es la regla ya vigente de `StandardsCoverage::areaState`; solo cambia el rótulo.
- Cifras de 27001 solo con GRC activo y derecho de lectura sobre `Control` y `ControlTest`; si no, no hay cifras y la
  tarjeta sigue diciendo "Gestionada en GRC Manager". Rótulo siempre "por pruebas de eficacia (GRC)".

## Enfoques considerados

1. Solo con lo documentado de GRC hoy (elegido, junto con 3).
2. Esperar a que GRC documente aplicabilidad e implementación: bloquea el valor.
3. **Híbrido (elegido por el usuario):** 1 ahora y pedirle a GRC que documente `applicability` e `implementation_status`
   (comentario público: se redacta aparte y se publica solo con OK del usuario).

## Diseño

- `ControlCoverage` (lógica pura): `state(?string $lastResult): string` (`full|partial|none`), `theme(string $code): ?string`
  (`A.5`..`A.8` o null), `summarize(list<array{code:string,last:?string,risks:int}> $controls): array` con totales y por tema.
- `StandardsCoverage::coverageState(string $areaState): string` (`covered→full`, `at_risk→partial`, `uncovered→none`).
- `StandardsReader::grcCoverage(): array` lee solo vía `GrcReader` (`visibleRows(Control)`, `lastTests`, `controlRisks`); `[]`
  si GRC no está activo o falta algún derecho (falla cerrado).
- `StandardsReader::overview(int $entityId, ?string $today): list<array>`: una fila por norma activa
  (`key, number, title, basis (grc|areas), full, partial, none, total`), reutilizando `coverage()` y `grcCoverage()`.
- Pantalla "Normas": la tarjeta de 27001 muestra la tabla por tema cuando hay cifras.
- Tablero: bloque `standards_overview` (null si no hay normas activas ni derecho) y enlace a "Normas".
- API: `GET /Administration/ERM/Standards/Overview` (mismo contenido que `overview`, mismos derechos que `coverage`).

## Qué queda al constructor

Textos exactos, estilos, nombres internos de las plantillas, orden de las filas (el del catálogo; 27001 primero si está).
