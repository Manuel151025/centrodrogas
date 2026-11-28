# Centrodrogas — Contexto del proyecto

Plataforma de e-commerce para la droguería Centrodrogas (Florencia, Caquetá). El propietario, administrador y regente farmacéutico son la misma persona. Es el negocio de la familia: el objetivo es que la droguería venda más, no ganar un premio de ingeniería.

**La documentación está en `docs/`. Léela antes de proponer cambios de arquitectura.**

| Doc | Qué contiene |
|---|---|
| `01-documento-maestro.md` | Visión, alcance, actores, restricciones legales, hoja de ruta |
| `02-guia-entrevista-propietario.md` | Levantamiento de requisitos (histórico) |
| `03-arquitectura-y-modelo-de-datos.md` | Módulos, fronteras, modelo de datos, motor de reglas |
| `04-especificacion-modulos.md` | Los 18 módulos con requisitos y criterios de aceptación |
| `06-revision-privacidad-identidad.md` | Auditoría de privacidad del módulo Identidad *(no está en el repositorio: ver doc 07, deuda #3)* |
| `07-deuda-tecnica.md` | Deuda técnica priorizada; se actualiza al cerrar cada sprint |
| `08-diagramas.md` | Modelo de datos, venta FEFO, estados del pedido, arquitectura y despliegue (Mermaid) |
| `09-historias-de-usuario.md` | Historias de usuario por sprint, con criterios Dado/Cuando/Entonces y trazabilidad a RF, reglas y deuda |
| `10-sistema-de-diseno.md` | Tokens (color con contraste medido, tipografía, espacio), componentes y patrones que la norma condiciona. Código en `resources/css/` |
| `11-despliegue.md` | Runbook del despliegue en Dokploy: servicios, usuarios de MySQL, variables, primera vez, verificación y cómo volver atrás |

---

## Stack real instalado

- **Laravel 12** sobre **PHP 8.4** (en local va aparte del PHP de XAMPP, en `C:\Users\manue\herramientas\php84`, primero en el PATH de la terminal de VS Code) · **MySQL 8.4** (local en el puerto **3307**; el MariaDB de XAMPP sigue en 3306 y no se usa aquí)
- **Blade + Livewire 4 + Alpine.js + Bootstrap 5** — no SPA, no build complejo
- `spatie/laravel-permission` · Pest con `pest-plugin-arch` · Pint
- Redis en producción para cache, sesiones y colas; en local, drivers de base de datos
- Despliegue: Docker + Dokploy en VPS Hostinger, con `mysql:8.4`; delante, el nginx del sistema con certbot (no Traefik: doc 11 §2.3)
- Idioma del código, la base de datos y la interfaz: **español**

> Convenciones de **Livewire 4 y Laravel 12**. Si una guía o un ejemplo usa API de Livewire 3, adáptalo.

---

## Reglas normativas — lo más importante del proyecto

Este no es un ecommerce normal. La ley colombiana condiciona el diseño. **Las reglas que deciden si algo se permite viven en `app/Modules/Dispensacion/MotorReglasDispensacion.php` y cada una tiene prueba unitaria con caso positivo y negativo.** Las que dependen del estado del inventario las aplica Inventario: el orden FEFO de R12 y el cálculo de lo disponible que R06 compara, en un solo predicado (`Inventario/Consultas/LotesVendibles`). Cuántos días de vida útil exige R12 lo decide el motor.

| Regla | Qué obliga |
|---|---|
| R01 | Los medicamentos de **control especial nunca** se publican ni entran al carrito web. Bloqueo en el dominio, no en la vista |
| R02 | Un producto **bajo fórmula** solo queda en un pedido si hay fórmula **validada** que lo respalde |
| R03 | Los medicamentos bajo fórmula **no se exhiben**: ni portada, ni categorías navegables, ni destacados, ni promociones. Solo aparecen si el usuario los busca escribiendo. *El motor lo aplica a todo medicamento, también de venta libre (decisión del propietario y lado seguro hasta la revisión legal de su publicidad)* |
| R04 | La ficha pública de un medicamento solo puede mostrar: foto de la cara principal, principio activo, concentración, forma farmacéutica, marca, presentación, registro sanitario y precio. **Prohibido decir para qué sirve** |
| R05 | El precio no puede superar `precio_maximo_regulado` |
| R06 | No se vende por encima de `stock - stock_reservado` |
| R07 | La cantidad dispensada no puede exceder la prescrita |
| R08 | Una fórmula vencida no sustenta pedidos |
| R09 | Solo un usuario con registro sanitario vigente puede aprobar fórmulas |
| R10 | Los productos con cadena de frío no salen a domicilio (solo retiro en tienda) |
| R11 | El sitio muestra datos del establecimiento y enlace a la Entidad Territorial de Salud |
| R12 | FEFO: se despacha primero el lote que vence primero. Lote vencido no se despacha. *A un medicamento le deben quedar 30 días (decisión del regente); lo demás, hasta la víspera. Lo que no se podría vender tampoco se recibe por compra; el inventario inicial lo registra como no apto, para la baja (ADR-16)* |

Normas de origen: Resolución 1896 de 2023, Resolución 1403 de 2007, Resolución 1478 de 2006, Ley 1581 de 2012.

**R03 vive en el motor, no en el enum.** `CondicionVenta` clasifica (`requiereFormula()`, `esControlEspecial()`); decidir si algo se exhibe es una regla regulatoria. Un enum con la regla adentro crea una segunda fuente de verdad que nadie actualiza cuando cambie la resolución.

### Prohibiciones absolutas del producto

- El sistema **nunca** interpreta diagnósticos, sugiere tratamientos ni recomienda medicamentos para un síntoma. Sería ejercicio ilegal de la medicina.
- Ningún ítem extraído por OCR/IA de una fórmula llega al cliente sin aprobación humana.
- El buscador busca productos, **no síntomas**.

---

## Estrategia del catálogo público

La droguería también vende pañales, aseo, cosméticos, dispositivos médicos y bebidas, y **sobre eso no pesa ninguna restricción de exhibición**.

La tienda se construye como una **tienda de cuidado personal y bebé con la droguería detrás**: portada, categorías navegables, promociones y SEO se apoyan en el surtido no farmacéutico; los medicamentos viven en la capa del buscador. Así se cumple la norma sin dejar el sitio sin cara comercial. Pañales es la categoría para arrancar: rotación alta, compra recurrente, ticket bueno.

**Los clientes preferenciales son personas mayores (ADR-14).** La tienda es una **página que se instala** en el celular, con la voz primero: letra grande, pocas opciones y un asistente que escucha y habla. **El asistente ayuda a comprar, no a recetar**: si alguien describe un síntoma, lo comunica con el regente y nunca sugiere un medicamento. El audio no se guarda y el service worker nunca guarda datos personales ni precios.

---

## Estructura: monolito modular por contexto

Organizado **por contexto de negocio, no por tipo técnico**. Cada módulo es dueño de sus datos y su lógica; al resto solo le expone contratos y eventos.

```
app/
├── Modules/
│   ├── Shared/          · enums, value objects, excepciones (PHP puro)
│   ├── Identidad/       · usuarios, roles, personal sanitario, consentimientos
│   ├── Catalogo/        · maestro INVIMA, productos, categorías
│   ├── Inventario/      · lotes, movimientos, FEFO, vencimientos
│   ├── Dispensacion/    · MOTOR DE REGLAS (puro, sin dependencias)
│   ├── Formulas/        · carga, OCR, validación, cotización
│   ├── Pedidos/         · carrito, checkout, máquina de estados
│   ├── Pagos/  Domicilios/  Facturacion/  Mostrador/
│   ├── Notificaciones/  ControlEspecial/  Analitica/
└── Support/             · ModuleServiceProvider base, tenancy, auditoría, logging
```

Cada módulo crea sus carpetas (`Contracts/ Actions/ Models/ Data/ Events/ Listeners/ Livewire/ Http/ Policies/ Database/ Providers/ Tests/`) **cuando tengan su primer archivo**. Nada de carpetas vacías con `.gitkeep`. `Database/Factories` va con mayúscula: PSR-4 en Linux lo exige.

**`Shared` y `Dispensacion` no tienen ServiceProvider.** Son PHP puro: no registran nada y extender un `ServiceProvider` rompería su pureza. El motor se resuelve por autowiring.

### Las 4 reglas de dependencia — esto ES la arquitectura

1. **`Shared` no depende de nadie** y es PHP puro: ni `Illuminate`, ni Carbon, ni ninguna librería.
2. **Ningún módulo importa el `Model` de otro módulo.** Si Pedidos necesita un precio, pide `ConsultaCatalogo`, no `Producto::find()`.
3. **Ningún módulo llama a otro para que haga algo después.** Emite un evento. Pedidos no llama a Notificaciones: publica `PedidoConfirmado`.
4. **`Dispensacion` es puro:** recibe DTOs, devuelve un veredicto. No toca base de datos, ni HTTP, ni el reloj.

El DTO que un módulo expone va en `Contracts/`, no en `Data/`: es lo único que otro módulo puede importar. La excepción es el motor: cualquier módulo puede usar `MotorReglasDispensacion` directamente (doc 03 §3.4, regla 4).

### El motor no lee el reloj

`Dispensacion` usa `DateTimeImmutable`, nunca Carbon ni `now()`. **El "ahora" entra como parámetro.** R08 se vuelve una comparación pura, probable sin congelar el tiempo. Hay una regla de arquitectura que recorre el árbol sintáctico y lo verifica, incluso con alias.

### Las fronteras se verifican solas

`tests/Arquitectura/FronterasTest.php`. **Si rompes una frontera, la suite falla.** No las desactives: si una prueba de arquitectura estorba, la conversación es sobre el diseño, no sobre la prueba.

La pureza se expresa con **`toOnlyUse`** (lista blanca), no con listas negras: una lista negra de namespaces concretos no ve `collect()` ni `now()`, y además tarda 11–19 s contra 0,3 s. Las reglas de forma se arman con las carpetas que existen, no con comodines, porque un comodín revienta cuando la carpeta aún no está.

---

## Disciplina de código

1. **Controladores y componentes Livewire delgados.** Reciben, delegan a un Action, responden. Si un método pasa de ~40 líneas, hay lógica mal ubicada.
2. **Sin repositorios sobre Eloquent.** Los modelos son la capa de persistencia. Un repositorio solo si hay razón concreta.
3. **Toda integración externa detrás de una interfaz**: `PasarelaDePago`, `LectorDeFormulas`, `ProveedorFacturacion`, `CanalNotificacion`.
4. **Nada que tarde más de 1 segundo** ocurre en el ciclo petición–respuesta. Va a una cola.
5. **Los eventos se despachan después del commit** (`DB::afterCommit()`). Nunca anunciar algo que puede revertirse.
6. **Ninguna llamada HTTP externa dentro de una transacción.**
7. **Tenancy que falla cerrada:** sin droguería actual, consultar lanza excepción. Nunca mostrarlo todo por defecto.
8. **Tablas inmutables** (solo INSERT): `movimientos_inventario`, `pedido_estados`, `formula_auditoria`, `auditoria`.
9. **Concurrencia:** 3 cajas venden simultáneamente. El descuento de stock va en transacción con `lockForUpdate()` sobre el lote (FEFO). Las ediciones desde el panel usan bloqueo optimista con `version`.
10. **Idempotencia:** webhooks (`eventos_pasarela.evento_id` único), jobs (comprobar el efecto antes de aplicarlo), notificaciones (`clave_idempotencia`).
11. **El estado del pedido solo lo cambia `MaquinaEstadosPedido`.** Nunca asignar `$pedido->estado` directamente.
12. **Una devolución de cliente son dos movimientos:** `devolucion_cliente` (+1 a lote `bloqueado`) y `baja_devolucion` (−1). Un medicamento que salió del establecimiento no vuelve a la venta.
13. Dinero en `decimal(12,2)`. Nunca float.
14. `softDeletes` en catálogo, productos, usuarios y pedidos. **Nunca** en tablas inmutables. Supresión ≠ soft delete.
15. Cada petición lleva un `correlation_id` que viaja por logs, jobs, movimientos y auditoría.
16. Toda clave foránea con índice y `onDelete` explícito.

---

## Convenciones

- Tablas en plural y en español; columnas en `snake_case`, en español.
- Enums de dominio como PHP enums respaldados por `string`.
- `declare(strict_types=1)` en `Modules/Shared` y `Modules/Dispensacion`. En el esqueleto de Laravel, no.
- Actions en imperativo (`ActivarProductoDesdeMaestro`), `final`, con `handle()` como único método público.
- Componentes Livewire **como clases** (`--class`), no con el PHP dentro del `.blade.php`.
- Los mensajes de error y la interfaz, en español.

---

## Seguridad y datos sensibles

Una fórmula médica es **dato sensible de salud** bajo la Ley 1581 de 2012.

- Imágenes de fórmulas: disco privado, nombre aleatorio, **cifradas en reposo**, URL firmada de 5 minutos.
- Solo director técnico y administrador acceden a esas imágenes.
- **El contenido de una fórmula jamás aparece en logs**, ni en notificaciones (esas solo enlazan a la plataforma).
- Consentimiento explícito, versionado y **por finalidad**: usar datos de salud para algo nuevo exige consentimiento nuevo.
- Supresión real: anonimización irreversible que libera correo y teléfono, no un `deleted_at`.
- Titular de cuenta solo con documento de adulto (CC, CE, pasaporte, PPT). La TI puede aparecer como documento del paciente en una fórmula, nunca como titular.
- `numero_documento` cifrado, con hash indexado para buscar sin descifrar.
- Purga automática de fórmulas al cumplirse `purgar_at`.
- Usuario de MySQL propio de la aplicación en producción, nunca `root`.

---

## Pruebas

| Nivel | Qué cubre |
|---|---|
| **Arquitectura** | Fronteras entre módulos, pureza del dominio, forma de las clases |
| **Unitarias** | Reglas R01–R12, máquina de estados, FEFO, cálculos |
| **Integración** | Actions completos con base de datos y transacciones — **en MySQL, no en SQLite** |
| **Feature (HTTP)** | Rutas y autorización por rol |
| **Concurrencia** | Dos procesos comprando la última unidad; nunca stock negativo |

**Las pruebas de integración corren en MySQL.** SQLite compara fechas como texto y deja pasar errores que en producción fallan: ya ocurrió una vez con `>=` contra `>` en una vigencia, con 31 pruebas en verde.

**Una prueba que nunca has visto fallar no sabes si mide algo.** Toda prueba nueva se rompe a propósito, se enseña la suite fallando, y se revierte. Mutar el código es el método: cambiar un operador, invertir una condición, quitar una guarda.

Antes de cerrar cualquier trabajo: `php artisan test` y `./vendor/bin/pint --test`.

---

## Skills: cuándo usar cada una

Invócalas por iniciativa propia cuando toque, sin que te lo pidan. Están listadas en el orden del ciclo de vida.

### Antes de construir

| Skill | Cuándo |
|---|---|
| `engineering:architecture` | El módulo implica una decisión técnica con alternativas reales. Produce un ADR que va al doc 03 |
| `anthropic-skills:seguridad-y-privacidad` | **Antes** de construir cualquier cosa que toque datos personales, autenticación, sesiones, subida de archivos o consentimientos. Antes, no después |
| `legal:compliance-check` | Antes del módulo de fórmulas (M10), del de control especial (M16) y de cualquier función nueva que use datos de salud o muestre medicamentos |
| `engineering:testing-strategy` | Al definir qué probar en un módulo con muchos caminos: fórmulas, pedidos, mostrador |
| `operations:risk-assessment` | Al abrir cada fase, para actualizar el registro de riesgos del doc 01 |

### Mientras construyes

| Skill | Cuándo |
|---|---|
| `anthropic-skills:codigo-solido` | Criterio de calidad al escribir. Si dudas si algo está bien estructurado, consúltala en vez de improvisar |
| `data:sql-queries` · `data:write-query` | Consultas complejas de reportes (M15), FEFO, panel de faltantes |
| `engineering:debug` | Un fallo cuyo origen no es obvio. Reproducir, aislar, diagnosticar — no parchar a ciegas |

### Al cerrar un módulo

| Skill | Cuándo |
|---|---|
| `engineering:code-review` | Siempre, sobre el diff real, antes del commit final del módulo |
| `engineering:tech-debt` | Al cerrar cada sprint, no cada módulo. Qué quedó a medias y cuánto duele |

### Frontend, tienda y paneles (sprints 4 en adelante)

| Skill | Cuándo |
|---|---|
| `design:design-system` | **Antes de la primera pantalla.** Tokens, tipografía, espaciado, componentes. Sin esto, cada pantalla se inventa su propio estilo |
| `anthropic-skills:diseno-distintivo` | Para que la tienda no parezca plantilla de Bootstrap. Es la cara del negocio de tu familia |
| `design:ux-copy` | Todos los textos de la tienda. **Crítico aquí:** la Resolución 1896 prohíbe decir para qué sirve un medicamento, así que las fichas, los avisos de fórmula y los estados vacíos tienen trampa legal |
| `design:accessibility-review` | Antes de cerrar cada pantalla pública. Contraste AA, 16px, botones ≥44px — clientela adulta mayor |
| `design:design-critique` | Cuando una pantalla esté lista y quieras una segunda opinión antes de darla por buena |
| `dataviz` | Panel de reportes (M15), tablero de vencimientos, panel de faltantes. Antes de escribir la primera línea de gráfica |

### Documentación y proceso

| Skill | Cuándo |
|---|---|
| `engineering:documentation` | Historias de usuario por módulo, README, documentación técnica, manual del mostrador |
| `operations:process-doc` | Documentar el proceso real: dispensación, alistamiento, cierre de caja. Sirve para capacitar al personal y para la formalidad académica |
| `operations:runbook` | Procedimientos de operación: respaldo y restauración, worker caído, fórmula atascada, despliegue manual |

### Despliegue y producción

| Skill | Cuándo |
|---|---|
| `engineering:deploy-checklist` | Antes de cada despliegue a producción. Sin excepción |
| `engineering:incident-response` | Algo se cayó en producción. Triage, comunicación, postmortem sin culpables |

**No son para este proyecto:** las de ventas, finanzas, PDF y las de productividad. No les inventes un uso.

---

## Documentación que debe existir al terminar

Lo que ya está: docs 01, 02, 03, 04 y 06. Lo que falta, y cuándo producirlo:

| Documento | Cuándo | Con qué skill |
|---|---|---|
| **Historias de usuario por módulo** | Al abrir cada sprint, para el módulo que toca | `engineering:documentation` |
| **README del repositorio** | ✅ Sprint 1 · actualizar al cerrar cada sprint | `engineering:documentation` |
| **Diagramas** — MER, flujo de estados, arquitectura, despliegue | ✅ Sprint 1 (`docs/08`) · actualizarlos por sprint | — |
| **Política de tratamiento de datos** y términos | Antes de que exista el primer registro de usuario real | `legal:compliance-check` |
| **Manual del mostrador** | Antes de capacitar al personal (sprint 6) | `operations:process-doc` |
| **Runbook de operación** | Antes del primer despliegue | `operations:runbook` |
| **Doc 05 — propuesta y costos** | Cuando haya demo que mostrar (fin del sprint 4) | — |

---

## Método de trabajo

Esto no es estilo: es lo que ha estado encontrando los errores caros.

**1. Un paso a la vez, con checkpoint.** Terminas una pieza, te detienes, reportas y esperas visto bueno. No avanzar tres pasos de una, aunque se pueda.

**2. Al reportar, separa lo que hiciste de lo que decidiste.** Las decisiones propias, las desviaciones respecto al documento y lo pendiente van explícitas, no enterradas. Si el documento está mal, dilo — ya pasó varias veces y encontrarlo es parte del trabajo.

**3. Demostrar, no declarar.** Ver la sección de pruebas. Mutar el código es el método.

**4. Revisión con contexto limpio antes de cerrar un módulo.** Quien escribió el código es mal juez de su propio código. Antes del commit final, lanza un subagente o abre una sesión limpia con el encargo explícito de **buscarle fallas**, no de confirmar que está bien. Preguntas que han valido: ¿esta regla está escrita en dos lugares? ¿este campo editable decide algo que no debería? ¿esta prueba pasa por la razón correcta? ¿este resultado sería distinto en MySQL?

**5. Invoca las skills que correspondan** según la tabla de arriba, por iniciativa propia.

**6. Trabajo en rama, commit por paso aprobado.** Poder devolverse un paso sin perder nada vale más de lo que cuesta.

**7. Mantén al día la tabla de abajo y los documentos de `docs/`.** Es lo primero que se lee al retomar el proyecto.

---

## Dónde vamos

| Sprint | Qué | Estado |
|---|---|---|
| 1 | Estructura modular, enums de Shared | ✅ |
| 1 | Pruebas de arquitectura (`FronterasTest.php`) | ✅ |
| 1 | Módulo `Identidad` + consentimientos versionados | ✅ |
| 1 | Módulo `Catalogo` + contrato `ConsultaCatalogo` | ✅ |
| 1 | Identidad: `numero_documento` cifrado y declaración de mayoría de edad | ✅ |
| 1 | Módulo `Inventario` (FEFO, concurrencia) | ✅ |
| 1 | Módulo `Dispensacion` (R01–R06 con pruebas) | ✅ |
| 1 | Seeder de roles, permisos y administrador | ✅ |
| 1 | Vida útil mínima de 30 días en un solo predicado de "vendible" | ✅ |
| 1 | Cierre del sprint: deuda técnica, README y diagramas | ✅ |
| 2 | Integración continua con MySQL 8.4 y `composer audit` (doc 07, deuda #1) | ✅ |
| 2 | Apertura del sprint: riesgos (doc 01 §13.2) e historias de usuario de M03 y M04 (doc 09) | ✅ |
| 2 | HU-00 · bitácora `auditoria` y `correlation_id` (doc 07 #4 y #8) | ✅ |
| 2 | HU-03.1 · importar el maestro del INVIMA (lo sin clasificar no se vende) | ✅ |
| 2 | Sistema de diseño antes de la primera pantalla (doc 10) | ✅ |
| 2 | HU-00b · ingreso del personal con Fortify y dos pasos obligatorios (ADR-13) | ✅ |
| 2 | HU-03.2 · clasificar un medicamento (primera pantalla del panel) | ✅ |
| 2 | HU-03.3 · buscar en el maestro, tolerante a errores | ✅ |
| 2 | HU-04.1 · activar un medicamento desde el maestro (solo el administrador, categoría oculta) | ✅ |
| 2 | HU-04.2 · crear un producto no farmacéutico (aviso si parece medicamento, categorías iniciales) | ✅ |
| 2 | HU-04.3a · proveedores y su autorización por el regente | ✅ |
| 2 | HU-04.3 · recibir mercancía: acta de recepción técnica inmutable y actas consultables (ADR-15) | ✅ |
| 2 | HU-03.4 · códigos de barras aprendidos por droguería, asociados al registrar la recepción | ✅ |
| 2 | HU-04.4 · cambiar el precio, lista y ficha de productos con histórico (bitácora) | ✅ |
| 2 | HU-04.5 · publicar y destacar por el motor; lo que deja de cumplir sale solo de la tienda | ✅ |
| 2 | HU-04.6 · ajustar el inventario por conteo: diferencia sobre el lote bloqueado, dos conteos a la vez se rechazan, control especial y por clasificar solo el regente | ✅ |
| 2 | HU-04.7 · vencimientos: alertas desde el último día de venta, fuera de la venta y baja con acta del gestor (solo el regente), mensaje del mostrador | ✅ |
| 2 | HU-04.8 · stock mínimo: nace `existencias`; alerta en el mínimo o por debajo, contando solo lo vendible | ✅ |
| 2 | HU-04.9 · retirar un producto: no con unidades vendibles; sus lotes salen de la venta y lo que quede va a baja | ✅ |
| 2 | HU-03.5 · actualizar el maestro cada mes: avisos al regente por cambio de estado o ausencia; programado el día 5 | ✅ |
| 2 | Despliegue (doc 11): en producción en `centrodrogas.manuelcardenas.online` (Dokploy, detrás del nginx del VPS), copias diarias cifradas en B2 con restauración probada | ✅ |
| 2 | HU-03.6 · referencias locales del maestro: las crea el regente, clasificadas, solo de su droguería; fusión cuando el INVIMA trae su CUM | ✅ |
| — | Propuesta y prototipo del asistente para personas mayores; decidido: página que se instala (ADR-14) | ✅ |
| 2 | M03 + M04 · catálogo maestro, productos, lotes, vencimientos (doc 09, HU-03.x y HU-04.x). Sprint cerrado el 19 de noviembre de 2026; deuda en doc 07 | ✅ |
| 3 | PHP 8.4 en desarrollo, CI e imagen (doc 07 #18) | ✅ |
| 3 | Apertura del sprint: riesgos (doc 01 §13.3) e historias de M05 (doc 09) | ✅ |
| 3 | Monitoreo: UptimeRobot (`/up` y `/login`) y Healthchecks.io para la copia diaria (doc 07 #21) | ✅ |
| 3 | HU-05.1 · subir una lista (.xlsx o .csv) y ver cómo quedaría: revisada contra zip bombas, XXE y fórmulas; nunca crea inventario | ✅ |
| 3 | HU-05.2 · qué hace cada fila: análisis en la cola por tramos, emparejar con el maestro (CUM, código, referencias locales), duplicados, y revisión de todo lo que parezca medicamento | ✅ |
| 3 | HU-05.3 · importar en la cola con las acciones del panel: cada fila en su transacción, nada se pisa si cambió después del análisis, reporte en Excel y listas recientes | ✅ |
| 3 | HU-05.4 · deshacer una importación en las 24 horas siguientes: retira, devuelve precios y quita códigos con las acciones del panel; lo que cambió o tuvo inventario después no se toca | ✅ |
| 3 | HU-05.5 · el mapeo de cada proveedor: la última lista importada es su plantilla; la siguiente llega con las columnas por nombre y lo que cambió se señala, no se adivina | ✅ |
| 3 | HU-05.7 · inventario inicial: actas que firma el regente mientras está abierto, y un cierre para siempre (ADR-16); lo vencido queda para la baja | ✅ |
| 3 | M05 · carga masiva: Excel/CSV del proveedor y alta por código de barras con el celular (las fotos con IA, con M10; decisión del 22-11-2026). Sprint cerrado el 28 de noviembre de 2026 sin HU-05.6 (la cámara) ni las actualizaciones menores (doc 07 #29), que necesitan al usuario; deuda en doc 07 | ◐ |
| — | **Hallazgo del 28-11-2026: la droguería ya usa Magister** para el mostrador y el inventario, en dos computadores. El sprint 4 espera la decisión del propietario: reemplazarlo, sincronizar o por etapas (doc 07) | ◻ |
| 4 | M06 + M07 · tienda pública como página instalable con asistente de voz (ADR-14) y checkout — **aquí ya hay demo mostrable** | ◻ |
| 5 | M08 + M09 · pagos y pedidos | ◻ |
| 6 | M13 · mostrador con concurrencia real | ◻ |
| 7 | M10 · fórmulas con OCR y validación | ◻ |

**Deuda conocida**

- En multi-droguería, los clientes quedarían visibles entre droguerías. Cuando llegue ese momento hace falta un pivote `cliente_drogueria`: la cuenta global, la visibilidad no. Además, los roles de spatie son globales (`teams` apagado): un director técnico de una droguería con el registro vencido podría frenar el seeder de todas.
- Cuando llegue R09, la definición de "registro vigente" quedará en dos lugares. Ese segundo caso justifica moverla a un value object en `Shared`.

---

## Comandos frecuentes

```bash
php artisan migrate:fresh --seed     # reconstruir BD de desarrollo (exige DROGUERIA_NOMBRE, _RAZON_SOCIAL y _NIT en el .env)
php artisan db:seed --force          # en cada despliegue: droguería inicial y roles base, idempotente
php artisan identidad:crear-administrador  # una vez, en terminal interactiva: la cuenta del administrador
php artisan catalogo:importar-maestro --ahora  # maestro de medicamentos desde el INVIMA (datos.gov.co); sin --ahora va a la cola
php artisan catalogo:reindexar       # reconstruye el índice del buscador del maestro (una vez, si el maestro existía antes del buscador)
php artisan test                     # suite completa, en MySQL (base centrodrogas_testing)
# una sola vez por máquina: CREATE DATABASE centrodrogas_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
php artisan test --filter=Motor      # reglas de dispensación
php artisan test tests/Arquitectura  # fronteras entre módulos
php artisan test tests/Concurrencia  # cajas concurrentes con procesos reales (~15 s)
php artisan queue:work               # worker de colas
php artisan pail                     # logs en vivo
./vendor/bin/pint                    # formateo
composer audit                       # vulnerabilidades en dependencias
```

---

## Cómo trabajar en este repo

- Entrega el **archivo completo** cuando muestres un cambio, no un diff parcial.
- Antes de crear una tabla o un módulo, revisa si ya está en `docs/03` o `docs/04` y respeta esos nombres.
- Si una decisión contradice la documentación, dilo y propón actualizar el documento — no la contradigas en silencio.
- **No abstraigas "por si acaso".** Cada abstracción sin usuario real es deuda. Se abstrae cuando aparece el segundo caso. El doc 03 §13 lista lo que deliberadamente NO se hace aquí (microservicios, event sourcing, CQRS, SPA, Kubernetes): si vas a proponer algo de esa lista, argumenta contra ese apartado primero.
- **El criterio de fondo:** una decisión de arquitectura se justifica por un problema que ya existe o que la norma obliga a prever. Todo lo demás es peso muerto que hay que cargar cada día.