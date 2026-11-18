# Centrodrogas — Deuda técnica

**Documento:** 07 · **Corte:** cierre del sprint 1 · **Fecha:** 12 de noviembre de 2026
**Depende de:** 03 — Arquitectura y Modelo de Datos (los pendientes de §5, §6.4 y §6.5 son la fuente de este inventario)
**Se actualiza:** al cerrar cada sprint, con la skill `engineering:tech-debt`.

Este documento no repite los pendientes del doc 03: los junta, los clasifica y les pone orden. Lo que es **funcionalidad que todavía no se construyó** (la tienda, el carrito, las fórmulas) no es deuda; deuda es lo que **ya existe y quedó a medias**, o lo que el diseño **prometió y no está**.

## Cómo se prioriza

Cada ítem se puntúa de 1 a 5 en **impacto** (cuánto frena el trabajo o el negocio), **riesgo** (qué pasa si no se arregla) y **esfuerzo** (cuánto cuesta arreglarlo). Prioridad = (impacto + riesgo) × (6 − esfuerzo). Más alto, antes.

## Inventario

| # | Deuda | Tipo | Imp. | Riesgo | Esf. | **Prio.** | Cuándo |
|---|---|---|---|---|---|---|---|
| 1 | ✅ *Pagada el 13 de noviembre de 2026: `.github/workflows/ci.yml` corre en cada push; el primer build salió en verde.* ~~**No hay integración continua.**~~ El doc 03 §12 promete `pint --test → pest → build` en cada push y que sin suite en verde no se despliega, pero no existe ningún workflow. Entre el cierre del paso 7 y este corte aparecieron **9 avisos de seguridad** (Livewire, Symfony) que nadie vio hasta que se corrió `composer audit` a mano. Necesita un job con `mysql:8.4` y la base `centrodrogas_testing` | Infraestructura | 4 | 5 | 2 | **36** | Primer día del sprint 2 |
| 2 | **Usuarios de MySQL para producción.** Con `log_bin` activo, crear los triggers de `movimientos_inventario` sin SUPER falla (error 1419): `migrate --force` fallaría en el despliegue o alguien terminaría usando `root`. Hacen falta un usuario de migración y otro de ejecución, en el runbook (doc 03 §6.5 #7) | Infraestructura | 3 | 5 | 2 | **32** | Antes del primer despliegue |
| 3 | **Documentación que no coincide con el repositorio.** El CLAUDE.md lista un doc 06 de privacidad que no está en `docs/`, y el doc 05 que existe (`05-arranque-claude-code.md`) no es la "propuesta y costos" que el CLAUDE.md planea como doc 05. No había README ni diagramas *(se resuelven en este cierre)* | Documentación | 3 | 2 | 1 | **25** | Este cierre (README, diagramas); el 05 y el 06, el propietario |
| 4 | ✅ *Pagada en HU-00 (sprint 2): `auditoria` inmutable y `Bitacora::registrar()`; `BloquearLote` audita cada alerta (doc 03 §6.2).* ~~**No existe la bitácora inmutable `auditoria`**~~ (RF02-05, doc 03 §6.2). Hoy no queda rastro inmutable de quién bloqueó un lote (solo el primer motivo, en columnas editables), de los cambios de rol o permiso, ni de los cambios de precio. Varias reglas del doc 03 la suponen | Arquitectura | 4 | 4 | 3 | **24** | Sprint 2, antes de las pantallas de M04 |
| 5 | **Lotes que salen de la venta por vida útil no tienen camino.** Al quedarles menos de 30 días, un medicamento sale del FEFO y de la disponibilidad sin movimiento ni cambio de estado; nada lo lleva a devolución o baja, y el mostrador solo ve "no hay unidades". Las alertas de RF04-08 (90/60/30) deben contarse desde el corte (doc 03 §6.5 #15) | Código | 4 | 4 | 3 | **24** | Sprint 2 (alertas de vencimiento) |
| 6 | **Un producto borrado se sigue vendiendo en el mostrador.** El propietario decidió que no; hoy no hay camino que borre productos, pero cuando lo haya `LotesVendibles` debe excluirlo (doc 03 §6.5 #17) | Código | 2 | 4 | 2 | **24** | Sprint 2 (con el borrado de M04) |
| 7 | ✅ *Pagada en HU-04.3 (sprint 2): acta de recepción inmutable con lo verificado y el rechazo documentado (ADR-15).* **Recepción técnica incompleta.** No registra temperatura de llegada, estado del empaque, registro INVIMA vigente al recibir ni proveedor autorizado; tampoco el rechazo documentado ni la convención de vencimientos de solo mes y año (doc 03 §6.5 #9) | Cumplimiento | 3 | 4 | 3 | **21** | Sprint 2 (M04) |
| 8 | ✅ *Pagada en HU-00 (sprint 2): middleware global, Context de Laravel hacia logs y jobs, y movimientos que lo toman al crearse.* ~~**El `correlation_id` no existe**~~ (CLAUDE.md, regla 15). La columna de movimientos queda nula; no hay middleware ni propagación a logs y jobs | Código | 2 | 3 | 2 | **20** | Con la primera ruta (sprint 2) |
| 9 | *Medio pagada (HU-00b): `Password::defaults()` exige 12 caracteres y la usa el restablecimiento de contraseña; falta que `CrearAdministrador` la use en vez de su propia constante.* **Dos reglas de contraseña a punto de nacer.** El administrador exige 12 caracteres dentro de su excepción; el registro de clientes (M01) traerá la suya. Una sola política (`Password::defaults()`), con variante para el personal | Código | 2 | 2 | 1 | **20** | Con M01 |
| 10 | **"Registro sanitario vigente" en dos lugares** cuando llegue R09: hoy vive en Identidad (RF02-04); el motor la necesitará para validar fórmulas. Moverla a un value object en `Shared` con el segundo uso | Código | 2 | 3 | 2 | **20** | Con R09 (M10) |
| 11 | ✅ *Pagada en HU-03.4 (sprint 2): un código apunta al maestro o al producto.* **`codigos_barras` solo apunta al maestro**, y los pañales tienen EAN y no tienen maestro: el mostrador no podría escanearlos (doc 03 §6.4 #3) | Arquitectura | 4 | 2 | 3 | **18** | Antes de M05 y M13 |
| 12 | **La prueba de "contraseña sin eco" no verifica que no haya eco.** `expectsQuestion` no distingue `secret()` de `ask()`; la revisión del paso 7 lo encontró y quedó abierto | Pruebas | 1 | 3 | 2 | **16** | Sprint 2 |
| 13 | ✅ *Pagada en HU-04.3: Firmante exige `inventario.registrar_entrada` a quien recibe.* **Quién recibe una entrada no se valida** contra el personal de la droguería: hace falta un contrato de Identidad (doc 03 §6.5 #14) | Código | 2 | 2 | 2 | **16** | Sprint 2 (M04) |
| 14 | ✅ *Pagada en HU-04.2 (sprint 2): el slug es único solo entre los vigentes (columna generada `slug_vigente`) y `created_by` es `NOT NULL`.* ~~**`UNIQUE(drogueria_id, slug)` choca con los borrados**, y `created_by` de productos admite nulo sin que nada lo exija~~ (doc 03 §6.4 #11 y #12) | Código | 2 | 1 | 1 | **15** | Sprint 2 (M04) |
| 15 | **Actualizaciones menores sin seguridad** pendientes: `laravel/framework` 12.69 → 12.72 y otras cinco | Dependencias | 1 | 2 | 1 | **15** | Con el CI (#1) |
| 16 | **La aritmética del movimiento la verifica el modelo, no la base**: un INSERT escrito a mano la salta (doc 03 §6.5 #11) | Código | 1 | 2 | 3 | **9** | Solo si aparece un camino que escriba sin el modelo |
| 17 | **Multi-droguería**: los clientes serían visibles entre droguerías (pivote `cliente_drogueria`) y los roles de spatie son globales | Arquitectura | 1 | 1 | 4 | **4** | Cuando exista la segunda droguería |

**Bloqueado por respuestas externas** (no se puede pagar todavía, pero pesa):

| Deuda | Espera | Riesgo mientras tanto |
|---|---|---|
| Vender con registro INVIMA vencido o cancelado: el motor no lo impide (doc 03 §5, pendiente 1) | Asesoría legal: qué estados de `estado_registro` permiten vender | Alto: es un riesgo sanitario, aunque hoy no hay venta en línea |
| Unidad del precio máximo regulado (R05) | Asesoría legal | Bajo mientras no se venda fraccionado |
| Publicidad de medicamentos de venta libre y `precio_anterior` | Asesoría legal | Ninguno: el motor ya niega del lado seguro |

## Plan, junto con el trabajo del sprint 2

1. **Primer día:** CI (#1). Es lo que hubiera detectado los 9 avisos, y protege todo lo demás. Incluir `composer audit` en el job.
2. **Con las primeras pantallas de M04:** `auditoria` (#4), `correlation_id` (#8), validación de quién recibe (#13), recepción técnica completa (#7), slug y `created_by` (#14), producto borrado (#6).
3. **Con las alertas de vencimiento:** el camino de los lotes no vendibles (#5).
4. **Antes de M05 y M13:** códigos de barras para lo no farmacéutico (#11).
5. **Antes del primer despliegue:** usuarios de MySQL y runbook (#2).
6. **Con M01 y M10:** política de contraseñas (#9) y "registro vigente" en `Shared` (#10).

## Lo que este sprint dejó bien pagado

Para no inflar la deuda: hay cosas que se hicieron caras a propósito y no hay que volver a mirar.

- **Las fronteras se verifican solas** (pruebas de arquitectura): nadie importa el modelo de otro módulo sin que la suite falle.
- **Las pruebas corren en MySQL 8.4**, con una guarda que impide borrar la base de desarrollo, y la concurrencia se prueba con procesos reales.
- **La base hace cumplir lo crítico**: movimientos inmutables por triggers, stock nunca negativo por CHECK, tenancy por claves compuestas.
- **Cada regla tiene su mutación**: en el sprint se corrieron más de 120, y las que sobrevivieron revelaron pruebas que medían otra cosa.
