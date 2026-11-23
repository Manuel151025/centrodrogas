# Centrodrogas — Deuda técnica

**Documento:** 07 · **Corte:** cierre del sprint 2 · **Fecha:** 19 de noviembre de 2026 · *(primer corte: cierre del sprint 1, 12 de noviembre)*
**Depende de:** 03 — Arquitectura y Modelo de Datos (los pendientes de cada historia) y 11 — Despliegue (§7)
**Se actualiza:** al cerrar cada sprint, con la skill `engineering:tech-debt`.

Este documento no repite los pendientes del doc 03: los junta, los clasifica y les pone orden. Lo que es **funcionalidad que todavía no se construyó** (la tienda, el carrito, las fórmulas) no es deuda; deuda es lo que **ya existe y quedó a medias**, o lo que el diseño **prometió y no está**.

## Cómo se prioriza

Cada ítem se puntúa de 1 a 5 en **impacto** (cuánto frena el trabajo o el negocio), **riesgo** (qué pasa si no se arregla) y **esfuerzo** (cuánto cuesta arreglarlo). Prioridad = (impacto + riesgo) × (6 − esfuerzo). Más alto, antes.

## Inventario

| # | Deuda | Tipo | Imp. | Riesgo | Esf. | **Prio.** | Cuándo |
|---|---|---|---|---|---|---|---|
| 1 | ✅ *Pagada el 13 de noviembre de 2026: `.github/workflows/ci.yml` corre en cada push; el primer build salió en verde.* ~~**No hay integración continua.**~~ El doc 03 §12 promete `pint --test → pest → build` en cada push y que sin suite en verde no se despliega, pero no existe ningún workflow. Entre el cierre del paso 7 y este corte aparecieron **9 avisos de seguridad** (Livewire, Symfony) que nadie vio hasta que se corrió `composer audit` a mano. Necesita un job con `mysql:8.4` y la base `centrodrogas_testing` | Infraestructura | 4 | 5 | 2 | **36** | Primer día del sprint 2 |
| 2 | ✅ *Pagada en el despliegue (doc 11 §2.2): `centrodrogas_migrador` solo en el servicio `migrar`, `centrodrogas_app` solo con datos.* ~~**Usuarios de MySQL para producción.**~~ Con `log_bin` activo, crear los triggers de `movimientos_inventario` sin SUPER falla (error 1419): `migrate --force` fallaría en el despliegue o alguien terminaría usando `root`. Hacen falta un usuario de migración y otro de ejecución, en el runbook (doc 03 §6.5 #7) | Infraestructura | 3 | 5 | 2 | **32** | Antes del primer despliegue |
| 3 | **Documentación que no coincide con el repositorio.** El CLAUDE.md lista un doc 06 de privacidad que no está en `docs/`, y el doc 05 que existe (`05-arranque-claude-code.md`) no es la "propuesta y costos" que el CLAUDE.md planea como doc 05. No había README ni diagramas *(se resuelven en este cierre)* | Documentación | 3 | 2 | 1 | **25** | Este cierre (README, diagramas); el 05 y el 06, el propietario |
| 4 | ✅ *Pagada en HU-00 (sprint 2): `auditoria` inmutable y `Bitacora::registrar()`; `BloquearLote` audita cada alerta (doc 03 §6.2).* ~~**No existe la bitácora inmutable `auditoria`**~~ (RF02-05, doc 03 §6.2). Hoy no queda rastro inmutable de quién bloqueó un lote (solo el primer motivo, en columnas editables), de los cambios de rol o permiso, ni de los cambios de precio. Varias reglas del doc 03 la suponen | Arquitectura | 4 | 4 | 3 | **24** | Sprint 2, antes de las pantallas de M04 |
| 5 | ✅ *Pagada en HU-04.7: alertas desde el último día de venta, lista «fuera de la venta» y baja con acta.* ~~**Lotes que salen de la venta por vida útil no tienen camino.**~~ Al quedarles menos de 30 días, un medicamento sale del FEFO y de la disponibilidad sin movimiento ni cambio de estado; nada lo lleva a devolución o baja, y el mostrador solo ve "no hay unidades". Las alertas de RF04-08 (90/60/30) deben contarse desde el corte (doc 03 §6.5 #15) | Código | 4 | 4 | 3 | **24** | Sprint 2 (alertas de vencimiento) |
| 6 | ✅ *Pagada en HU-04.9: `LotesVendibles` solo cuenta productos vigentes.* ~~**Un producto borrado se sigue vendiendo en el mostrador.**~~ El propietario decidió que no; hoy no hay camino que borre productos, pero cuando lo haya `LotesVendibles` debe excluirlo (doc 03 §6.5 #17) | Código | 2 | 4 | 2 | **24** | Sprint 2 (con el borrado de M04) |
| 7 | ✅ *Pagada en HU-04.3 (sprint 2): acta de recepción inmutable con lo verificado y el rechazo documentado (ADR-15).* **Recepción técnica incompleta.** No registra temperatura de llegada, estado del empaque, registro INVIMA vigente al recibir ni proveedor autorizado; tampoco el rechazo documentado ni la convención de vencimientos de solo mes y año (doc 03 §6.5 #9) | Cumplimiento | 3 | 4 | 3 | **21** | Sprint 2 (M04) |
| 8 | ✅ *Pagada en HU-00 (sprint 2): middleware global, Context de Laravel hacia logs y jobs, y movimientos que lo toman al crearse.* ~~**El `correlation_id` no existe**~~ (CLAUDE.md, regla 15). La columna de movimientos queda nula; no hay middleware ni propagación a logs y jobs | Código | 2 | 3 | 2 | **20** | Con la primera ruta (sprint 2) |
| 9 | *Medio pagada (HU-00b): `Password::defaults()` exige 12 caracteres y la usa el restablecimiento de contraseña; falta que `CrearAdministrador` la use en vez de su propia constante.* **Dos reglas de contraseña a punto de nacer.** El administrador exige 12 caracteres dentro de su excepción; el registro de clientes (M01) traerá la suya. Una sola política (`Password::defaults()`), con variante para el personal | Código | 2 | 2 | 1 | **20** | Con M01 |
| 10 | **"Registro sanitario vigente" en dos lugares** cuando llegue R09: hoy vive en Identidad (RF02-04); el motor la necesitará para validar fórmulas. Moverla a un value object en `Shared` con el segundo uso | Código | 2 | 3 | 2 | **20** | Con R09 (M10) |
| 11 | ✅ *Pagada en HU-03.4 (sprint 2): un código apunta al maestro o al producto.* **`codigos_barras` solo apunta al maestro**, y los pañales tienen EAN y no tienen maestro: el mostrador no podría escanearlos (doc 03 §6.4 #3) | Arquitectura | 4 | 2 | 3 | **18** | Antes de M05 y M13 |
| 12 | ✅ *Pagada el 19 de noviembre de 2026: `ContrasenaSinEcoTest` anota cada pregunta del comando con una salida propia y exige que la contraseña vaya oculta (`Question::isHidden`); cambiar `secret()` por `ask()` la hace fallar.* ~~**La prueba de "contraseña sin eco" no verifica que no haya eco.**~~ `expectsQuestion` no distingue `secret()` de `ask()`; la revisión del paso 7 lo encontró y quedó abierto | Pruebas | 1 | 3 | 2 | **16** | Sprint 2 |
| 13 | ✅ *Pagada en HU-04.3: Firmante exige `inventario.registrar_entrada` a quien recibe.* **Quién recibe una entrada no se valida** contra el personal de la droguería: hace falta un contrato de Identidad (doc 03 §6.5 #14) | Código | 2 | 2 | 2 | **16** | Sprint 2 (M04) |
| 14 | ✅ *Pagada en HU-04.2 (sprint 2): el slug es único solo entre los vigentes (columna generada `slug_vigente`) y `created_by` es `NOT NULL`.* ~~**`UNIQUE(drogueria_id, slug)` choca con los borrados**, y `created_by` de productos admite nulo sin que nada lo exija~~ (doc 03 §6.4 #11 y #12) | Código | 2 | 1 | 1 | **15** | Sprint 2 (M04) |
| 15 | ✅ *Pagada el 19 de noviembre de 2026: `laravel/framework` 12.69 → 12.73 (cerraba un aviso de seguridad de severidad baja, CVE-2026-128083) y sus dependencias menores. **Lección:** el job de dependencias del CI estaba en rojo desde HU-00b (13 de noviembre) porque `composer validate --strict` rechaza la versión exacta `"laravel/fortify": "1.31"`; las pruebas y la imagen pasaban, y nadie miró el job. Ahora es `^1.31`, y el despliegue depende de ese job: un rojo ya no pasa inadvertido.* ~~**Actualizaciones menores sin seguridad** pendientes: `laravel/framework` 12.69 → 12.72 y otras cinco | Dependencias | 1 | 2 | 1 | **15** | Con el CI (#1) |
| 16 | **La aritmética del movimiento la verifica el modelo, no la base**: un INSERT escrito a mano la salta (doc 03 §6.5 #11) | Código | 1 | 2 | 3 | **9** | Solo si aparece un camino que escriba sin el modelo |
| 17 | **Multi-droguería**: los clientes serían visibles entre droguerías (pivote `cliente_drogueria`) y los roles de spatie son globales. *Sprint 2:* el comando programado del INVIMA necesitaría `--nit`, y la bitácora de los cambios del maestro queda en la droguería que importa | Arquitectura | 1 | 1 | 4 | **4** | Cuando exista la segunda droguería |

### Lo nuevo del sprint 2

| # | Deuda | Tipo | Imp. | Riesgo | Esf. | **Prio.** | Cuándo |
|---|---|---|---|---|---|---|---|
| 18 | ✅ *Pagada el 22 de noviembre de 2026: PHP 8.4 en desarrollo (aparte del de XAMPP), CI e imagen. Solo cambió la versión exigida, sin subir dependencias. 940 pruebas en verde.* ~~**PHP 8.2 deja de recibir parches de seguridad el 31 de diciembre de 2026.**~~ Pasar a 8.3 o 8.4 a la vez en desarrollo, CI e imagen (ADR-01: producción usa la de desarrollo) | Dependencias | 3 | 5 | 2 | **32** | Primera semana del sprint 3 |
| 19 | ✅ *Pagada entre el 19 y el 22 de noviembre de 2026: en producción en `centrodrogas.manuelcardenas.online`, detrás del nginx del VPS y no de Traefik; IP real comprobada, maestro importado y copias diarias cifradas en B2 con la restauración probada (doc 11).* ~~**El despliegue está preparado pero no hecho.**~~ La imagen nunca se construyó en este equipo (Docker Desktop cerrado); la construye el CI desde el commit 688410f. Falta configurar Dokploy (lo hace el propietario, doc 11 §2) y la primera verificación (§5) | Infraestructura | 4 | 4 | 2 | **32** | Apenas el propietario configure Dokploy |
| 20 | **Sin correo:** la recuperación de contraseña por enlace está apagada (`MAIL_MAILER=log`); el administrador la restablece en la terminal (`identidad:restablecer-contrasena`). Hace falta un SMTP con el dominio verificado (doc 11 §7 #1) | Infraestructura | 3 | 3 | 1 | **30** | Antes de la demo (sprint 4) |
| 21 | ✅ *Pagada el 22 de noviembre de 2026: UptimeRobot vigila `/up` (la app) y `/login` (la base y las sesiones) cada 5 minutos; Healthchecks.io avisa si la copia diaria no termina antes de las 4:00 a. m. o si falla. Los avisos van al correo del desarrollador (doc 11 §5.1).* ~~**Sin monitoreo:**~~ nadie se entera si `/up` deja de responder o si falla un job, salvo el panel del regente para la importación del INVIMA (doc 11 §7 #5) | Infraestructura | 3 | 4 | 2 | **28** | Con el primer despliegue |
| 22 | ✅ *Pagada el 19 de noviembre de 2026: `CambiarPrecio` y `PublicarProducto` bloquean primero el maestro, como el resto. `tests/Concurrencia/BloqueoMaestroProductoTest.php` reproduce el deadlock (error 1213) con el orden viejo y lo descarta con el nuevo.* ~~**Orden de los bloqueos entre producto y maestro.**~~ `CambiarPrecio` y `PublicarProducto` bloquean el producto y luego el maestro; `ClasificarMedicamento` y la fusión de una local, el maestro y luego los productos. Dos operaciones cruzadas podrían chocar en un deadlock (los reintenta la transacción, pero no está medido). Probarlo con procesos reales y unificar el orden (lo señaló la revisión de HU-03.6) | Código | 2 | 3 | 2 | **20** | Sprint 3 |
| 23 | ✅ *Pagada el 19 de noviembre de 2026: la activación marca «Referencia local» y no deja activar una que el INVIMA ya trae (lo hace cumplir la acción).* ~~**El buscador no distingue una referencia local de una del INVIMA**~~, y una local con propuesta de fusión pendiente sigue apareciendo al activar (doc 03, HU-03.6 #2) | Código | 2 | 2 | 2 | **16** | Con las pantallas del maestro |
| 24 | **Si el catálogo falla cerrado** (un medicamento sin su maestro), el inicio del panel también falla, porque sus tarjetas consultan el catálogo (doc 03, HU-04.7 #3) | Código | 1 | 3 | 2 | **16** | Si pasa |
| 25 | **La recepción no bloquea el producto:** retirarlo en el mismo instante deja un lote fuera de la venta (aceptado); con código de barras, la recepción se deshace entera con un mensaje del código (doc 03, HU-04.9 #3) | Código | 1 | 2 | 1 | **15** | Si pasa |
| 26 | **CSP de scripts con nonce:** las cabeceras cubren marcos, formularios y objetos; los scripts en línea de Livewire y Alpine, no (doc 11 §7 #4) | Seguridad | 2 | 3 | 3 | **15** | Con la tienda (sprint 4) |
| 27 | ✅ *Pagada el 19 de noviembre de 2026.* ~~**Accesibilidad:** las opciones (radios) de la ficha de clasificación no llevan `name` ni el error enlazado~~ | Accesibilidad | 1 | 1 | 1 | **10** | Con la próxima pantalla del maestro |
| 28 | **El índice de palabras** guarda también las locales de otras droguerías y las fusionadas: no se muestran, pero ocupan candidatos del buscador (doc 03, HU-03.6 #4) | Código | 1 | 1 | 2 | **8** | Si se nota |

**Bloqueado por respuestas externas** (no se puede pagar todavía, pero pesa):

| Deuda | Espera | Riesgo mientras tanto |
|---|---|---|
| Vender con registro INVIMA vencido o cancelado: el motor no lo impide (doc 03 §5, pendiente 1) | Asesoría legal: qué estados de `estado_registro` permiten vender | Alto: es un riesgo sanitario, aunque hoy no hay venta en línea |
| Unidad del precio máximo regulado (R05) | Asesoría legal | Bajo mientras no se venda fraccionado |
| Publicidad de medicamentos de venta libre y `precio_anterior` | Asesoría legal | Ninguno: el motor ya niega del lado seguro |
| Retención de la bitácora, de los logs de Docker y de `failed_jobs` (que guarda el texto de la excepción) | Asesoría legal | Medio: datos que crecen sin plazo (doc 11 §7 #3 y #6) |
| *Sprint 2:* vender con registro vencido o cancelado sigue abierto, pero ahora el regente se entera (HU-03.5: avisos por cambio de estado o ausencia) y lo ausente ya no se recibe | Asesoría legal | Bajado de alto a medio |

## Plan del sprint 2 (cumplido)

1. **Primer día:** CI (#1). Es lo que hubiera detectado los 9 avisos, y protege todo lo demás. Incluir `composer audit` en el job.
2. **Con las primeras pantallas de M04:** `auditoria` (#4), `correlation_id` (#8), validación de quién recibe (#13), recepción técnica completa (#7), slug y `created_by` (#14), producto borrado (#6).
3. **Con las alertas de vencimiento:** el camino de los lotes no vendibles (#5).
4. **Antes de M05 y M13:** códigos de barras para lo no farmacéutico (#11).
5. **Antes del primer despliegue:** usuarios de MySQL y runbook (#2).
6. **Con M01 y M10:** política de contraseñas (#9) y "registro vigente" en `Shared` (#10).

## Plan, junto con el trabajo del sprint 3

1. **Primera semana:** el primer despliegue (#19, cuando el propietario configure Dokploy), con su monitoreo (#21) y la verificación del doc 11 §5. PHP 8.3 o 8.4 (#18) en una rama aparte, con la suite y la imagen en verde.
2. **Con la carga masiva (M05):** el orden de los bloqueos (#22) con una prueba de concurrencia, y las actualizaciones menores (#15).
3. **Con las pantallas del maestro:** el buscador distingue las locales (#23) y la accesibilidad de la ficha de clasificación (#27).
4. **Antes de la demo (sprint 4):** el correo (#20) y la CSP (#26).

## Lo que este sprint dejó bien pagado

- **Cada historia pasó por una revisión con contexto limpio** antes de cerrarse, y todas encontraron fallas reales que las pruebas no veían: ventas que se descontaban dos veces en un ajuste, un acta que podía decir otras unidades que las entregadas, un deadlock al fijar el primer mínimo, referencias locales que el reindexado borraba del buscador. Se corrigieron antes del commit.
- **La concurrencia se prueba con procesos reales que hacen fila detrás de un lote retenido** (ajustes, ventas, bajas, primer mínimo), no por suerte del reloj.
- **Lo inmutable lo hace cumplir la base**: actas de recepción y de baja, movimientos y bitácora con triggers; los datos del maestro con CHECK.
- **El despliegue nace con su compuerta**: nada llega a producción sin pasar la suite, la auditoría y la imagen, y la aplicación no tiene las credenciales que podrían borrar lo inmutable.

## Lo que el sprint 1 dejó bien pagado

Para no inflar la deuda: hay cosas que se hicieron caras a propósito y no hay que volver a mirar.

- **Las fronteras se verifican solas** (pruebas de arquitectura): nadie importa el modelo de otro módulo sin que la suite falle.
- **Las pruebas corren en MySQL 8.4**, con una guarda que impide borrar la base de desarrollo, y la concurrencia se prueba con procesos reales.
- **La base hace cumplir lo crítico**: movimientos inmutables por triggers, stock nunca negativo por CHECK, tenancy por claves compuestas.
- **Cada regla tiene su mutación**: en el sprint se corrieron más de 120, y las que sobrevivieron revelaron pruebas que medían otra cosa.
