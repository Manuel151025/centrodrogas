# Centrodrogas — Arquitectura y Modelo de Datos

**Documento:** 03 · **Versión:** 2.36 · **Fecha:** 23 de noviembre de 2026 · *v2.36: el inventario inicial con su acta y su cierre (HU-05.7, ADR-16, §6.5)* · *v2.35: recordar el mapeo de cada proveedor (HU-05.5, §6.4)* · *v2.34: deshacer una importación en las 24 horas siguientes (HU-05.4, §6.4)* · *v2.33: importar la lista en la cola, con su reporte (HU-05.3, §6.4)* · *v2.32: qué hace cada fila de una lista (HU-05.2, §6.4)* · *v2.31: subir una lista y ver cómo quedaría (HU-05.1, §6.4)* · *v2.30: PHP 8.4 (ADR-01)* · *v2.29: en el VPS, la app detrás del nginx del sistema y no de Traefik (doc 11 §2.3)* · *v2.28: referencias locales del maestro (HU-03.6, §6.4)* · *v2.27: el despliegue en Dokploy y lo que pedía «antes del primer despliegue» (§12, doc 11)* · *v2.26: el maestro se actualiza cada mes y avisa al regente (HU-03.5, §6.4)* · *v2.25: retirar un producto del catálogo (HU-04.9, §6.4 y §6.5)* · *v2.24: stock mínimo y la tabla `existencias` (HU-04.8, ADR-12, §6.5)* · *v2.23: vencimientos, alertas y baja con acta (HU-04.7, §6.5)* · *v2.22: ajustar el inventario por conteo (HU-04.6, §6.5)* · *v2.21: publicar y destacar un producto (HU-04.5, §6.4)* · *v2.20: cambiar el precio, la lista y la ficha de productos (HU-04.4, §6.4)* · *v2.19: códigos de barras aprendidos por droguería (HU-03.4, §6.4)* · *v2.18: la recepción técnica y su acta (HU-04.3, ADR-15, §6.5)* · *v2.17: la tienda como página instalable con asistente de voz para los mayores (ADR-14)* · *v2.16: proveedores y su autorización por el regente (HU-04.3a, §6.5)* · *v2.15: productos no farmacéuticos, slug vigente y autor obligatorio (HU-04.2, §6.4)* · *v2.14: activar medicamentos desde el maestro (HU-04.1, §6.4)* · *v2.13: el buscador del maestro con su índice de palabras (HU-03.3, §6.4)* · *v2.12: la clasificación del regente y la lista de control especial (HU-03.2, §6.4)* · *v2.11: ingreso del personal con Fortify y dos pasos obligatorios (ADR-13)* · *v2.10: el maestro ajustado al CSV real del INVIMA y su importación (HU-03.1, §6.4)* · *v2.9: bitácora `auditoria` y `correlation_id` (HU-00, §6.2)* · *v2.8: vida útil mínima de 30 días para medicamentos y "vendible" en un solo predicado (ADR-12, §5, §6.5, §8.1)* · *v2.7: roles y permisos sembrados por el código, droguería inicial y cuenta del administrador (§6.3)* · *v2.6: el motor R01–R06 tal como quedó, con la vigencia de R08 por fecha y los pendientes del motor con su momento (§5)* · *v2.5: Inventario (ADR-12, §6.5), el bloqueo del FEFO corregido tras un deadlock real (§8.1), concurrencia con procesos reales (§11)* · *v2.4: ADR-11 aceptada y las decisiones del propietario sobre el catálogo (§6.4)* · *v2.3: el stock es de Inventario (ADR-11, propuesta); Catalogo tal como quedó y lo que el compliance dejó pendiente (§6.4); las pruebas de integración en MySQL (§11)* · *v2.2: la tenancy falla cerrada y la deuda de los clientes en multi-droguería (ADR-04); el DTO del contrato en `Contracts/`, `Database/Factories` con mayúscula y Livewire como clases (§3.3); el documento del titular y los textos legales como archivos (§6.3)* · *v2.1: versiones reales del stack, pruebas de arquitectura tal como quedaron y por qué, módulos puros sin provider, el motor no lee el reloj, la devolución de un cliente en dos movimientos* · *v2.0: estructura modular por contexto, fronteras verificadas, eventos de dominio, consistencia y concurrencia*
**Depende de:** 01 — Documento Maestro
**Estado:** Especificación de construcción. Las decisiones aquí están tomadas; los supuestos operativos están en §1.

---

## 1. Perfil operativo de la droguería

Levantado con conocimiento directo del negocio (el propietario y administrador es también el regente farmacéutico del establecimiento). Los códigos **S01–S12** se siguen usando como referencia en el resto de documentos.

### 1.1 Confirmado

| # | Dato | Valor real | Qué implica para el sistema |
|---|---|---|---|
| **S03** | Director técnico | **El dueño y administrador es el regente farmacéutico.** Está en el local a diario | ✅ El módulo de fórmulas (M10) es plenamente viable. Un mismo usuario concentra los roles `administrador`, `director_tecnico` y `vendedor` |
| **S02** | Software actual | Un programa instalado en los equipos, con **base de datos compartida en red** | ✅ El inventario ya está unificado entre los 3 puntos. No hay que convencer a nadie del concepto, solo migrarlo |
| **S04** | Personal | Entre 3 y 5 personas | 3 sesiones concurrentes de mostrador. Hay con quién repartir el alistamiento de pedidos web |
| **S13** | Equipos | **3 computadores usados simultáneamente**, contando el del administrador | El POS (M13) necesita concurrencia real sobre el stock desde el diseño: bloqueo optimista por lote |
| **S14** | Lector de código de barras | **Sí tienen y lo usan para vender** | ✅ El personal ya tiene el hábito de escanear. RF05-06 (alta por código de barras) les va a resultar natural |
| **S05** | Domicilios | Sí, con **moto propia o mensajero fijo**, cubriendo **casi toda Florencia** | ✅ Hay operación de entrega real que digitalizar. El mapa de zonas se arma sobre cobertura urbana amplia |
| **S07** | Medios de pago | **Efectivo y transferencias** | Contraentrega obligatoria en v1 + Wompi con Nequi/PSE. Ya hay hábito de pago digital |
| **S09** | Control especial | **Sí manejan** | ⚠️ La regla R01 deja de ser teórica. M16 (libros del FNE) entra al alcance real |
| **S11** | Cadena de frío | **Sí tienen nevera** de medicamentos — compartida con bebidas | Los refrigerados se manejan como "solo retiro en tienda" en la v1 (R10). Ver nota en §1.3 |
| **S15** | Surtido no farmacéutico | Aseo personal, **pañales y bebé**, cosméticos, dispositivos médicos y **bebidas** (gaseosas, agua) | 🔑 Cambia la estrategia del catálogo público. Ver §1.4 |
| **S06** | Ventas por WhatsApp | Existen, pero **poco volumen** | La v1 debe empujar el hábito desde el mostrador; no hay demanda digital comprobada todavía |
| **S16** | Objetivo del proyecto | Que la droguería venda más. **Es el negocio de la familia** | Se puede iterar en producción con confianza. No hay contrato que negociar, sí hay reputación familiar en juego |

### 1.2 Pendiente por confirmar

| # | Dato | Cómo se resuelve |
|---|---|---|
| **S01** | Número de referencias en inventario | Mirar el conteo en el programa actual en una visita |
| **S02b** | Nombre del programa y si exporta a Excel | Ver la pantalla del POS; buscar opción "exportar" o "informes" |
| **S08** | Facturación electrónica | Mirar qué documento le entregan al cliente en una compra normal. En Colombia ya es obligatoria, así que casi seguro sí emiten, probablemente desde el mismo POS |
| **S17** | Volumen de ventas y ticket promedio | Un informe del programa actual, o preguntarle suelto al papá |
| **S10** | Fotos de producto | Se resuelve tomándolas; la norma solo permite la cara principal del empaque (R04) |
| **S12** | Estabilidad de internet en el local | Observación en una visita |

### 1.3 Dos hallazgos que vale la pena mencionarle al propietario

**Nevera compartida entre medicamentos y bebidas.** La Resolución 1403 de 2007 exige que los medicamentos refrigerados se conserven entre 2 y 8 °C con control y registro de temperatura. Una nevera que se abre constantemente para sacar gaseosas no sostiene ese rango de forma estable, y además mezcla producto sanitario con producto de consumo. No es un problema del software, pero sí algo que una visita de la Secretaría de Salud podría observar. Separar las neveras es barato comparado con el riesgo.

**El validador único.** Como el regente es el mismo dueño, si él no está no se puede aprobar ninguna fórmula. Conviene definir desde el diseño: o un horario explícito de validación que el cliente vea en la web, o un segundo regente autorizado. El sistema debe mostrar honestamente "las fórmulas se revisan de 8 a 6" en vez de dejar al cliente esperando.

### 1.4 El giro más importante: la tienda no se ve como una droguería

Este es el hallazgo con mayor impacto en el diseño del catálogo público.

La Resolución 1896 de 2023 prohíbe exhibir medicamentos bajo fórmula (solo aparecen por búsqueda activa) y prohíbe describir para qué sirve cualquier medicamento. Un ecommerce construido solo sobre medicamentos quedaría con una página de inicio prácticamente vacía y sin nada que promocionar.

Pero **la droguería vende pañales, aseo, cosméticos, dispositivos médicos y bebidas** — y todo eso se puede mostrar, categorizar, promocionar y poner en la portada **sin ninguna restricción**.

**Consecuencia de diseño:** la tienda pública se construye como una tienda de cuidado personal y bebé, con la droguería detrás. La portada, las categorías navegables, las promociones y el SEO se apoyan en el surtido no farmacéutico —que además es el de mejor margen y mayor ticket—, mientras que los medicamentos viven en la capa del buscador, cumpliendo la norma sin sacrificar la cara comercial del sitio.

Pañales es además la categoría ideal para arrancar: alta rotación, compra recurrente, ticket alto y una mamá con un bebé en brazos es exactamente quien más valora que se lo lleven a la casa.

## 2. Decisiones de arquitectura (ADR resumidas)

### ADR-01 · Laravel 12 sobre PHP 8.4 — **Aceptada**
**Contexto:** el equipo tiene base sólida en PHP procedural/MVC y MySQL, y despliega en un VPS con Dokploy.
**Decisión:** Laravel 12 sobre PHP 8.4, con MySQL 8.4. *(v2.30: de PHP 8.2 a 8.4 en desarrollo, CI e imagen a la vez. PHP 8.2 deja de recibir parches de seguridad el 31 de diciembre de 2026, y 8.4 los recibe hasta finales de 2028. En local va aparte del PHP de XAMPP, que usan otros proyectos. La suite pasó igual: 940 pruebas.)* *(v2.1: la v2.0 decía Laravel 11 sobre PHP 8.3; el proyecto arrancó con Laravel 12.69 y PHP 8.2, que es lo instalado, y producción usa la misma versión de PHP que desarrollo.)*
**Alternativas:** PHP MVC propio (más control, mucho más trabajo en auth, migraciones, colas y validación); Node/Next (mejor SSR, curva de aprendizaje alta).
**Consecuencias:** se gana Eloquent, migraciones versionadas, colas, políticas de autorización y un ecosistema de testing. Se acepta la opinión del framework sobre estructura.

### ADR-02 · Monolito modular, no microservicios — **Aceptada**
**Contexto:** una droguería, un equipo de una persona, tráfico bajo.
**Decisión:** un solo despliegue, organizado por módulos internos con fronteras claras.
**Consecuencias:** despliegue y depuración simples. Si algún día un módulo necesita escalar aparte (el OCR es el candidato), la frontera ya está trazada y se extrae sin reescribir.

### ADR-03 · Blade + Livewire 4 en vez de SPA — **Aceptada**
**Contexto:** el catálogo público necesita SEO local ("droguería a domicilio Florencia") y el panel interno necesita interactividad.
**Decisión:** Blade con Livewire 4; Alpine.js para interacciones pequeñas. *(v2.1: la v2.0 decía Livewire 3; lo instalado es Livewire 4.)*
**Consecuencias:** una sola base de código, SSR gratis, sin build de frontend complejo. Si se requiere app móvil nativa, se exponen controladores de API sobre la misma capa de servicios.

### ADR-04 · `drogueria_id` desde el día uno — **Aceptada**
**Contexto:** el sistema podría venderse a otras droguerías del Caquetá.
**Decisión:** columna `drogueria_id` en todas las tablas de negocio + *global scope* de Eloquent que la aplica automáticamente.
**Consecuencias:** costo hoy: una tabla y una columna. Costo si se decide después: un mes de refactor y migración de datos en producción.

**La tenancy falla cerrada** *(v2.2)*. Si nadie estableció la droguería actual, consultar una tabla de negocio lanza `SinDrogueriaActual` en vez de devolver las filas de todas. Un olvido se convierte en un error visible en desarrollo, no en una fuga de datos en producción. La droguería actual (`DrogueriaActual`, *scoped* en el contenedor) vive una petición o un job, nunca más, y la establece quien conoce el contexto:

- **En cada petición**, un middleware que llega con la primera ruta. Tiene que correr **antes de que nada resuelva al usuario autenticado**: el proveedor de usuarios de Laravel consulta `users` con su global scope al iniciar sesión, en cada petición siguiente y con la cookie de "recordarme".
- **En cada job**, el `drogueria_id` que carga.
- **En seeders y comandos**, de forma explícita.

**`users` incluye a los clientes** *(v2.2)*. El personal pertenece a una droguería; los clientes, con `drogueria_id` nulo, a ninguna, y el scope de `users` los deja ver desde cualquiera. El personal de otra droguería no existe para esta, ni siquiera para iniciar sesión, y una sesión abierta en una droguería no sirve en otra.

**Deuda conocida: los clientes en multi-droguería** *(v2.2)*. Con una sola droguería no hay problema. Con dos, cada cliente sería visible desde ambas. Cuando llegue la segunda hace falta un pivote `cliente_drogueria`: la cuenta sigue siendo global —un cliente no se registra dos veces—, la visibilidad no. No se construye antes de que exista esa segunda droguería.

### ADR-05 · Procesamiento de fórmulas asíncrono y con validación humana — **Aceptada**
**Contexto:** el OCR tarda segundos, cuesta dinero por llamada y puede equivocarse.
**Decisión:** job en cola; el resultado nunca llega al cliente sin aprobación de personal sanitario.
**Consecuencias:** el cliente ve "estamos revisando tu fórmula" en vez de esperar bloqueado. Se requiere Redis y un worker supervisado.

### ADR-06 · Integraciones externas detrás de interfaces — **Aceptada**
**Decisión:** `PasarelaDePago`, `LectorDeFormulas`, `ProveedorFacturacion`, `CanalNotificacion` son interfaces; las implementaciones concretas (Wompi, Claude Vision, Alegra, WhatsApp) se resuelven en el contenedor de servicios.
**Consecuencias:** cambiar de proveedor es cambiar un binding y una variable de entorno. Permite implementaciones falsas en pruebas.

### ADR-08 · Monolito **modular por contexto**, no por tipo técnico — **Aceptada**
**Contexto:** organizar por `Controllers/`, `Services/`, `Models/` reparte cada funcionalidad en cinco carpetas y hace que todo dependa de todo. En un proyecto de una sola persona, eso se degrada rápido.
**Decisión:** `app/Modules/<Contexto>/`, donde cada módulo contiene todo lo suyo (acciones, modelos, eventos, vistas, pruebas) y expone al resto solo contratos y eventos.
**Consecuencias:** para entender el catálogo se abre una carpeta, no cinco. Un módulo se puede extraer, reescribir o desactivar sin tocar los demás. Exige disciplina en las dependencias — por eso ADR-09.

### ADR-09 · Las fronteras se verifican con pruebas, no con buena voluntad — **Aceptada**
**Contexto:** toda arquitectura modular se erosiona con el tiempo si nada impide el atajo.
**Decisión:** pruebas de arquitectura (Pest arch) que fallan la suite si un módulo importa el modelo de otro, si un controlador usa Eloquent directamente o si el dominio depende del framework.
**Consecuencias:** la arquitectura deja de ser un documento y pasa a ser una condición de compilación.

### ADR-10 · Sin repositorios sobre Eloquent por defecto — **Aceptada**
**Contexto:** envolver Eloquent en repositorios es ceremonia que duplica código sin desacoplar nada real (nadie va a cambiar MySQL por Mongo aquí).
**Decisión:** los modelos Eloquent **son** la capa de persistencia. Se introduce un repositorio solo donde haya una razón concreta: una consulta compleja reutilizada, o una fuente de datos externa.
**Consecuencias:** menos código y menos indirección. La abstracción se reserva para donde de verdad paga: las integraciones externas (ADR-06).

### ADR-07 · Motor de reglas de dispensación centralizado — **Aceptada**
**Contexto:** las reglas normativas cambian y equivocarse tiene consecuencias legales.
**Decisión:** una sola clase de dominio, `MotorReglasDispensacion`, con pruebas unitarias por regla. Ningún controlador replica una regla.
**Consecuencias:** cuando cambie una resolución, se toca un archivo y se corren las pruebas.

### ADR-11 · El stock es de Inventario, no de `productos` — **Aceptada** *(v2.4; propuesta en v2.3)*
**Contexto:** la v2.2 ponía `stock`, `stock_reservado`, `stock_minimo`, `costo_promedio` y `ubicacion_fisica` en `productos`, que es de Catalogo. Pero la verdad del stock son los lotes (`cantidad_actual`), y el descuento FEFO con `lockForUpdate()`, los movimientos inmutables y `StockBajoMinimo` son de Inventario.
**Alternativas:** *(A)* stock copiado en `productos`. Cada venta tendría que bloquear el lote y además actualizar `productos.stock`, y las tres maneras de hacerlo rompen algo: Inventario escribe en la tabla de otro módulo (§3.4, regla 2), Catalogo expone una orden de "ajustar stock" (regla 3), o se actualiza por evento después del commit y R06 lee un stock viejo, de modo que con 3 cajas se vende la misma última unidad. Además quedan dos fuentes de verdad que pueden divergir. *(B)* el stock es de Inventario: lo vendible sale de los lotes, el resto de esas columnas va a una tabla de Inventario y la disponibilidad se publica por un contrato `ConsultaInventario` que acepta varios productos a la vez para los listados.
**Decisión:** B, aprobada por el propietario. `productos` nació sin esas columnas; la tabla de Inventario se diseña en el paso 5.
**Consecuencias:** el descuento, la reserva y la alerta de mínimo quedan en un módulo y en una transacción. La tienda (M06) arma la disponibilidad juntando dos contratos en vez de leer una columna. R06 sigue diciendo `stock - stock_reservado`: con B, ese "disponible" lo define Inventario. Si se elige A, el cambio es agregar cinco columnas a `productos`.

### ADR-12 · Lo vendible se calcula; la reserva son filas; un lote por entrada — **Aceptada** *(v2.5)*
**Contexto:** ADR-11 dejó el stock en Inventario sin decir cómo se representa.
**Decisión:**
1. **Lo vendible no se guarda:** es la suma de `cantidad_actual` de los lotes disponibles cuya fecha alcanza la vida útil mínima de su producto (`Inventario/Consultas/LotesVendibles`, v2.8). Un contador `stock` sería una segunda fuente de verdad y no se vence solo: un lote que vence a medianoche exigiría un job que lo descuente, y si el job falla, se vende vencido.
2. **La reserva de pedidos web son filas** (`reservas`, una por pedido y producto, única), no un contador: un contador se desfasa con un reintento; una fila única es idempotente y auditable. "Reservado" es la suma de las activas. Nace con Pedidos (sprint 5).
3. **Una fila de lote por entrada:** el mismo número de lote en dos facturas son dos filas, cada una con su proveedor, costo y fecha de ingreso, que es lo que piden la recepción técnica y la devolución al proveedor. El retiro por alerta sanitaria bloquea todas las filas de ese número.
4. **`existencias` nace con su primer uso** (`stock_minimo` y `ubicacion_fisica` con las alertas del sprint 2). El costo promedio se calcula de los lotes. *(v2.24: nació con HU-04.8 solo con `stock_minimo` y `version`; `ubicacion_fisica` llega con su uso, la lista de alistamiento, RF09-04.)*
**Alternativas:** contador `stock` en `existencias`, actualizado en la misma transacción que el lote (más rápido de leer, pero dos verdades y dependiente de un job para los vencimientos); reserva como contador; un lote por número (pierde costo y proveedor por factura).
**Consecuencias:** la disponibilidad es una consulta agrupada por producto con índice `(drogueria_id, producto_id, estado, fecha_vencimiento)`; con 3.000 productos no pesa.

### ADR-13 · El personal entra con Laravel Fortify y, quien decide, con dos pasos — **Aceptada** *(v2.11, decisión del propietario)*
**Contexto:** la primera pantalla del panel (HU-03.2) necesita que el personal inicie sesión, y no existía ningún ingreso. Requisitos: correo y contraseña (RF01-03), recuperación por enlace de un solo uso de 60 minutos (RF01-04), sin auto-registro de personal (RF01-08) y bloqueo tras 5 intentos en un minuto (RF01-10). La tenancy falla cerrada: el proveedor de usuarios consulta `users` con su ámbito, así que la droguería tiene que estar establecida antes de buscar al usuario. Los starter kits (Breeze, Jetstream) traen vistas en Tailwind, que el proyecto no usa. Los clientes tendrán su propio ingreso con M01.
**Decisión:** Laravel Fortify, sin vistas propias: las pantallas se hacen con el sistema de diseño (doc 10). Se activan solo el ingreso, la recuperación de contraseña y la verificación en dos pasos (TOTP con confirmación y con contraseña confirmada). No se activa el registro. La verificación en dos pasos es **obligatoria** para quien puede gestionar usuarios, editar precios, clasificar el maestro o validar fórmulas (hoy: administrador y regente); sin ella, el panel solo deja configurarla. Un middleware del grupo `web` establece la droguería del sitio en cada petición, antes de cualquier consulta.
**Alternativas:** controlador propio con `Auth::attempt` (menos dependencias, pero la recuperación, el límite de intentos y los dos pasos habría que construirlos y probarlos); Jetstream (trae Tailwind, equipos y perfil, que no se usan); Breeze (vistas Tailwind que habría que reescribir enteras).
**Consecuencias:** las rutas y sus protecciones las mantiene Laravel; nosotros, las vistas y las reglas propias (solo personal activo de la droguería, límite de intentos, dos pasos obligatorios). La tabla `users` gana las columnas de Fortify, en una migración de Identidad. El ingreso de los clientes (M01) se decide entonces: Fortify admite un segundo guard o un `authenticateUsing` que distinga.

**Lo que Fortify no trae y se agregó** (la revisión de contexto limpio lo encontró, y cada punto tiene su prueba):
- **Solo el correo exacto.** La columna compara sin tildes (`utf8mb4_unicode_ci`): «vendédor@» encontraba la cuenta y, como el limitador cuenta por lo escrito, cada variante tenía sus propios cinco intentos.
- **Límites:** 5 por minuto por correo e IP, 20 por cuenta desde cualquier IP, 5 para el código de dos pasos, 5 para confirmar la contraseña (Fortify no lo limita), y 30 por persona o IP en todas las rutas de acceso.
- **Siempre se verifica una contraseña**, exista o no la cuenta (contra un hash de relleno): sin eso, el tiempo de respuesta (3 ms frente a 200 ms) decía qué correos eran de personal.
- **Respuestas iguales** al pedir el enlace y al usarlo, exista o no el correo. El enlace solo le llega a personal activo, y sale por la cola.
- **En cada petición del panel**, no solo al ingresar: personal activo (`SoloPersonalActivo`) y `auth.session`, que cierra las demás sesiones al cambiar la contraseña.
- **Sin «recordarme»**: Fortify lo aceptaba si llegaba en la petición, con una cookie de 400 días que se saltaba los dos pasos.
- **Los códigos de recuperación y el secreto se muestran una vez**: se anulan las rutas JSON de Fortify que los devolvían durante tres horas.
- **`trustProxies`** con la red de Traefik (`PROXIES_DE_CONFIANZA`), nunca `*`: sin eso, la IP de todos es la del proxy y el límite por IP bloquea a todo el mundo a la vez.
- **Páginas de error en español** (403, 404, 419, 429, 500, 503).

**Riesgo aceptado:** mientras el administrador no configure los dos pasos, quien tenga su contraseña podría registrar su propio celular. Se mitiga con el procedimiento: la cuenta la crea el propietario en la terminal del servidor (`identidad:crear-administrador`) y él mismo hace el primer ingreso y la configuración.

**No se audita el intento fallido:** Fortify no dice de quién era sin revelar si el correo existe, y guardar el correo escrito sería guardar datos personales de cualquiera que se equivoque. Lo frena el límite de intentos.

### ADR-14 · La tienda es una página que se instala, con asistente de voz para los clientes mayores — **Aceptada** *(v2.17, decisión del propietario, 16 de noviembre de 2026)*
**Contexto:** los clientes preferenciales de la droguería son personas mayores. El propietario pidió una aplicación «innovadora y fácil para ellos», con un asistente al que se le hable. La tienda pública (M06–M07, sprint 4) todavía no existe. Lo que el asistente no puede hacer lo fija la norma: nunca recomendar medicamentos para un síntoma ni decir para qué sirven (Res. 1896 de 2023, ejercicio ilegal de la medicina), y lo que el cliente cuenta de su salud es dato sensible (Ley 1581 de 2012). Propuesta y prototipo mostrados al propietario: https://claude.ai/artifact/8bwzkhnRK7QkMVsX1rKJqk
**Decisión:** la tienda nace como **aplicación web instalable** (PWA: manifiesto, ícono en la pantalla de inicio, service worker), hecha con la misma pila de ADR-03 (Blade + Livewire), y **con la voz primero**: letra grande, pocas opciones y un asistente que escucha y habla. El asistente ayuda a comprar, no a recetar:
- pedir «lo de siempre», mandar la fórmula por foto, pedir un producto por su nombre, saber dónde viene el domicilio, avisos de recompra con autorización, y la cuenta manejada por un familiar con permiso del titular;
- si el cliente describe un síntoma, no responde sobre salud: lo comunica con el regente. Esa derivación la decide el sistema antes de cualquier búsqueda, no el criterio de un modelo de lenguaje;
- de un medicamento solo lee lo que permite R04, y lo que no se puede vender (R01, R02 sin fórmula, R03 en exhibición) tampoco se ofrece por voz. El motor de reglas sigue siendo la única fuente: el asistente es otra pantalla sobre las mismas acciones.
**Alternativas:** aplicación nativa de tienda (otro desarrollo, revisión de Google y Apple en cada cambio, y reglas propias de las tiendas para medicamentos); WhatsApp como canal único (sin instalar nada, pero depende de las reglas de Meta sobre medicamentos y solo ofrece el chat; queda como segunda entrada futura al mismo sistema).
**Consecuencias:**
- **Instalar exige HTTPS**: el propietario solo podrá instalarla en su celular cuando exista el despliegue (Dokploy + Traefik, doc 03 §12). El runbook y el checklist de despliegue dejan de ser «antes del primer cliente» y pasan a ser «antes de la primera demo».
- **El service worker nunca guarda en caché** datos personales, fórmulas, pedidos ni precios: solo la cáscara (CSS, fuentes, íconos) y una página «sin conexión». Un precio viejo o el pedido de otra persona en caché serían fallas graves.
- **Voz:** el celular graba (MediaRecorder, sirve en Android y iPhone) y el servidor transcribe con un servicio externo, detrás de una interfaz (ADR-06), por ejemplo `TranscriptorDeVoz`; la conversación, detrás de otra. El audio no se guarda; del pedido se guarda el texto mínimo. El proveedor se escoge con cotización real, sin retención ni entrenamiento con los datos, y con lo que exige la Ley 1581 para enviar datos al exterior.
- **Consentimiento por finalidad** (ya previsto en Identidad): usar la voz y los datos de salud para el asistente, y para los avisos de recompra, son finalidades nuevas con su propio permiso.
- **Avisos al celular:** funcionan en Android; en iPhone solo si la aplicación quedó instalada en la pantalla de inicio.
- **El plan:** el sprint 4 construye la tienda como asistente; «lo de siempre» y «dónde viene mi pedido» llegan con pedidos (sprint 5); las fórmulas por foto (M10) conviene adelantarlas. Antes de construirlo: revisión de un abogado (envío de datos al exterior, textos del consentimiento, cuenta del familiar, si un aviso de recompra cuenta como publicidad) y prueba con unos diez clientes reales.
- **No es una SPA** (§13): las pantallas siguen viniendo del servidor; el service worker no cambia eso.

**Pendiente del propietario:** el nombre y la voz del asistente, quién contesta cuando pasa al regente y en qué horario, y qué clientes hacen la primera prueba.

### ADR-15 · El acta de recepción: cabecera y renglones inmutables; los lotes entran por un solo camino — **Aceptada** *(v2.18, HU-04.3)*
**Contexto:** la Res. 1403 de 2007 pide revisar cada lote al recibirlo (empaque, temperatura en cadena de frío, registro sanitario, vencimiento, proveedor autorizado) y documentar el rechazo. `RegistrarEntrada` ya creaba el lote y su movimiento, pero no quedaba constancia de lo revisado ni de lo rechazado.
**Decisión:** el acta son dos tablas inmutables: `recepciones` (proveedor, factura, quién y cuándo) y `recepcion_items` (cada lote con lo verificado y su resultado). Un renglón aceptado apunta al lote que creó; uno rechazado no crea lote y lleva su motivo (CHECK en la base). `RegistrarRecepcion` revisa y escribe el acta; cada lote aceptado entra por `RegistrarEntrada`, que sigue siendo el único camino que crea lotes. Un dato mal escrito no deja acta (se corrige el formulario); un lote que no pasa la revisión sí queda en ella.
**Alternativas:** columnas de verificación en `lotes` más una tabla de rechazos (el acta quedaría partida entre dos lugares, y los rechazados no tendrían lote al cual colgarse); una sola tabla de renglones sin cabecera (repetiría proveedor, factura y quién recibió en cada lote).
**Consecuencias:** la vida útil se pregunta dos veces al mismo predicado (`LotesVendibles::alcanza`), en la revisión y en `RegistrarEntrada`: una regla, dos preguntas. Un acta no se corrige: si algo quedó mal, se hace otra; un lote mal recibido se corrige con un ajuste (HU-04.6).

**Cómo quedó tras la revisión de contexto limpio** *(v2.18)*:
- **Un solo camino crea lotes, verificado:** una regla de arquitectura impide que algo distinto de `RegistrarRecepcion` use `RegistrarEntrada`. La carga masiva (M05) tendrá que pasar por la recepción.
- **Idempotencia** (regla 10): la pantalla genera una `clave_idempotencia` por formulario, única en la base. La misma recepción enviada dos veces devuelve el acta de la primera; no duplica el inventario.
- **Factura repetida:** si el proveedor ya tiene un acta con esa factura, pide confirmar que es otra entrega.
- **El acta guarda copia de lo leído:** nombre del producto, número de registro sanitario, su estado y vencimiento, y si exigía cadena de frío. Si el INVIMA cambia el nombre o el producto se borra, el acta vieja dice lo mismo.
- **La temperatura solo se guarda en un producto de cadena de frío**: en otro, un número que quedó escrito no lo midió nadie.
- **No se reciben por aquí** (decisiones del propietario, 16 de noviembre de 2026): un medicamento por clasificar (el regente lo clasifica primero, para saber si exige nevera) y uno de control especial (libro oficial, Res. 1478 de 2006, hasta M16). Tampoco un vencimiento a más de 10 años (casi seguro un año mal escrito) ni el mismo lote dos veces en una recepción.
- **La base exige** que un renglón aceptado tenga empaque bueno y registro vigente, y que su lote sea del mismo producto (clave compuesta).
- **El día** se lleva a la zona de la droguería antes de comparar vigencias, aunque quien llame mande otra.
- **Actas consultables** en `/panel/inventario/actas` (decisión del propietario): filtro por proveedor y fechas, y el detalle de cada una.

### ADR-16 · El inventario inicial: el mismo camino de los lotes, con su propia acta y una ventana que se cierra — **Aceptada** *(v2.36, HU-05.7)*
**Contexto:** el día que arranca el sistema ya hay mercancía en los estantes: sin factura, sin proveedor conocido para cada lote y a veces sin costo. ADR-15 dejó un solo camino que crea lotes (`RegistrarEntrada`, que solo llamaba la recepción), pensado para compras: exige proveedor autorizado, factura y vida útil mínima («lo que no se podría vender no se recibe»). El inventario inicial tiene otras reglas:
- su movimiento es `inventario_inicial`, y no un ajuste (decidido en el pendiente #6 del paso 5);
- el acta la firma el regente;
- lo vencido o sin vida útil tiene que quedar en el acta y listo para la baja (HU-04.7), que trabaja sobre lotes.

**Decisión:**
- **El mismo camino.** `RegistrarEntrada` se generaliza por el tipo del movimiento:
  - **compra:** todo sigue igual;
  - **inventario inicial:** sin proveedor, con el acta como documento y el costo si se sabe. Entra también lo vencido, porque no venderlo lo decide la fecha (`LotesVendibles`), no la entrada.

  Lo que vale para los dos va en un solo lugar, `Data\ReglasDeEntrada`: qué productos no tienen lotes por el sistema (por clasificar, control especial), el número de lote, el costo y el tope de años. Las dos actas lo preguntan antes, para decir el renglón, y `RegistrarEntrada` lo vuelve a exigir.
- **Una ventana que se cierra.** Mientras el inventario inicial de la droguería está abierto, el regente registra tantas actas como haga falta (`RegistrarInventarioInicial`). Cuando termina de contar, lo cierra (`CerrarInventarioInicial`, firmado, para siempre). Después, lo que llega entra por la recepción y las diferencias, con un ajuste. *Esto reemplaza el criterio 5 de HU-05.7, «uno solo por producto». La revisión encontró dos problemas:*
  - *no dejaba corregir nada: un lote olvidado, otra bodega o un vencimiento mal escrito, porque el ajuste no crea lotes;*
  - *dejaba abierta para siempre una puerta sin proveedor.*
- `lotes.origen` (`OrigenLote`), con CHECK en la base: un lote de compra tiene proveedor y costo, y uno inicial no tiene proveedor.
- El acta son `inventarios_iniciales` e `inventario_inicial_items`, y el cierre es `cierres_inventario_inicial` (una fila por droguería). Las tres son inmutables.
- Una regla de arquitectura deja que solo la pantalla registre y cierre el inventario inicial; otra, que `RegistrarEntrada` solo la usen las dos actas.

**Alternativas:**
- *(B)* Una acción aparte que cree los lotes del inventario inicial: dos lugares que escriben el lote y su movimiento, y que con el tiempo se separan.
- *(C)* Pasarlo por la recepción con un proveedor ficticio: un acta inmutable con un dato falso.
- *Para el criterio 5:* uno solo por producto, que la revisión descartó por lo de arriba.

**Consecuencias:**
- `lotes.proveedor_id` y `lotes.costo_unitario` admiten nulo, con los CHECK que lo limitan al inventario inicial.
- Lo que valora a costo dice «sin costo» y cuenta cero: los vencimientos, la alerta y el acta de baja (`acta_baja_items.costo_unitario` también admite nulo). Lo sin costo va primero en la alerta, para que el tablero no lo esconda, y los totales dicen cuántos lotes no tienen costo.
- La baja exige a todo lote que la entrega sea posterior a su ingreso: un vencido del inventario inicial entra el día del acta.
- Un medicamento con el registro INVIMA no vigente no entra, porque no hay cómo venderlo ni darlo de baja por aquí. Queda en el acta como no apto, sin lote (CHECK).

**Cómo quedó ajustar el inventario (HU-04.6)** *(v2.22, sprint 2)*. `/panel/inventario/productos/{id}` (los lotes del producto y sus últimos movimientos; se abre desde la ficha del producto). `AjustarLote`:

- **Es una diferencia, no una cantidad fija.** Quien ajusta abre el ajuste, cuenta *después* de abrirlo y escribe lo que contó; la pantalla manda la diferencia contra lo que mostraba al abrir, y la acción la aplica sobre el lote bloqueado (`lockForUpdate`). Si el mostrador vende mientras alguien cuenta, se aplican las dos y no se pierde ninguna unidad (criterio 4); el aviso de éxito dice cuánto se movió mientras tanto. Fijar la cantidad contada borraría esa venta. **Supuesto:** el conteo se hace con el ajuste abierto; si alguien cuenta primero y abre después, una venta en el medio se descontaría dos veces. Por eso el texto de la pantalla dice «en este momento… cuente ahora».
- **Dos conteos del mismo lote a la vez no restan dos veces el mismo faltante.** La pantalla guarda el último ajuste que tenía el lote al abrir (`ultimoAjusteVisto`); si otro ajuste entró después, se rechaza y se pide volver a contar. Las ventas no lo rechazan. `tests/Concurrencia/AjusteConcurrenteTest.php` prueba las dos cosas con procesos reales que hacen fila detrás de un lote retenido (`retenedor.php`), no por suerte del reloj.
- **Nunca deja el lote en negativo** (y la base tampoco lo admite: CHECK). En 0 queda agotado; un agotado que recibe unidades vuelve a disponible; un lote bloqueado o vencido conserva su estado.
- **Deja un movimiento inmutable** `ajuste_positivo` o `ajuste_negativo` con el motivo, quién y los saldos, y una fila `lote.ajustado` en la bitácora (cantidad y estado antes y después, y el movimiento), sin el motivo. El motivo es texto libre en una tabla que no se borra: se rechazan los que traen una corrida de 7 o más dígitos (quitando puntos y espacios: cédulas, teléfonos) o una arroba.
- **Idempotencia atada a lo pedido.** La pantalla genera una clave por ajuste, que es el número del documento. Se busca antes que el saldo: el mismo ajuste reenviado devuelve el primero (sin un falso «quedaría en negativo»); la misma clave con otro lote u otra diferencia se rechaza. La transacción se reintenta ante un *deadlock* (3 intentos).
- **Quién:** `inventario.ajustar` (regente y administrador). Sobre control especial o un medicamento por clasificar (puede serlo), solo el regente: permiso nuevo `inventario.ajustar_control_especial`, exclusivo (exige registro vigente en cada uso). Un producto que el catálogo ya no reconoce (borrado) se trata como el más estricto. La pantalla muestra el botón con la misma regla, y si la firma se niega (registro vencido) lo muestra como error del formulario.

**Pendientes de HU-04.6:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | ✅ *Resuelto (v2.25, HU-04.9):* un producto con unidades vendibles no se retira, y lo que le quede a uno retirado se da de baja con el acta, sea cual sea su fecha. El ajuste de un producto borrado lo sigue haciendo solo el regente (se trata como control especial) | — | — |
| 2 | El motivo es texto libre: si el regente quiere reportes por causa (avería, hurto, error de conteo), una lista de motivos | Si se pide | Regente |

**Cómo quedó vencimientos (HU-04.7)** *(v2.23, sprint 2)*. `/panel/inventario/vencimientos` (quien ve el inventario) y una tarjeta en el tablero del panel. Decisiones del regente: el acta lleva el gestor y su certificado; solo el regente da de baja; por ahora solo baja (la devolución al proveedor, después); el valor es a costo de compra.

- **Todo se cuenta desde el último día de venta** (`LotesVendibles::ultimoDiaDeVenta`: el vencimiento menos la vida útil que exige el motor, 30 días para un medicamento y 1 para lo demás), no desde el vencimiento. Es la misma frontera que `alcanza()`, vista desde el lote: el último día todavía se vende; el siguiente, ya no.
- **Alertas (RF04-08):** lo que todavía se vende y sale de la venta dentro de 90 días, en tramos de 30, 60 y 90, el de más valor primero. El tablero muestra los próximos 30 días y cuántos lotes ya salieron y esperan la baja (criterio 4).
- **Fuera de la venta:** lotes disponibles o vencidos, con unidades, que ya pasaron el último día de venta, con su valor a costo. Un lote bloqueado no aparece: ya está fuera de la venta por otra razón (alerta sanitaria) y tiene su propio camino. No hay job que cambie el estado: se decide por fecha, como `LotesVendibles`.
- **La baja** (`DarDeBajaPorVencimiento`): al entregar los vencidos al gestor de residuos, el regente marca los lotes y escribe el gestor (solo el nombre de la empresa: se rechazan un `@` y 10 o más dígitos seguidos, que serían un celular o una cédula; un NIT de 9 cabe), el número de su certificado o remisión y el día de la entrega (no futuro, no de hace más de un año, y posterior al último día de venta de cada lote: antes todavía se vendía). Se da de baja todo lo que queda de cada lote; si no coincide con lo que se entrega, primero se ajusta (HU-04.6). **Tal como se vio:** la pantalla manda la `version` de cada lote marcado (bloqueo optimista, regla 9) y, si el lote cambió desde que se abrió la lista (una venta, un ajuste), se rechaza: el acta no puede decir 12 unidades si al gestor se le entregaron las 10 que se veían. La pantalla desmarca lo que ya no está en la lista o cambió. Deja el acta inmutable (`actas_baja` y `acta_baja_items`, con *triggers*; el renglón guarda copia del nombre, lote, vencimiento, unidades y costo; la cabecera, el número de registro sanitario con que firmó el regente ese día), un movimiento `baja_vencimiento` por lote con el acta como documento, el lote en 0 y `vencido`, y `acta_baja.registrada` en la bitácora. Todo o nada: si un lote no cumple, no se da de baja ninguno. Lotes bloqueados por clave primaria (`FORCE INDEX`) y en orden de id, como el FEFO. Clave por formulario: un reenvío devuelve la misma acta, también si los dos llegan a la vez (el segundo encuentra los lotes cambiados y, al buscar la clave otra vez fuera de la transacción, encuentra el acta; `tests/Concurrencia/VencimientoConcurrenteTest.php`); la misma clave con otros lotes, otro gestor, otro certificado u otro día se rechaza.
- **Quién:** permiso nuevo `inventario.dar_de_baja`, solo del regente y exclusivo (exige registro vigente). Lo de control especial no se da de baja aquí (trámite ante el FNE, M16; la pantalla no deja marcarlo y dice por qué); hoy no entra a inventario. Lo de un producto borrado sí: tiene que salir por algún lado. El listado y la acción usan la misma regla.
- **El mostrador (criterio 5):** cuando no alcanzan las unidades vendibles, `StockInsuficiente` dice cuántas hay fuera de la venta (`fueraDeVenta`) y el mensaje las nombra «vencidas o por vencer» en vez de «no hay». Se cuentan con su propio predicado (`LotesVendibles::unidadesFueraDeVenta`), no restando las vendibles de un total: dentro de la transacción ese total es una foto vieja, y la caja que llega tarde a las últimas unidades diría que hay vencidas cuando se acaban de vender (lo encontró la revisión; prueba de concurrencia con procesos reales). La pantalla del mostrador (M13) usará ese dato.

**Pendientes de HU-04.7:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Devolver al proveedor lo que sale de la venta (movimiento `devolucion_proveedor` con su nota o remisión) | Cuando se pida | Regente |
| 2 | Las alertas se ven en el panel; no llegan por correo ni WhatsApp. Avisos fuera del panel con el módulo de notificaciones | M-Notificaciones | Propietario |
| 3 | ✅ *Resuelto (v2.24):* `ConsultaCatalogo::productos()` trae los productos en una consulta; las dos listas salen de una sola lectura de los lotes. Queda: si el catálogo falla cerrado (un medicamento sin su maestro), el inicio del panel también falla | Si pasa | — |
| 4 | El acta no lleva el escaneo del certificado del gestor: el papel se archiva aparte (decisión del regente) | — | Regente |

**Cómo quedó el stock mínimo (HU-04.8)** *(v2.24, sprint 2)*. Decisiones del propietario: lo fijan el administrador y el regente (`inventario.ajustar`, el mismo permiso del ajuste); alerta cuando lo vendible **llega** al mínimo o baja de él (el mínimo es el punto de pedido).

- **Nace `existencias`** (ADR-11, ADR-12): una fila por producto y droguería, con `stock_minimo` (nulo es «sin mínimo»; si tiene valor, positivo, también por CHECK) y `version`. Clave foránea compuesta a `productos(drogueria_id, id)`. Lo vendible no se guarda aquí: sale de los lotes.
- **`FijarStockMinimo`**: entre 1 y 100.000, o nulo para quitarlo. Bloqueo optimista: la pantalla manda la versión que mostró (0 si el producto no tenía fila); si otra persona lo cambió, se rechaza y la pantalla carga la versión nueva sin borrar lo que se escribió. **Solo ante ese choque** carga la versión nueva: si la cargara también ante un valor mal escrito, el siguiente intento pisaría el cambio de la otra persona sin avisar (lo encontró la revisión). **La fila se crea antes de bloquearla** (`insertOrIgnore`, vacía): un `SELECT … FOR UPDATE` sobre una fila que no existe toma un bloqueo de hueco y dos personas fijando a la vez el primer mínimo, aun de productos distintos, chocaban en un deadlock (lo encontró la revisión; `tests/Concurrencia/MinimoConcurrenteTest.php` lo reproduce con el diseño anterior y cuenta `lock_deadlocks`). Una fila con mínimo nulo es lo mismo que no tenerla. Sin cambio no escribe nada (ni la versión). Deja `existencia.minimo_cambiado` en la bitácora (antes y después).
- **`BajoMinimo`** cuenta lo vendible con `ConsultaInventario::disponibles`, la misma definición que el FEFO: lo vencido, lo que salió de la venta por vida útil y lo bloqueado no cuentan. Un producto sin mínimo no alerta; uno borrado del catálogo, tampoco. Primero el que está más lejos de su mínimo, en proporción.
- **Pantallas:** el mínimo se fija en la página de lotes de cada producto (que también muestra las unidades vendibles hoy); `/panel/inventario/bajo-minimo` y una tarjeta en el tablero, para quien ve el inventario.

**Pendientes de HU-04.8:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Cuando existan las reservas de pedidos (ADR-12, sprint 5), «disponible» descontará lo reservado y el mínimo lo verá sin cambiar nada aquí | Sprint 5 | — |
| 2 | Fijar el mínimo de muchos productos a la vez (por categoría o desde la carga masiva) | M05, si se pide | Propietario |
| 3 | El aviso del mínimo se ve en el panel; no llega por correo ni WhatsApp | M-Notificaciones | Propietario |

**Cómo quedó retirar un producto (HU-04.9)** *(v2.25, sprint 2)*. Decisión del propietario: **no se retira un producto mientras tenga unidades que se puedan vender**; primero se venden o se ajustan.

- **`RetirarProducto`** (Catalogo; el administrador, `productos.editar`): borrado lógico con bloqueo optimista. Pregunta a Inventario por lo vendible (`ConsultaInventario::disponibles`, la misma definición que excluye sus lotes) y por lo bloqueado (`ConsultaInventario::bloqueadas`): con unidades en lotes bloqueados tampoco se retira, porque una vez retirado nada las alcanzaría (lo encontró la revisión). Lo vencido o fuera de la venta por vida útil no lo impide. Lo despublica y le quita el destacado antes de borrarlo, así que un medicamento que se vuelve a activar desde el maestro (HU-04.1) vuelve sin publicar. Deja `producto.retirado` en la bitácora. Se hace desde la ficha, con confirmación; ante un choque de versión la ficha carga lo actual, y si otra pestaña ya lo retiró vuelve a la lista sin error. La ficha de un producto retirado ya no se abre.
- **Sus lotes salen de la venta** (criterio 1): `ConsultaCatalogo::vigentesPorTipo()` dice, en una sola consulta, qué productos siguen vigentes y cuáles son medicamentos; `LotesVendibles` solo cuenta esos, así que el FEFO, la disponibilidad y el mostrador los excluyen. Reemplaza a `noFarmaceuticos()` en `LotesVendibles`: la disponibilidad sigue en dos consultas.
- **Lo que le quede va a «fuera de la venta»** (criterio 2), sea cual sea la fecha del lote, y no a las alertas. `ConsultaCatalogo::retirados()` da, de los retirados de la droguería (suelen ser pocos), el nombre real (el del maestro si es medicamento), si es medicamento, si es de control especial y desde cuándo está retirado: el regente ve qué caja sacar del estante (sin enlace a la página del producto, que ya no existe) y cuándo salió de la venta, y el acta lleva el nombre con «(retirado del catálogo)». La recepción no bloquea el producto, así que una recepción en el mismo instante podría dejarle un lote con fecha: también sale de la venta y aparece ahí.
- **La baja de lo de un retirado** (HU-04.7) no exige la regla de vida útil, pero sí que el día de la entrega no sea anterior a la recepción del lote ni al retiro. Lo de **control especial no se da de baja con el acta común**, retirado o no (M16): la lista no deja marcarlo y la acción lo rechaza. Un producto que el catálogo no reconoce ni como vigente ni como retirado se trata como el más estricto. El movimiento dice «Baja de un producto retirado del catálogo».
- **Su historia queda intacta** (criterio 3): movimientos, actas y bitácora no se tocan.

**Pendientes de HU-04.9:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Un producto retirado no tiene pantalla para verlo ni para traerlo de vuelta: un medicamento se reactiva desde el maestro; uno no farmacéutico se crea de nuevo (el slug del borrado se libera). Pero su código de barras sigue apuntando al producto borrado: al escanear la caja del nuevo, no lo reconoce hasta que el regente o el administrador quiten ese código | Si se pide | Propietario |
| 2 | Lo que le quede a un producto retirado se da de baja; devolverlo al proveedor espera la devolución (HU-04.7 pendiente 1) | Con la devolución | Regente |
| 3 | La recepción no bloquea el producto: si se retira en el mismo instante, el lote queda fuera de la venta (aceptado). Si la recepción traía un código de barras, se deshace entera con un mensaje del código. Un bloqueo compartido del producto en la recepción quitaría la carrera | Si pasa | — |

**Pendientes de HU-04.3:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | La carga masiva (M05) debe registrar una recepción por factura, no lotes sueltos: la regla de arquitectura ya lo exige | M05 | — |
| 2 | `Proveedor::autorizadosEn` y `CatalogoMaestro::registroVigenteEn` comparan la fecha tal como llega; hoy la recepción normaliza el día antes, pero un llamador nuevo tendría que hacerlo igual | Si aparece otro llamador | — |
| 3 | Una temperatura con dos decimales («7,95») se rechaza por formato y obliga a redondear | Si el regente lo pide | Regente |
| 4 | Imprimir el acta para entregarla con la devolución al proveedor | Con el primer uso real | Propietario |

---

## 3. Estructura: monolito modular por contexto

### 3.1 El principio

Un solo despliegue, organizado en **módulos con fronteras reales**. Cada módulo es dueño de sus datos y de su lógica, y al resto del sistema le muestra únicamente dos cosas: **contratos** (lo que sabe hacer) y **eventos** (lo que le pasó). Nadie entra por la puerta de atrás.

Esto es lo que hace el sistema escalable de verdad: cuando el módulo de fórmulas necesite su propio servidor porque el OCR consume demasiado, se extrae solo, porque nada más depende de sus tablas.

### 3.2 Los módulos

```
app/
├── Modules/
│   ├── Shared/          · enums, value objects, excepciones, contratos base
│   ├── Identidad/       · usuarios, roles, personal sanitario, consentimientos
│   ├── Catalogo/        · maestro INVIMA, productos, categorías, códigos de barras
│   ├── Inventario/      · lotes, movimientos, FEFO, alertas de vencimiento
│   ├── Dispensacion/    · MOTOR DE REGLAS — el corazón normativo
│   ├── Formulas/        · carga, OCR, validación, cotización
│   ├── Pedidos/         · carrito, checkout, máquina de estados
│   ├── Pagos/           · pasarela, contraentrega, conciliación, caja
│   ├── Domicilios/      · zonas, asignación, entregas
│   ├── Facturacion/     · integración DIAN
│   ├── Mostrador/       · POS presencial
│   ├── Notificaciones/  · WhatsApp, correo, push
│   ├── ControlEspecial/ · libros FNE — aislado del canal web por diseño
│   └── Analitica/       · reportes, faltantes, métricas
└── Support/             · infraestructura transversal (tenancy, auditoría, logging)
```

### 3.3 Anatomía de un módulo

```
Modules/Catalogo/
├── Contracts/                    ← LO ÚNICO que los demás módulos pueden importar
│   └── ConsultaCatalogo.php
├── Actions/                      ← casos de uso, un archivo por operación
│   ├── ActivarProductoDesdeMaestro.php
│   └── PublicarProducto.php
├── Models/                       ← privados del módulo
├── Consultas/                    ← implementaciones de los contratos de consulta
├── Data/                         ← DTOs que no salen del módulo
├── Events/                       ← ProductoPublicado, PrecioModificado
├── Listeners/                    ← reacciones a eventos de OTROS módulos
├── Livewire/                     ← componentes como clases, nunca de archivo único
├── Http/  · Policies/
├── Database/{migrations,Factories,Seeders}
├── Providers/CatalogoServiceProvider.php
└── Tests/{Unit,Feature}
```

Cada módulo registra su propio ServiceProvider, que extiende `App\Support\ModuleServiceProvider`: las migraciones, las vistas, las rutas y los listeners se descubren por convención desde la carpeta del módulo; los bindings se declaran a mano. Agregar un módulo es crear una carpeta y registrar su provider en `bootstrap/providers.php`. Quitarlo es borrar la carpeta y esa línea.

Dos precisiones *(v2.1)*:

- **`Shared` y `Dispensacion` no tienen provider.** Son PHP puro: no tienen nada que registrar, y extender un `ServiceProvider` de Laravel rompería la pureza que exigen las pruebas (§3.5). El motor se resuelve por autowiring.
- **Las carpetas nacen con su primer archivo.** El árbol de arriba es la anatomía completa de un módulo, no una plantilla para copiar: nada de carpetas vacías con `.gitkeep`.

Tres más *(v2.2)*:

- **El DTO que un módulo expone va en `Contracts/`**, junto a la interfaz que lo devuelve, y no en `Data/`. `Contracts/` es lo único que otro módulo puede importar, y un DTO que cruza la frontera es parte del contrato. `Data/` queda para los DTOs que no salen del módulo. Ejemplo: `Identidad/Contracts/ConsultaPersonalSanitario` devuelve `Identidad/Contracts/RegistroSanitario`.
- **`Database/Factories` y `Database/Seeders` van con mayúscula.** Son clases con namespace, y PSR-4 distingue mayúsculas en Linux, que es donde corre producción: una carpeta `factories` funciona en Windows y falla en el contenedor. `Database/migrations` sigue en minúscula, porque las migraciones son clases anónimas que se cargan por ruta, no por autoload.
- **Los componentes Livewire son clases** (`make:livewire --class`, movidas luego a `Livewire/` del módulo). Livewire 4 genera por defecto componentes de archivo único, con el PHP dentro del `.blade.php`, y ahí las pruebas de arquitectura no los ven. Lo verifica *los componentes Livewire son clases dentro de un módulo* (§3.5).

### 3.4 Reglas de dependencia

Estas cuatro reglas son la arquitectura. Todo lo demás es detalle.

1. **`Shared` no depende de nadie.** Es el núcleo: enums, value objects, excepciones.
2. **Ningún módulo importa el `Model` de otro módulo.** Si Pedidos necesita saber el precio de un producto, pide `ConsultaCatalogo`, no `Producto::find()`.
3. **Ningún módulo llama a otro para que "haga algo" después.** Emite un evento y sigue. Pedidos no llama a Notificaciones ni a Facturación: publica `PedidoConfirmado` y ellos verán.
4. **`Dispensacion` es el único al que todos pueden preguntar**, y él no depende de ninguno: recibe datos, devuelve un veredicto. Es puro.

```
   Identidad   Catalogo   Inventario        (dueños de datos)
        \          |          /
         \         |         /
          →  Dispensacion  ←                (puro, sin dependencias)
                   ↑
     Formulas · Pedidos · Mostrador         (consultan reglas)
                   |
              [ eventos ]                   (comunicación hacia afuera)
                   ↓
   Pagos · Domicilios · Facturacion · Notificaciones · Analitica
```

### 3.5 Las fronteras se verifican solas

Sin esto, lo anterior es un dibujo bonito que dura tres semanas. Las reglas viven en `tests/Arquitectura/FronterasTest.php`, que es la fuente de verdad. Este es su contenido al cierre de la v2.1, sin las funciones auxiliares (`modulos()`, `ajenosA()`, `enModulos()` y los recorridos del árbol sintáctico), que están documentadas en el propio archivo:

```php
// tests/Arquitectura/FronterasTest.php

// --- Núcleo ----------------------------------------------------------------

arch('Shared no depende de nadie')
    ->expect('App\Modules\Shared')
    ->not->toUse(ajenosA('Shared'));

arch('Shared es PHP puro: no usa Illuminate en absoluto')
    ->expect('App\Modules\Shared')
    ->toOnlyUse('App\Modules\Shared');

// --- Motor de reglas -------------------------------------------------------

// Puro en el sentido de §3.4 regla 4: ni base de datos, ni HTTP, ni framework,
// ni otro módulo. Recibe DTOs, devuelve un veredicto. Solo puede usar Shared.
arch('el dominio de dispensación es puro')
    ->expect('App\Modules\Dispensacion')
    ->toOnlyUse('App\Modules\Shared');

arch('Shared y Dispensacion declaran strict_types')
    ->expect(['App\Modules\Shared', 'App\Modules\Dispensacion'])
    ->toUseStrictTypes();

// El "ahora" es un dato más: entra en el DTO o en la firma como
// DateTimeImmutable. Así R08 es una comparación pura entre dos fechas y cada
// regla se prueba en cualquier fecha sin tocar el reloj.
$motor = array_values(array_filter(
    archivosPhp(APP.'/Modules/Dispensacion'),
    fn (string $archivo): bool => ! str_contains(str_replace('\\', '/', $archivo), '/Dispensacion/Tests/'),
));

test('el motor nunca consulta el reloj: el "ahora" entra por parámetro', function () use ($motor) {
    $lecturas = array_merge([], ...array_map(lecturasDelReloj(...), $motor));

    expect($lecturas)->toBe([], "El motor no lee el reloj ni fabrica fechas, las recibe:\n".implode("\n", $lecturas));
})->group('arch')->skip($motor === [], 'Dispensacion no tiene código todavía');

// --- Entre módulos ---------------------------------------------------------

arch('ningún módulo importa modelos de otro módulo', function () {
    foreach (modulos() as $modulo) {
        $modelosAjenos = array_map(
            fn (string $otro): string => "App\\Modules\\{$otro}\\Models",
            array_values(array_diff(modulos(), [$modulo])),
        );

        expect("App\\Modules\\{$modulo}")->not->toUse($modelosAjenos);
    }
});

// --- Forma de las clases ---------------------------------------------------

foreach (['Http/Controllers' => 'los controladores', 'Livewire' => 'los componentes Livewire'] as $carpeta => $quienes) {
    $namespaces = enModulos($carpeta);

    arch("{$quienes} no tocan Eloquent", function () use ($namespaces) {
        foreach ($namespaces as $namespace) {
            expect($namespace)->not->toUse(['Illuminate\Database', 'Illuminate\Support\Facades\DB']);
        }
    })->skip($namespaces === [], "Ningún módulo tiene {$carpeta} todavía");
}

// Livewire 4 crea por defecto componentes de archivo único, con el PHP dentro
// de la vista, y `make:livewire --class` deja la clase en app/Livewire. En
// ninguno de los dos lugares los vería la regla anterior.
test('los componentes Livewire son clases dentro de un módulo', function () {
    $fuera = componentesLivewireFueraDeModulos();

    expect($fuera)->toBe([], "Este componente escapa a las reglas de arquitectura:\n".implode("\n", $fuera));
})->group('arch');

$acciones = enModulos('Actions');

arch('las acciones son finales y tienen un solo punto de entrada')
    ->skip($acciones === [], 'Ningún módulo tiene Actions todavía')
    ->expect($acciones)
    ->toBeFinal()
    ->toHaveMethod('handle')
    ->not->toHavePublicMethodsBesides(['__construct', 'handle']);
```

**Si alguien rompe una frontera, la suite falla.** La arquitectura deja de depender de que uno se acuerde.

#### Por qué quedaron así *(v2.1)*

La v2.0 de esta sección tenía cinco reglas. Al romperlas a propósito, cuatro no medían lo que decían:

| Regla en la v2.0 | Qué pasaba al romperla | Cómo quedó |
|---|---|---|
| Shared: `not->toUse('App\Modules')` | Falso positivo: Pest cuenta como violación que Shared use sus propias clases, así que fallaba en cuanto un value object usaba un enum de Shared | Se escribe contra la lista de los demás namespaces de `App\` (`ajenosA('Shared')`) |
| Dispensacion: `not->toUse(['Illuminate\Database', 'Illuminate\Http'])` | No veía `DB::table()`, porque la fachada vive en `Illuminate\Support\Facades`. Además exceptuaba `Dispensacion\Contracts` sin ninguna razón | `toOnlyUse('App\Modules\Shared')`: lista blanca, sin excepciones |
| Comodines como `App\Modules\*\Actions` | Lanzan excepción mientras ninguna carpeta coincide: habrían roto la suite desde el primer día | Las reglas de forma se arman con las carpetas que existen y se omiten con su motivo mientras no haya ninguna |
| Acciones: `toHaveMethod('handle')` | Comprobaba que `handle()` existiera, no que fuera el único punto de entrada | Se agrega `not->toHavePublicMethodsBesides(['__construct', 'handle'])` |

**Por qué `toOnlyUse`.** Es una lista blanca: deja pasar lo nativo de PHP y atrapa todo lo demás —clases de Illuminate, helpers globales como `collect()` o `now()` escritos sin un solo `use`, Carbon o cualquier otra librería— sin tener que enumerar lo prohibido. La lista negra equivalente, `not->toUse('Illuminate')`, obliga a Pest a analizar el framework entero en cada corrida (11 a 19 s contra 0,3 s), y aun así no ve los helpers globales ni las librerías que no son de Illuminate.

**Lo que no es una dependencia se revisa en el árbol sintáctico.** Pest arch ve qué clases usa un archivo, no qué hace con ellas. Dos reglas recorren el código con `nikic/php-parser`:

- *El motor nunca consulta el reloj* (§5): ni `time()`, `date()` y sus parientes, ni `new DateTimeImmutable()`, ni fábricas como `createFromFormat()`, aunque estén detrás de un alias.
- *Los componentes Livewire son clases dentro de un módulo*: Livewire 4 genera por defecto componentes de archivo único, con el PHP dentro de la vista, y `make:livewire --class` deja la clase en `app/Livewire`. En ninguno de los dos lugares los vería la regla de "sin Eloquent".

**Un hueco conocido y aceptado.** `Producto::where()` dentro de un controlador o de un componente no se detecta, porque usa el modelo del propio módulo. Prohibir los modelos ahí costaría el route-model binding y sería escribir la regla antes de que exista un controlador real; se revisa con el primero.

**Ninguna regla se acepta sin verla fallar.** Cada regla de este archivo se rompió a propósito con un archivo temporal antes de darla por buena. Una prueba de arquitectura que nunca se vio fallar no se sabe si mide algo.

---

## 4. Comunicación entre módulos: eventos de dominio

### 4.1 Por qué

Sin eventos, `ConfirmarPedido` termina llamando a inventario, a notificaciones, a facturación y a analítica — y ese método se vuelve el nudo donde todo se enreda. Con eventos, `ConfirmarPedido` hace una cosa: confirma el pedido y anuncia que pasó.

### 4.2 Mapa

| Evento | Lo emite | Quién escucha | Qué hace |
|---|---|---|---|
| `PedidoConfirmado` | Pedidos | Inventario · Notificaciones · Analitica | Reserva stock · avisa al cliente · registra |
| `PedidoAlistado` | Pedidos | Inventario | Descuenta por FEFO y genera movimientos |
| `PedidoEntregado` | Domicilios | Facturacion · Notificaciones · Formulas | Emite documento · avisa · abre el tratamiento (M17) |
| `FormulaValidada` | Formulas | Pedidos · Notificaciones | Genera la cotización · avisa que está lista |
| `PrecioModificado` | Catalogo | Support/Auditoria | Registra en bitácora inmutable |
| `StockBajoMinimo` | Inventario | Notificaciones · Analitica | Alerta interna · lista de compra |
| `LoteProximoAVencer` | Inventario | Notificaciones | Alerta a 90/60/30 días |
| `BusquedaSinResultado` | Catalogo | Analitica | Alimenta el panel de faltantes |

### 4.3 Reglas

- **Los eventos van en pasado.** Describen algo que ya ocurrió, no una orden.
- **Un evento no puede fallar el flujo que lo emitió.** Si la notificación falla, el pedido sigue confirmado. Los listeners pesados van en cola.
- **Los listeners son idempotentes.** Se pueden reintentar sin duplicar efectos.
- **Los eventos cargan datos, no modelos.** Un DTO con lo necesario, no una entidad Eloquent que puede llegar obsoleta al worker.

---

## 5. Motor de reglas de dispensación

El componente más importante del sistema. Es la traducción del marco legal a código, y es **puro**: no toca base de datos, ni HTTP, ni el reloj; recibe datos y devuelve un veredicto. Por eso se puede probar exhaustivamente.

| Regla | Enunciado | Origen normativo | Dónde se aplica |
|---|---|---|---|
| **R01** | Un producto con `condicion_venta = control_especial` nunca puede publicarse ni agregarse al carrito web | Res. 1478/2006 | Al publicar, al agregar al carrito, al crear pedido |
| **R02** | Un producto `bajo_formula` solo puede quedar en un pedido si existe una fórmula **validada** que lo respalde | Res. 1896/2023 art. 25; Res. 1403/2007 | Al confirmar pedido |
| **R03** | Los productos `bajo_formula` no aparecen en listados navegables, destacados, promociones ni home. Solo como resultado de búsqueda explícita. *(v2.6: el motor lo aplica a todo medicamento; ver abajo)* | Res. 1896/2023 art. 25 | Consultas del catálogo público |
| **R04** | La ficha pública solo puede mostrar: foto de la cara principal, principio activo, concentración, forma farmacéutica, marca, presentación, registro sanitario y precio en COP. **Prohibido indicar para qué sirve** | Res. 1896/2023 arts. 25–26, art. 17 | Renderizado de ficha y validación al guardar |
| **R05** | El precio publicado no puede superar `precio_maximo_regulado` cuando exista | Comisión Nacional de Precios | Al guardar precio |
| **R06** | No se vende por encima de `stock - stock_reservado` | Operativa | Carrito y confirmación |
| **R07** | La cantidad dispensada no puede exceder la prescrita | Res. 1403/2007 | Validación de fórmula |
| **R08** | Una fórmula con vigencia expirada no sustenta un pedido | Res. 1403/2007 | Validación y confirmación |
| **R09** | Solo un usuario con rol Director Técnico y registro sanitario vigente puede aprobar una fórmula | Res. 1403/2007; Res. 1896/2023 art. 23 | Acción de validar |
| **R10** | Un producto `requiere_cadena_frio` no admite envío a domicilio *[S11]* | Res. 1896/2023 art. 23 | Checkout y asignación de entrega |
| **R11** | El sitio debe exhibir datos de contacto del establecimiento y enlace a la Entidad Territorial de Salud | Res. 1896/2023 art. 24 | Pie de página y ficha |
| **R12** | Un lote vencido no se despacha; el descuento usa FEFO. *(v2.8)* A un medicamento le deben quedar 30 días para venderse o recibirse; lo demás, hasta la víspera | Res. 1403/2007; decisión del regente | Alistamiento, venta, disponibilidad y recepción |

```php
namespace App\Modules\Dispensacion;

final class MotorReglasDispensacion          // v2.6: así quedó tras el paso 6
{
    public const VERSION = '2026.11-r01-r06-vida-util';

    public function diasMinimosDeVidaUtil(bool $esMedicamento): int;                     // R12: 30 o 1 (v2.8)

    public function puedePublicarse(DatosProducto $p): Veredicto;                        // R01, R05
    public function precioPermitido(DatosProducto $p): Veredicto;                        // R05
    public function puedeExhibirseEn(DatosProducto $p, Vitrina $v): Veredicto;           // R01, R03
    public function camposPublicosPermitidos(DatosProducto $p): array;                   // R04
    public function puedeAgregarseAlCarrito(DatosProducto $p, int $cant, int $disponible): Veredicto;  // R01, R05, R06
    public function puedeConfirmarsePedido(DatosPedido $pedido, DateTimeImmutable $ahora): Veredicto;  // R01, R02, R05, R06, R08 (vigencia)
    // Llegan con sus módulos: puedeValidarFormula (R07, R09), puedeDespacharseADomicilio (R10).
}
```

`Veredicto` (en `Dispensacion/Contracts`, porque cruza la frontera) devuelve `permitido: bool`, `codigoRegla: ?string` (nulo si se permite) y `mensaje: string`, que se puede mostrar al cliente. Recibe **DTOs, no modelos** —`DatosProducto`, `DatosLineaPedido`, `DatosPedido`, `DatosFormula`, `Vitrina`, todos en `Contracts/`—, así que el motor no depende de la base de datos y se prueba con datos inventados en milisegundos. El dinero entra como `Shared\Valores\Pesos`, en centavos enteros.

**Cómo quedó cada regla** *(v2.6)*. Todas fallan del lado seguro:

- **R01** niega publicar, exhibir en cualquier vitrina, mostrar ficha, agregar al carrito y confirmar, aun con fórmula. Su mensaje no anuncia que la droguería maneja controlados.
- **R02** exige UNA fórmula del pedido que esté validada, vigente y que incluya ese producto; no basta con que haya alguna validada ni con que el producto aparezca en otra. Usa `requiereFormula()` del enum, no una comparación con un caso.
- **R03 es más estricta que la norma, a propósito:** ningún medicamento, ni de venta libre, aparece fuera de la búsqueda (portada, categorías, destacados, promociones, recomendados, equivalentes). Las categorías, por decisión del propietario; lo demás, hasta que la publicidad de medicamentos de venta libre tenga revisión legal. `Busqueda` es solo el resultado de un término escrito: un listado con filtros y sin término se pregunta como categoría.
- **R04** es una lista blanca de campos que salen del maestro INVIMA (`nombre_comercial`, `presentacion_comercial`…), nunca de las columnas de texto libre de `productos`.
- **R05** se revisa al publicar, al agregar al carrito y al confirmar: si el maestro baja el máximo, lo ya publicado deja de venderse por encima.
- **R06** se mide por producto, sumando líneas repetidas, contra el menor disponible informado. El disponible lo da Inventario (lotes vendibles por fecha, ADR-12); el motor solo compara.
- **R08**, en su parte de vigencia: una fórmula validada cuya `venceAt` ya pasó no respalda nada, aunque ningún job la haya marcado vencida. Es la misma trampa que ADR-12 evitó en los lotes.
- **Un producto no farmacéutico es siempre de venta libre:** `DatosProducto` rechaza la combinación contraria, para que ninguna regla lo trate como medicamento y otra no.

**Pendientes del motor** *(v2.6)*, que la v2.5 asignaba "al paso 6" y siguen abiertos:

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Vender con registro INVIMA no vigente (§6.4 #5): falta saber qué estados de `estado_registro` permiten vender; entonces `DatosProducto` trae el estado y el motor lo niega | Cuando responda la asesoría legal | Asesoría legal |
| 2 | Unidad y canal del precio máximo (§6.4 #6): R05 compara precio y máximo de la misma presentación que se vende; vender fraccionado (tabletas sueltas) exigiría otra comparación. Mientras no haya venta fraccionada, no hay riesgo | Antes de vender fraccionado | Asesoría legal |
| 3 | `precio_anterior` (§6.4 #8): un medicamento no aparece en promociones (R03), pero una tarjeta de resultado de búsqueda podría mostrar el precio tachado. Va en la lista de campos de M06 | M06 | Asesoría legal |
| 4 | ✅ *Hecho (v2.8):* **30 días** de vida útil mínima para vender o recibir un medicamento; lo demás, hasta la víspera. El número vive en el motor (`diasMinimosDeVidaUtil`) y "vendible" en un solo predicado (`LotesVendibles`) | — | Regente |
| 5 | R07 (cantidad aprobada y ya dispensada por fórmula) y titular de la fórmula: hoy una fórmula validada respalda cualquier cantidad y cualquier pedido | M10 | — |

**El reloj entra por parámetro** *(v2.1)*. El motor no consulta la hora: el "ahora" llega en la firma —o dentro del DTO— como cualquier otro dato. Todas sus fechas son `DateTimeImmutable`; nunca Carbon ni `now()`, que la regla de pureza tampoco deja pasar. Así R08 es una comparación pura entre `vence_at` y `$ahora`, R09 compara la vigencia del registro sanitario con `$ahora`, y cada regla se prueba en cualquier fecha sin congelar el tiempo ni simular nada. Lo verifica la prueba de arquitectura *el motor nunca consulta el reloj* (§3.5).

**Cada regla tiene prueba unitaria con caso positivo y negativo. Sin excepción.** Son las pruebas más importantes del proyecto: una regla mal implementada aquí es una sanción sanitaria, no un bug.

### Versionado

`MotorReglasDispensacion` lleva una constante `VERSION`. Cada fórmula validada y cada pedido guardan con qué versión de reglas se procesaron. Cuando cambie una resolución, se sabe exactamente qué se decidió bajo qué norma.

---

## 6. Modelo de datos

### 6.1 Convenciones

- Nombres de tabla en plural y en español; columnas en `snake_case`.
- Cada tabla **pertenece a un módulo** y sus migraciones viven dentro de él.
- Toda tabla de negocio lleva `drogueria_id` (ADR-04) y `timestamps`.
- Borrado lógico en catálogo, productos, usuarios y pedidos. **Nunca** en tablas inmutables.
- Dinero en `decimal(12,2)`. Cantidades en `integer`. Nunca float.
- Enums de dominio como PHP enums respaldados por `string`.
- Toda clave foránea con índice y con `onDelete` explícito.

### 6.2 Núcleo — módulo Support

```sql
droguerias
  id, nombre, razon_social, nit, direccion, telefono, whatsapp, email,
  ciudad, departamento, url_verificacion_ets, concepto_sanitario_numero,
  concepto_sanitario_vence, logo, activa, timestamps

configuraciones
  id, drogueria_id, clave, valor(text), tipo, timestamps
  UNIQUE(drogueria_id, clave)

auditoria                              -- INMUTABLE
  id, drogueria_id, user_id, accion, modelo, modelo_id,
  antes_json, despues_json, ip, user_agent, correlation_id, created_at
  INDEX(drogueria_id, modelo, modelo_id), INDEX(created_at), INDEX(correlation_id)
```

**Cómo quedó en HU-00** *(v2.9, sprint 2)*. Existen la tabla `auditoria`, el servicio `Support\Auditoria\Bitacora` y el `correlation_id` (`Support\Trazabilidad`). Decisiones:

- **Inmutable como `movimientos_inventario`:** triggers `BEFORE UPDATE` y `BEFORE DELETE` en la base, más guardas en el modelo `RegistroAuditoria`.
- **Se escribe dentro de la transacción de la acción**, no después del commit: si la acción se revierte, su auditoría también. Es lo contrario de los eventos (regla 5), y a propósito: la auditoría dice lo que pasó, no lo anuncia.
- **Quien registra elige campo por campo** qué va en `antes` y `despues`, como escalares o arreglos; **cualquier objeto se rechaza** (un modelo o una colección arrastrarían columnas que nadie revisó), salvo enums y fechas, que se normalizan. Como red de seguridad, `Bitacora` rechaza con excepción, en cualquier nivel del arreglo, claves de secretos (`password`, `token`, `secret`…), el documento de identidad (cifrado o en hash) y datos de contacto (`email`, `telefono`, `direccion`…). Falla en vez de limpiar en silencio, porque es un error de programación, y sus mensajes nombran claves, nunca valores.
- **Guarda ids, no datos de personas:** la tabla es inmutable, así que lo que entra no se puede anonimizar después; la supresión de un usuario no puede dejar copias aquí.
- **Una sola puerta:** una regla de arquitectura impide usar `RegistroAuditoria` fuera de `Support\Auditoria`, para que nadie salte la revisión con un `new`.
- **`modelo` es un nombre corto y estable** (`lote`, `producto`), no una clase PHP. La acción tiene la forma `entidad.evento` en minúsculas (`lote.bloqueado`). Los largos se validan contra los de las columnas: un texto más largo haría fallar el INSERT y, con él, la acción auditada.
- **El `correlation_id` vive en el Context de Laravel**, que lo agrega a cada línea de log y lo lleva dentro de cada job. Lo genera siempre el servidor, en el primer middleware de la pila: el `X-Correlation-Id` que mande el cliente se ignora, y la respuesta (también la de error) lo devuelve en esa cabecera. Fuera de una petición (consola, job despachado desde consola) nace al primer uso. `movimientos_inventario.correlation_id` es obligatorio.
- **La IP y el navegador se toman en el último middleware global** (`RegistrarOrigenDeLaPeticion`), después de `TrustProxies`: antes, la IP sería la del proxy. Van como contexto oculto, que no se escribe en los logs, y **no viajan a los jobs** (se quitan al serializar el contexto): no quedan en `jobs`, `failed_jobs` ni Redis. Lo que audita un job lo hace el sistema, sin IP. El navegador se limpia de bytes que no son UTF-8.
- **El contenido de una fórmula no pasa por `Bitacora`:** tendrá su propia bitácora (`formula_auditoria`) y sus reglas con M10.
- **El histórico de precios (RF04-12) es la auditoría**, no otra tabla.
- **MySQL no conserva el orden de las claves de un JSON** (las ordena por longitud): quien lea `antes_json` o `despues_json` no puede contar con el orden en que se escribieron.

**Pendientes de HU-00:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | **Retención de la bitácora.** Cuánto tiempo se guarda y cómo se purga una tabla inmutable (solo con el usuario de migración, nunca la aplicación) | Antes del primer despliegue | Asesoría legal |
| 2 | ✅ *Hecho (v2.27; v2.29: en el VPS la app va detrás del nginx del sistema, no de Traefik):* `PROXIES_DE_CONFIANZA` con la puerta de enlace de `docker_gwbridge`, la única desde la que llega el nginx del sistema (doc 11 §2.3), y solo las cabeceras que ese nginx fija (sin `X-Forwarded-Prefix`). ~~IP real detrás de Traefik~~ | Despliegue (runbook) | — |
| 3 | El usuario de ejecución de MySQL sin `UPDATE`, `DELETE` ni `TRUNCATE` sobre `auditoria` (igual que sobre `movimientos_inventario`, doc 07 #2) | Runbook | — |
| 4 | Quién puede leer la bitácora y desde qué pantalla: hoy no hay pantalla | Con el primer panel de M04 | Propietario |
| 5 | ✅ *Hecho (v2.27):* `Support\Seguridad\ReportarErrorDeBaseDeDatos` registra el SQL con `?`, el SQLSTATE, el número de MySQL y el `correlation_id`, sin valores ni el texto de MySQL, también cuando llega envuelta (una vista). Queda `failed_jobs` (doc 11 §7 #6). **Una `QueryException` lleva los valores en su mensaje** (el SQL con los bindings) y el manejador de excepciones la escribe en el log. Vale para cualquier INSERT que falle, no solo en la bitácora: un dato personal puede terminar en los logs por esa vía. Decidir cómo se reportan esas excepciones en producción | Antes del primer despliegue | — |
| 6 | Los textos libres (`motivo` de un bloqueo o un ajuste) los escribe una persona y podrían nombrar a otra. Ninguna regla lo impide; la pantalla debe pedir el motivo del lote, no de quién | Con las pantallas de M04 | — |
| 7 | Con M10: qué puede registrar `formula_auditoria` de una fórmula, con lista blanca por acción, y que el contenido de la fórmula nunca pase por `Bitacora` | M10 | Regente |

### 6.3 Módulo Identidad

```sql
users
  id, drogueria_id(null para clientes), nombre, apellidos,
  tipo_documento, numero_documento(cifrado), numero_documento_hash(unique),
  email(unique), telefono,
  password, two_factor_secret, two_factor_recovery_codes, two_factor_confirmed_at,  -- Fortify (ADR-13)
  email_verified_at, telefono_verificado_at, mayoria_edad_declarada_at,
  activo, ultimo_acceso_at, remember_token, timestamps, deleted_at

-- tablas de spatie/laravel-permission

personal_sanitario
  id, user_id, tipo(quimico_farmaceutico|regente),
  numero_registro, entidad_expide, vigencia_hasta, activo, timestamps

direcciones
  id, user_id, alias, direccion, complemento, barrio,
  zona_domicilio_id(null), latitud, longitud, telefono_contacto,
  indicaciones, es_principal, timestamps, deleted_at

consentimientos
  id, user_id, tipo(datos_personales|datos_salud|terminos|marketing),
  version_documento, hash_texto, aceptado_at, ip, user_agent,
  revocado_at, timestamps
```

**Documento del titular** *(v2.2)*. `tipo_documento` admite `cedula_ciudadania`, `cedula_extranjeria`, `tarjeta_identidad`, `pasaporte` y `permiso_proteccion_temporal`. El titular de una cuenta, sea cliente o personal, solo puede tener CC, CE, pasaporte o PPT: la lista es `User::DOCUMENTOS_DE_TITULAR` y se verifica al guardar, por cualquier camino de Eloquent. La tarjeta de identidad es de menores: está en el enum porque aparecerá como documento del paciente en una fórmula, nunca como titular. El documento sigue siendo opcional al registrarse (RF01-01).

**Documento cifrado y buscable** *(v2.4)*. `numero_documento` se guarda cifrado con el cast `encrypted` (AES-256 con `APP_KEY`; al rotarla, la anterior va a `APP_PREVIOUS_KEYS` y lo viejo se sigue leyendo). Para buscar sin descifrar se guarda `numero_documento_hash`: HMAC-SHA256 de `tipo:número normalizado` (sin espacios, puntos ni guiones, en mayúsculas) con una clave propia, `IDENTIDAD_CLAVE_HUELLA`. No es `APP_KEY`, para que rotarla no rompa el índice, y es secreta porque un documento tiene pocos dígitos: un SHA-256 sin clave se revierte probando todos los números. La huella es única, así que un documento no abre dos cuentas. Ni el número ni la huella salen al serializar el usuario, y sin clave configurada no se guarda ningún documento. Un número sin tipo se rechaza. La supresión (anonimización) tendrá que vaciar los dos campos: mientras exista la fila con su huella, ese documento no puede abrir otra cuenta.

**Mayoría de edad** *(v2.4)*. Excluir la tarjeta de identidad no garantiza un titular adulto: pasaporte, PPT y cédula de extranjería también los tienen menores. Un cliente declara al registrarse que es mayor de 18 años; `mayoria_edad_declarada_at` es obligatoria para crear un cliente y no es asignable en masa: la pone el registro cuando se marca la casilla. Al personal lo da de alta un administrador (RF01-08) y no la necesita.

**Roles, permisos y la primera cuenta** *(v2.7)*:

- **Los roles base los manda el código, no el panel.** `RolesYPermisosSeeder` corre en cada despliegue (`db:seed --force`) y deja cada rol exactamente con su lista blanca de `PermisoBase`: agrega lo que falta y quita lo que sobra, también lo que alguien haya agregado a mano. Un permiso nuevo no le llega a ningún rol, tampoco al administrador, hasta que se agrega a su lista. Lo hace por diferencia y no con `syncPermissions`, que volvería a entregar `formulas.validar` y haría fallar el despliegue si a un regente se le venció el registro. Si el panel (M02) necesita roles a medida, serán roles nuevos, no los base.
- **Asignar un pedido a un domiciliario (RF11-04) es solo del administrador** (`entregas.gestionar`); el vendedor no lo lleva. Decisión del propietario.
- **El administrador no lleva `formulas.validar`**, pero sí `formulas.ver` (las imágenes de fórmulas son del director técnico y del administrador). El propietario, que es regente, recibe además `director_tecnico` cuando se registre su registro sanitario: hoy es un paso manual, sin pantalla.
- **La droguería inicial sale del entorno** (`DROGUERIA_*`, `config/drogueria.php`) y solo se crea si no existe ninguna; `nit` es único. Sin nombre, razón social y NIT, el seeder se niega: son datos reales, no se inventan. Por eso `migrate:fresh --seed` en un clon nuevo exige llenarlos.
- **La cuenta del administrador no la crea un seeder**, cuya salida queda en los logs del despliegue: la crea una persona con `php artisan identidad:crear-administrador`, en una terminal interactiva. La contraseña se pide sin eco y dos veces, exige 12 caracteres, se guarda como hash y está marcada `#[SensitiveParameter]`, de modo que la traza de una excepción no la lleva a los logs. Nunca toca una cuenta existente, y si la droguería ya tiene administrador se niega salvo con `--adicional`.

**Los textos legales son archivos versionados, no una tabla** *(v2.2)*. Cada versión vive en `Identidad/Resources/legal/<tipo>/<version>.md`, y git guarda su historia. `consentimientos` guarda `version_documento` y `hash_texto` (SHA-256 del texto aceptado, con fin de línea canónico). Con eso se reconstruye el texto exacto que aceptó cada usuario aunque después se publique otra versión, y se detecta si alguien editó una versión ya aceptada (`DocumentoLegalAlterado`). La evidencia no se modifica ni se borra; solo se registra la revocación. Mientras no haya textos redactados, registrar un consentimiento lanza `DocumentoLegalNoEncontrado`.

### 6.4 Módulo Catalogo

```sql
catalogo_maestro                      -- compartido; las referencias locales llevan drogueria_id (HU-03.6)
  id, cum, origen(invima|local), drogueria_id(null si es del INVIMA), cum_invima,
  registro_sanitario, expediente_invima,
  nombre_comercial, principio_activo(text), concentracion(text),
  forma_farmaceutica, via_administracion, presentacion_comercial,
  laboratorio, titular_registro,
  condicion_venta(venta_libre|bajo_formula|control_especial),
  codigo_atc, requiere_cadena_frio, precio_maximo_regulado,
  estado_registro, vence_registro, estado_cum,
  ausente_desde(null: figura en el listado; HU-03.5),
  clasificado_at, clasificado_por, creado_por, fusion_propuesta_con, fusionada_con, timestamps
  UNIQUE(cum), INDEX(nombre_comercial)
  CHECK(clasificado_at IS NOT NULL OR
        (condicion_venta = 'bajo_formula' AND requiere_cadena_frio))  -- v2.10

codigos_barras                         -- aprendidos por droguería (HU-03.4, v2.19)
  id, drogueria_id, codigo(GTIN de 8, 12, 13 o 14), catalogo_maestro_id, producto_id,
  asociado_por, timestamps
  UNIQUE(drogueria_id, codigo)
  CHECK(maestro o producto, nunca los dos ni ninguno)

categorias
  id, drogueria_id, nombre, slug, parent_id, orden, icono,
  navegable(bool), activa, timestamps
  -- navegable es vitrina: R03 se decide sobre cada producto, no aquí (v2.3)

productos
  id, drogueria_id, catalogo_maestro_id(null si no es medicamento),
  nombre, slug, slug_vigente(generada: slug si no está borrado, si no nulo),
  categoria_id, marca, presentacion,
  precio, precio_anterior,
  imagen_principal, publicado, permite_domicilio, destacable,
  created_by, version(int, HU-04.4), timestamps, deleted_at
  UNIQUE(drogueria_id, slug_vigente), UNIQUE(drogueria_id, catalogo_maestro_id),
  INDEX(drogueria_id, publicado, categoria_id)
  -- costo_promedio, stock, stock_reservado, stock_minimo y ubicacion_fisica
  -- pasan a Inventario (ADR-11, propuesta)

busquedas
  id, drogueria_id, termino, total_resultados,
  hubo_stock, created_at
  INDEX(drogueria_id, created_at)
```

**Cómo quedó en el paso 4** *(v2.3)*. Existen `catalogo_maestro`, `categorias` y `productos`, con el contrato `ConsultaCatalogo` y su DTO `ProductoCatalogo` en `Contracts/`. `codigos_barras` y `busquedas` nacen con su primer uso, por los pendientes de abajo. Las decisiones de diseño:

- **Ningún formulario decide una regla.** No son asignables en masa `publicado` y `destacable`, `catalogo_maestro_id` (de él sale la condición de venta) ni, en el maestro, `condicion_venta`, `requiere_cadena_frio` y `precio_maximo_regulado`, que deciden por todas las droguerías a la vez. Los escriben acciones explícitas: la publicación, preguntando al motor, y la importación del maestro. `drogueria_id` tampoco es asignable y no cambia nunca.
- **`publicado` y `destacable` son vitrina, no el veredicto.** Si el INVIMA reclasifica un maestro, el producto sigue marcado (RF03-06 no toca los datos comerciales), así que todo listado público recalcula R01 y R03 con `condicion_venta` al leer; no basta con filtrar por `publicado`.
- **La tenancy también la cuida la base.** La categoría de un producto y la categoría padre son de la misma droguería, por claves foráneas compuestas `(drogueria_id, …)` → `categorias(drogueria_id, id)`: la validación `exists:categorias,id` no aplica el global scope y aceptaría un id ajeno.
- **"Es medicamento" tiene una sola definición**: estar enlazado al maestro (`Producto::esMedicamento()`). Si el maestro de un medicamento no carga, `ConsultaCatalogo` lanza excepción en vez de reportarlo como venta libre.
- **Sin borrado lógico en el maestro ni en las categorías**, aunque §6.1 hable de "catálogo": lo que le pasa a un registro lo dice `estado_registro`, una categoría se apaga con `activa`, y las claves foráneas impiden borrar lo que tiene productos.
- **`requiere_cadena_frio` y `condicion_venta` no tienen valor por defecto.** Quien carga el maestro decide; un `false` por omisión mandaría a domicilio una insulina (R10).
- **`navegable` es vitrina, no cumplimiento.** R03 se decide sobre cada producto; una categoría marcada navegable no hace visible un producto bajo fórmula.
- **`codigo_atc` es interno.** El grupo terapéutico dice para qué sirve el medicamento: nunca se publica ni se usa para navegar o buscar (R04).
- **`productos` y `categorias` nacen en la droguería actual** (trait `PerteneceADrogueria`) y fallan cerrado sin ella. `created_by` es obligatorio desde HU-04.2 (v2.15); la factory crea al autor con el modelo que da el proveedor de autenticación, sin importar el de Identidad.

**Cómo quedó la importación del INVIMA (HU-03.1)** *(v2.10, sprint 2)*. El comando `catalogo:importar-maestro` descarga el CSV «Código Único de Medicamentos Vigentes» de datos.gov.co (o usa `--archivo`), y `ImportarMaestroInvima` lo carga en la cola. Decisiones:

- **El esquema se ajustó al archivo real, medido** (noviembre de 2026: 156.913 filas, 65.774 CUM). Una fila es CUM × principio activo × rol, y las filas de un CUM no vienen juntas. `principio_activo` y `concentracion` pasan a TEXT (una combinación junta hasta 29 principios, 1.206 caracteres); `unidad_medida` sale, porque cada principio trae la suya y van dentro de la concentración ("500 mg + 65 mg"). El índice de `principio_activo` sale: la búsqueda se diseña en HU-03.3.
- **Solo lo que se vende** (decisiones del propietario): `estadocum = Activo`, sin muestras médicas y sin lo que diga «uso institucional» o «prohibida su venta» (empaques de hospital o de programas del gobierno). Con el archivo de noviembre de 2026: 37.069 presentaciones, 2.094 institucionales excluidas.
- **Lo nuevo entra *por clasificar*** (`clasificado_at` nulo): bajo fórmula y con cadena de frío. La base lo hace cumplir con un CHECK (sin clasificar solo puede ser bajo fórmula o control especial, y con frío), así que ningún camino deja algo sin clasificar en venta libre o a domicilio. Lo clasifica el regente (HU-03.2).
- **Lo que está por clasificar no se vende ni se publica** (decisión del propietario): el archivo no dice qué es de control especial, y trae unas 258 presentaciones que lo son (fentanilo, morfina, clonazepam…). El motor lo niega con `SIN_CLASIFICAR`, como a R01, y `ProductoCatalogo`/`DatosProducto` llevan `clasificado` sin valor por omisión.
- **Reimportar solo toca las columnas del INVIMA, y solo si cambiaron**: nunca la condición de venta, la cadena de frío ni el precio máximo. Importar dos veces el mismo archivo no cambia nada, ni `updated_at`, tampoco con las filas en otro orden (verificado con el archivo real). **Si cambia un dato clínico de algo clasificado** (principio activo, concentración, forma, vía), vuelve a *por clasificar*: la decisión del regente era para otro producto; si era control especial, lo sigue siendo.
- **Falla cerrado ante un archivo raro:** una fila cortada se omite (no se rellena con vacíos), un valor que el INVIMA no usa en `estadocum` o `muestramedica` rechaza el archivo entero, y un archivo sin nada vendible también.
- **Una importación a la vez** (candado en la acción, que respeta también `--ahora`): dos simultáneas se cruzaban en un deadlock.
- **Cada bloque se audita dentro de su transacción**, y al final queda un resumen: si falla a mitad, lo escrito quedó auditado.
- **`codigo_atc` está oculto** en el modelo: dice para qué sirve el medicamento (R04).
- **El laboratorio que se muestra es el titular sin la razón social** (decisión del propietario): "GENFAR S.A" y "GENFAR S.A." quedan como "Genfar"; el titular completo queda en `titular_registro`.
- **Se limpia el relleno del INVIMA:** "SIN DATO" pegado en los textos, unidades escritas de muchas formas ("æg" es µg) y fechas de relleno (años 1000, 3000, 9999 → sin fecha).
- **Dos pasadas por archivos temporales** para no pasar de 128 MB, el límite habitual de un worker: agrupar todo en memoria llegaba a 304 MB; así, 58 MB y 8 segundos con el archivo real.
- **Una entrada en la bitácora** por importación, con los conteos.

**Pendientes de HU-03.1:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Pantalla del administrador para lanzar la importación y ver su avance; hoy es un comando (con `--ahora` muestra el avance en la terminal) | Con las pantallas de M04 | — |
| 2 | ✅ *Hecho (v2.26, HU-03.5):* queda marcado `ausente_desde`, con constancia y aviso. ~~Lo que desaparece del archivo~~ | HU-03.5 | — |
| 3 | ✅ *Hecho (v2.26, HU-03.5):* el día 5 de cada mes a las 2:00 a. m. (`routes/console.php`). En producción hacen falta el cron de `schedule:run` y un worker de la cola (runbook) | HU-03.5 | — |
| 4 | El CHECK exige `clasificado_at` pero no `clasificado_por`: quién clasificó lo debe exigir la acción de HU-03.2 (y la factory no tiene usuario) | HU-03.2 | — |
| 5 | **Unas 157 presentaciones dicen para qué sirven en el propio nombre comercial** («… CONTRA LOS SÍNTOMAS DE LA GRIPA», «… MIGRAÑA»). R04 permite mostrar la marca; si el nombre registrado puede publicarse tal cual es pregunta legal antes de M06 | Antes de M06 | Asesoría legal |
| 6 | En producción el worker debe ver la misma carpeta `storage/app/private/invima` que el comando que descarga (mismo volumen) | Runbook | — |
| 7 | En el mostrador (M13), ¿un medicamento sin clasificar se puede vender en persona? Hoy el motor solo decide la venta en línea | M13 | Regente |

**Cómo quedó la actualización de cada mes (HU-03.5)** *(v2.26, sprint 2)*. RF03-06.

- **Reimportar no toca lo de la droguería** (criterios 1 y 2): la importación de HU-03.1 solo escribe las columnas del INVIMA; la condición de venta, la cadena de frío, el precio máximo, el precio de venta y los lotes no cambian (probado con un producto activo con precio y lotes).
- **Si cambia el estado del registro o del CUM** (de «Vigente» a «Vencido», por ejemplo; criterio 3), queda `catalogo_maestro.estado_cambiado` en la bitácora con el antes y el después, y cada droguería que tenga un producto vigente con esa presentación recibe un aviso (`avisos_invima`): el maestro es de todas; los productos, no. Un producto retirado no avisa. Reimportar el mismo archivo no vuelve a avisar. El estado se compara sin importar mayúsculas: si el INVIMA escribe «VIGENTE», no todo el maestro deja de estar vigente.
- **Lo que deja de figurar no se borra** (criterio 4): queda `ausente_desde`, `catalogo_maestro.ausente` en la bitácora y un aviso **con su motivo**: el INVIMA lo marcó inactivo (y queda con `estado_cum` «Inactivo»), ahora es de uso institucional, ahora es muestra médica, o ya no aparece. El lector dice por qué no entró cada CUM que sí está en el archivo. **Un error de datos no marca nada** (filas sin principio activo o sin registro, por ejemplo): no es un cambio del INVIMA. **Lo ausente deja de estar vigente** (`registroVigenteEn`), así que la recepción técnica ya no lo acepta, y el registro dice «No figura en el listado de vigentes del INVIMA» (lo encontró la revisión: antes seguía «Vigente»). Si vuelve a figurar, se limpia y sus avisos de ausencia que nadie vio se dan por resueltos (`resuelto_at`): ya no son ciertos; los ya vistos quedan como historia. Marcar ausente o volver a figurar no sube `version`: no cambia nada de lo que el regente clasifica.
- **Un archivo cortado no marca medio maestro como ausente:** si falta más del 10 % de lo que figuraba, no se marca nada, queda `catalogo_maestro.ausentes_sin_marcar` en la bitácora y una advertencia en el log, y el regente lo ve en el panel.
- **El regente ve los avisos** en `/panel/maestro/avisos` (y una tarjeta en el inicio): qué producto, qué cambió o por qué dejó de figurar, y cuándo. Los marca como vistos uno a uno (`MarcarAvisoVisto`) o todos los pendientes de su droguería de una vez (`MarcarTodosLosAvisosVistos`, para cuando llegan muchos); el aviso no se borra: queda quién lo vio y cuándo, y su entrada en la bitácora. La pantalla muestra los 200 más recientes y dice cuántos hay. Si se puede vender con un registro vencido o cancelado sigue en la asesoría legal: la pantalla lo dice.
- **Se programa sola** el día 5 de cada mes a las 2:00 a. m. (hora de Bogotá), sin cruzarse con otra (`withoutOverlapping`, `onOneServer`). **Como corre sola, se nota cuando sale mal:** si el comando no puede empezar (descarga, droguería) o el job falla, queda un error en el log; el job deja en el log todos los conteos; y el panel del regente avisa si el maestro nunca se importó, si la última importación trajo un archivo cortado o si lleva más de 40 días sin actualizarse. La última importación se lee con `HistorialDeAuditoria::ultima()` (solo `Support\Auditoria` toca la bitácora).

**Pendientes de HU-03.5:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Qué estados del registro permiten vender (vencido, cancelado, en trámite de renovación): hoy solo se avisa. Cuando la asesoría responda, el motor lo decidirá y lo publicado saldrá solo de la tienda, como con R05 | Asesoría legal | Asesoría legal |
| 2 | El día de la importación (el 5) es un supuesto: cuando se sepa qué día publica el INVIMA el listado del mes, ajustarlo | Si se sabe | — |
| 3 | El umbral del archivo cortado (10 %) se fijó sin historial; con unos meses de importaciones reales, revisar cuánto cambia el listado de un mes a otro y si conviene un tope absoluto | Tras unos meses | — |
| 4 | ✅ *Hecho (v2.28, HU-03.6):* la importación solo marca ausente lo de `origen = invima`. ~~Las referencias locales no deben marcarse ausentes~~ | HU-03.6 | — |
| 5 | Los errores de la importación programada quedan en el log y en el panel del regente, no llegan por correo ni WhatsApp | M-Notificaciones | Propietario |
| 6 | Con más de una droguería activa, el comando programado necesita `--nit` y la bitácora de los cambios del maestro queda en la droguería que importa. Hoy el sitio responde por una sola (HU-00b) | Multi-droguería | — |

**Cómo quedó lo de las referencias locales (HU-03.6)** *(v2.28, sprint 2)*. RF03-07; doc 03 §6.4 pendientes 2 y 10 (decididos en v2.4).

- **`catalogo_maestro.origen`:** `invima` (de todas las droguerías) o `local`. Una local lleva `drogueria_id` y `creado_por`; una del INVIMA, ninguno (CHECK). Su `cum` es interno (`LOCAL-…`): nunca choca con uno del INVIMA.
- **Solo la ve quien la creó** (criterio 1): el maestro deja de ser «sin global scope». El scope `visibles` deja ver lo del INVIMA y las locales de la droguería actual que no se hayan fusionado; **sin droguería actual, solo lo del INVIMA** (`DrogueriaActual::idSiHay`, que no falla, para lo compartido). Lo que necesita otra cosa lo pide con `withoutGlobalScope('visibles')`: la importación, la lista de locales, el índice del buscador (que es de todo el maestro: quien busca relee con el scope; sin esto, `catalogo:reindexar` desde la terminal borraba las locales del buscador, lo encontró la revisión) y el maestro de un producto retirado.
- **La crea el regente, clasificada** (criterio 2; `CrearReferenciaLocal`, `maestro.clasificar`): lo que diría el INVIMA copiado del empaque y del registro (registro sanitario y su vencimiento obligatorios, no vencido) y la condición de venta, la cadena de frío y el precio máximo de una vez, con la misma regla de la lista de control especial que al clasificar. No pasa por la cola. **El CUM es la llave**: se guarda como lo trae el INVIMA (sin ceros a la izquierda) y no se repite el de una del INVIMA ni el de otra local. **El registro no bloquea**: cubre varias presentaciones; si ya está (comparado sin espacios ni «INVIMA»), se pide confirmar que es otra presentación. Después se activa como producto (HU-04.1) y se recibe como cualquiera.
- **Se corrige** (`EditarReferenciaLocal`): el registro, su vencimiento (el INVIMA lo renueva; vencido no se recibe) y el CUM, con bloqueo optimista y bitácora. Otro CUM borra la propuesta vieja: la próxima importación busca el nuevo. La importación nunca toca una local.
- **La importación propone fusionarla** (criterio 3) cuando trae su CUM (`fusion_propuesta_con`), una sola vez, cada propuesta con su constancia en la bitácora de la droguería de la local, en la misma transacción. Nunca la marca ausente. El inicio del regente lo avisa.
- **El regente compara y confirma** (`FusionarReferenciaLocal`): la pantalla muestra las dos lado a lado (nombre, principio activo, concentración, forma, presentación, registro y cómo se vende).
  - *El producto:* una droguería tiene a lo sumo uno por maestro, contando los retirados. Si la del INVIMA no tiene, el de la local pasa a ella (`producto.maestro_cambiado`; lotes, movimientos y actas no cambian). Si ya tiene, el de la local tiene que estar retirado (HU-04.9) y se queda con la local, como historia; si los dos están vivos, no se fusiona y el mensaje dice cómo destrabarlo. Una local sin producto se fusiona siempre.
  - *La clasificación de la del INVIMA, que es de todas:* si está por clasificar, toma la de la local con las reglas de HU-03.2 contra **su** principio activo: si es de la lista de control especial, o volvió a revisión siendo de control especial, y la local no lo es, no se copia y queda por clasificar. Si se copia, queda `catalogo_maestro.clasificado` con su antes y su después. Si ya estaba clasificada, se respeta; pero un producto de control especial no pasa en silencio a otra condición: se rechaza hasta revisar la del INVIMA. Lo publicado que no deje vender sale de la tienda, y el aviso dice si el precio quedó por encima del máximo.
  - Los códigos de barras pasan a la del INVIMA. La local queda como historia (`fusionada_con`).
  - **O descarta** (`DescartarFusion`, con confirmación): el CUM estaba mal; se borra y no se vuelve a proponer, y se puede corregir después.
- **Pantallas:** `/panel/maestro/locales` (la lista, con las propuestas y la corrección) y `/panel/maestro/locales/nueva`.

**Pendientes de HU-03.6:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | La propuesta se hace solo por CUM. Por registro sanitario podría encontrar más, pero un registro cubre varias presentaciones: confundiría | — | — |
| 2 | El buscador y la ficha no distinguen una local de una del INVIMA (no dice «local»), y una local con propuesta pendiente sigue apareciendo al activar | Con las pantallas del maestro | — |
| 3 | Cuando los dos productos están vivos, la fusión pide retirar el de la local (vender o ajustar sus unidades antes). Pasar sus lotes al de la del INVIMA sería otra historia | Si se pide | Regente |
| 4 | El índice de palabras guarda también las locales de otras droguerías y las fusionadas: no se muestran, pero ocupan candidatos del buscador. Con pocas locales no se nota | Si se nota | — |

**Cómo quedó subir una lista y ver cómo quedaría (HU-05.1)** *(v2.31, sprint 3)*. RF05-01 y RF05-02; riesgos S3-4 y S3-5 (doc 01 §13.3). Antes de construir pasó por la skill de seguridad (subida de archivos).

```sql
importaciones                          -- una lista subida (M05), por droguería
  id, drogueria_id, user_id, archivo_nombre, archivo_ruta (nulo si ya se borró),
  archivo_huella (SHA-256 del archivo como llegó), formato (xlsx|csv),
  hojas (json, leídas al subir), hoja, fila_encabezados,
  categoria_id (por defecto; clave compuesta con la droguería), mapeo (json),
  estado (borrador|cancelada; HU-05.3 y HU-05.4 agregan los suyos), timestamps
  INDEX(drogueria_id, estado, updated_at), INDEX(drogueria_id, archivo_huella)
```

- **Formatos: .xlsx y .csv, nada más.** El lector es OpenSpout 5: lee por flujo sin cargar el libro en memoria y exige PHP 8.4. No abre el .xls de Excel 97-2003; se le pide a la persona guardarlo como .xlsx. PhpSpreadsheet sí lo abre, pero carga el libro entero y evalúa fórmulas: más superficie para lo mismo.
- **El archivo se revisa antes de abrirlo** (`Importacion\ArchivoDeLista`):
  - tipo real con `finfo`, no por la extensión;
  - hasta 5 MB.
  - **Un .xlsx es un zip:** se miran sus entradas sin descomprimir. Se rechaza:
    - si pasa de 40 MB descomprimido, o de 15 MB solo en cadenas compartidas, que el lector lee enteras cada vez que abre el libro (la revisión midió 6 s y 120 MB por apertura con 55 MB);
    - si alguna parte se comprime más de 200 veces (zip bomba);
    - si tiene más de mil entradas, partes cifradas o no tiene `[Content_Types].xml` y `xl/workbook.xml`.
  - **Un .csv** con un byte nulo en cualquier parte no es texto. El «Texto Unicode» de Excel (UTF-16 con BOM) sí se acepta.
- **Un CSV se guarda ya en UTF-8** (`ArchivoDeLista::csvEnUtf8`), decidido con el archivo entero: una «Ñ» en la última fila también cuenta. Lo que no es UTF-8 se lee como Windows-1252. Así el lector no depende de cómo convierta `iconv` en cada sistema (la imagen es Alpine, con musl, y el CI es glibc).
- **Al leer** (`Importacion\LectorDeListas`):
  - **Fórmulas:** de una celda con fórmula se toma el valor que guardó Excel, nunca la fórmula.
  - **XML:** se abre con `LIBXML_NONET`, y PHP 8 no carga entidades externas (hay prueba de XXE).
  - **Tipos:** cada celda conserva su tipo. Un número de Excel llega como número y no pasa por la regla colombiana del punto de miles, que es para lo escrito: un precio calculado de 950,125 no se vuelve 950 125.
  - **Topes:** 5 000 filas de datos (más 20 arriba, para un título y los encabezados), contando solo las filas con algo escrito. Una lista de 300 productos con bordes hasta la fila 10 000 no es una de 10 000. Las columnas vacías del final se quitan, y con datos en más de 100 columnas se rechaza. Las filas vacías se conservan, para que los números de fila sean los de Excel.
  - **Errores:** un archivo dañado es un error para la persona, también si PHP lo avisa con una advertencia (XMLReader o zlib, que Laravel convierte en `ErrorException`). Un error de programación no se disfraza de archivo dañado. *Bajo PHPUnit las advertencias se las queda PHPUnit: la prueba instala un manejador como el de producción para ejercitar ese camino.*
  - **Separador de un CSV:** de «;», «,» y tabulador, el que aparece en más de sus primeras 30 líneas, sin contar lo que va entre comillas. Un título con comas arriba no lo decide.
- **Al subir** se recorre la primera hoja completa: que se lee y que no pasa del tope se sabe al subir, no al importar. Elegir otra hoja la recorre al pedir la vista previa. Una hoja con un nombre de más de 100 caracteres (Excel no pasa de 31) se rechaza.
- **Cada fila se interpreta celda por celda** (`Importacion\InterpreteDeFilas`), con las mismas reglas del panel:
  - **Código de barras:** con `Gtin`. Uno en notación científica (`7,70212E+12`) o con decimales es un error de la fila, nunca un código inventado.
  - **CUM:** como lo normaliza `CumYRegistro`.
  - **Largos:** los de `CrearProductoNoFarmaceutico`.
  - **Precio:** con `PrecioDeLista`.
    - Escrito: acepta además el signo, la sigla y el punto de miles colombiano («$ 12.500», «12.500,50»); rechaza lo ambiguo («12,500») y más de 10 cifras.
    - Número de Excel: se redondea al centavo (decisión tomada al construirlo).
  - **Texto inválido:** un byte que no es UTF-8 se reemplaza antes de limpiar el texto; si no, la celda quedaba vacía sin aviso.
  - **Categoría:** por su nombre sin tildes ni mayúsculas, entre las de `CategoriasParaProductos`. Una celda que empiece por «medicamento» se ignora: no es un error, pero **tampoco dice que la fila sea un medicamento**, porque eso lo decide el maestro en HU-05.2, nunca una celda que se escribe (S3-1).
  - **Fila incompleta:** una fila sin código, CUM ni nombre, o sin precio, tiene error. Una fila vacía en las columnas asignadas se salta.
- **El mapeo** exige el precio y al menos el código, el CUM o el nombre, y una columna por dato. Se guarda en el borrador al pedir la vista previa: la importación (HU-05.3) leerá lo mismo que se vio.
  - Las columnas se sugieren por su encabezado (`CampoDeLista::sinonimos`), solo cuando no es ambiguo (S3-2).
  - «Precio» a secas no sugiere el precio de venta: en la lista de un proveedor suele ser su precio, el costo de la droguería. Tampoco «Costo».
  - «Código» y «Referencia» no sugieren nada: suelen ser el código interno.
- **No hay campos de inventario** en el mapeo: la importación nunca crea inventario (decisión del propietario, 22-11-2026; S3-3).
- **Dónde queda el archivo:** en `storage/app/private/importaciones/<uuid>.<formato>`.
  - Se borra al cancelar.
  - Un borrador olvidado se cancela solo al día siguiente (`catalogo:limpiar-importaciones`, 3:30 a. m., en todas las droguerías).
  - La subida temporal de Livewire va al disco privado: hasta 5 MB y 10 por minuto por persona (`config/livewire.php`). Se borra apenas se copia, junto con el `.json` de metadatos, que Livewire no borra solo.
  - Si guardar falla (disco lleno), no nace el borrador.
- **Quién:** `productos.crear` y `precios.editar` (el administrador), en la ruta, al montar el componente y en cada acción (`Firmante`).
- **Pantalla:** `/panel/productos/importar`, enlazada desde la lista de productos. Muestra la vista previa; qué haría cada fila es HU-05.2, y la importación, HU-05.3.
- **Revisión con contexto limpio:** encontró nueve fallas, todas corregidas con su prueba y su mutación:
  1. una celda con tilde vacía sin aviso;
  2. un .xlsx dañado daba error 500;
  3. los números de Excel pasaban por la regla del punto de miles;
  4. el tope de filas no se revisaba al subir, y contaba filas vacías y columnas de estilo;
  5. errores de subida en inglés o con la clave de traducción;
  6. el separador lo decidía solo la primera línea;
  7. un nombre de hoja largo daba error 500;
  8. el mensaje del precio de muchas cifras era el del cero;
  9. no se revisaba si el archivo se guardó.

  También señaló la sugerencia de «Precio» y la de la categoría «Medicamentos» (S3-1 y S3-2), ya corregidas.

**Pendientes de HU-05.1:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Probar la lectura de un CSV en Windows-1252 dentro de la imagen de producción (Alpine): hoy se convierte con `mbstring`, que no depende de `iconv`, pero no se ha corrido allí | Con el primer despliegue de M05 | — |
| 2 | Si algún día el compose usa `read_only`, OpenSpout y Livewire necesitan un `/tmp` escribible (`tmpfs`) | Si se cambia | — |

**Cómo quedó qué hace cada fila (HU-05.2)** *(v2.32, sprint 3)*. RF05-03; riesgos S3-1, S3-2 y S3-6.

```sql
importacion_filas                      -- lo que haría cada fila, antes de confirmar
  id, drogueria_id, importacion_id (borra en cascada), numero,
  accion (crear|activar|actualizar|sin_cambios|revisar|omitida|error),
  valores (json, ya interpretados), originales (json), errores (json),
  categoria_id, catalogo_maestro_id, producto_id, precio_actual (decimal 12,2),
  parecidos (json: id, cum, nombre, principio_activo), motivo,
  resuelto_por, resuelto_at, timestamps
  UNIQUE(importacion_id, numero), INDEX(importacion_id, accion, numero)
importaciones                          -- gana: duplicados (actualizar_precio|ignorar),
                                       --        filas_analizadas, error_analisis, analisis
```

- **El análisis va a la cola** (`AnalizarListaJob`), por la regla 4, **en tramos encadenados de 1 000 filas**: cada job deja en la cola el siguiente, que sigue desde la última fila y recuerda qué productos ya trajeron las anteriores. Así ningún job se acerca a su `timeout` (280 s), por grande que sea el maestro. *La revisión midió hasta 209 s para 5 000 filas en un solo job con un maestro sintético de 40 000 presentaciones: un análisis que no se podía reanudar.* Es de solo lectura: no crea ni cambia ningún producto (eso es HU-05.3).
  - **Estados:** `borrador` → `analizando` → `analizada`, o `fallida` con el motivo para la persona.
    - Cambiar el mapeo de una analizada la devuelve a borrador y borra su análisis.
    - Se puede cancelar mientras no se haya importado.
    - La limpieza diaria cancela las de más de un día en cualquiera de esos estados.
  - **Cada análisis tiene su número** (`importaciones.analisis`): un job de un análisis anterior que siga vivo no guarda nada.
    - Cada tramo se guarda con la importación bloqueada y solo si sigue «analizando» con su número.
    - Quien la cancela o la vuelve a mapear también la bloquea, y vuelve a mirar el estado dentro del bloqueo (dos pestañas).
  - **El primer job se encola en la misma transacción** que pone «analizando». En producción la cola es la base de datos, así que se guardan juntos o ninguno.
  - **Un análisis detenido** se puede volver a lanzar: diez minutos sin avanzar, porque cada tramo toca `updated_at` (`Importacion::analisisDetenido`). El worker se cayó o el job se perdió.
  - *El `value('estado')` de Eloquent devuelve el enum ya convertido: compararlo con el texto daba siempre «distinto», y el análisis no guardaba nada. Las pruebas lo encontraron.*
- **Qué decide cada fila** (`Importacion\ClasificadorDeFilas`):
  1. **El código de barras aprendido manda** (HU-03.4).
  2. **El CUM** busca en el maestro: el del INVIMA y las referencias locales de la droguería, que guardan el CUM real en `cum_invima`.
     - Si están las dos, es un error hasta que el regente fusione la local.
     - Un CUM que no está es un error que dice qué hacer.
     - Si el código y el CUM dicen cosas distintas, es un error.
  3. **Con un medicamento:** duplicado si ya se vende, `activar` si no.
     - R05 lo decide el motor, con la misma traducción que la activación (`DatosParaElMotor::deMaestro`, una sola).
     - Una referencia local por fusionar es un error, con el mismo predicado que la activación (`CatalogoMaestro::pendienteDeFusion`).
  4. **Sin maestro:** un no farmacéutico con el mismo nombre, marca y presentación es un duplicado. Si no lo hay, la fila va a `revisar`, con su `motivo`, si:
     - comparte una palabra distintiva con un medicamento (`MedicamentosParecidos`, la alarma de HU-04.2);
     - una de sus palabras es el comienzo de la de un medicamento (`ACETAMINOF`, `IBUPROFEN`, porque las listas abrevian). Va por el índice con `LIKE 'palabra%'` y solo sobre palabras del nombre comercial;
     - trae una dosis («500mg», «5 mg/ml») o una forma abreviada («TAB», «JBE», «AMP»…);
     - la lista dice que es un medicamento (categoría «Medicamentos»). Esa fila toma la categoría por defecto, para poder crearla si se confirma.

     Solo si no cumple ninguna se crea; y sin categoría, es un error. Las consultas de parecidos se recuerdan por texto dentro del análisis.
  5. **Dos filas del mismo producto:** la segunda es un error que nombra la primera, también entre tramos.
- **S3-1 en una frase:** un medicamento solo es `activar` o `actualizar` si lo encontró el maestro. La importación nunca confirma por su cuenta que algo no es un medicamento, y lo que se parece por cualquiera de las razones de arriba va a revisión, aunque sean muchas (decisión del propietario).
- **Las filas para revisar** (`ResolverFilaEnRevision`), con quién y cuándo (`resuelto_por`, `resuelto_at`), y tocando la importación para que la limpieza diaria no se lleve una revisión en curso:
  - **Es uno de los parecidos.**
  - **Es otro medicamento:** se escribe su CUM, y vale cualquiera del maestro visible. *La revisión encontró que con solo los cinco parecidos, uno que no estaba entre ellos terminaba confirmado como «no es ninguno de estos».* En las dos, la fila se clasifica con la misma regla (`conMaestro`) y contando las demás filas.
  - **No es un medicamento:** la confirmación dice eso y no «no es ninguno de estos», porque en la bitácora tiene que quedar lo que la persona confirmó. HU-05.3 lo crea con `CrearProductoNoFarmaceutico` pasándole los parecidos como confirmados, y se lo atribuye a `resuelto_por`.
  - **No importarla:** `omitida`.
- **Los duplicados** se deciden para toda la lista: actualizar el precio o dejarlos como están (`DecidirDuplicados`).
  - *Decisiones al construirla:* «actualizar todo lo editable» queda fuera, porque el panel no tiene todavía una acción para editar marca, presentación o categoría, y de un medicamento todo eso lo dice el maestro (R04).
  - «Decidir fila por fila» también queda fuera: con dos opciones globales y «No importarla» en revisión alcanza para empezar, y se agrega si las listas reales lo piden.
- **El resumen** (`AnalisisDeLista`) dice cuántas filas hacen cada cosa y cuántos precios suben y bajan (S3-2), con las primeras 100 para revisar y con error.
- **La pantalla guarda la lista en la URL** (`?lista=…`): se puede recargar o ir a otra pantalla y volver. `mount` la vuelve a buscar acotada a la droguería. El avance va en una barra; la región viva anuncia solo el comienzo y el final. El mapeo no se puede cambiar mientras se analiza.
- **Revisión con contexto limpio:** encontró nueve fallas reales. Todas quedaron corregidas, con su prueba y su mutación:
  1. «no es ninguno» con un medicamento fuera de los parecidos;
  2. nombres abreviados que se creaban;
  3. el CUM de las referencias locales;
  4. la local por fusionar;
  5. la categoría «Medicamentos» que anulaba la de por defecto;
  6. listas «analizando» para siempre;
  7. la lista perdida al recargar;
  8. la limpieza que borraba una revisión en curso;
  9. la carrera de dos pestañas.

  También señaló el riesgo de tiempo con 5 000 filas, ya resuelto con los tramos.
- **Mutaciones:** 47 en total. Las que sobrevivieron mostraron pruebas que faltaban (código contra CUM, volver a analizar, la presentación, la carrera de dos pestañas) y dos revisiones de más que se quitaron. Queda una equivalente: «suben con `>=`», porque una fila `actualizar` nunca tiene el mismo precio.

**Pendientes de HU-05.2:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Medir el análisis con el maestro real (37 000 presentaciones) y una lista real: cuánto tarda cada tramo y cuántas filas van a revisión por las reglas de comienzo, dosis y forma. Si son demasiadas, calibrar con la lista, nunca relajar del lado inseguro | Con la primera lista real (S3-5) | Propietario |
| 2 | ✅ *Hecho en HU-05.3: con «dejarlos como están», el resumen dice «se deja con su precio».* Queda que uno por encima del máximo cuenta como error aunque no se cambiaría: al importar sale como fallo con el mensaje de R05 | Con HU-05.3 | — |
| 3 | Un código de barras de un producto retirado da error, pero el mismo medicamento por su CUM se activa y lo restaura: el resultado depende de la columna. Hoy es lo seguro (el código retirado puede ser de otro producto ahora) | Si se nota | — |

**Cómo quedó importar la lista (HU-05.3)** *(v2.33, sprint 3)*. RF05-05 y RF05-10; riesgos S3-1, S3-4, S3-6 y S3-8.

```sql
importacion_filas                      -- gana: resultado (hecho|ignorada|fallo|sin_resolver), mensaje,
                                       --        creo_producto, codigo_asociado, precio_antes (decimal 12,2)
                                       --        INDEX(importacion_id, resultado, numero)
importaciones                          -- gana: confirmado_por, confirmado_at, terminado_at, error_importacion
                                       -- estados: … analizada → importando → importada
```

- **Confirmar** (`ConfirmarImportacion`): solo una lista `analizada` y solo el administrador (`productos.crear` y `precios.editar`). Pone `importando` con quién y cuándo, lo anota en la bitácora (`importacion.confirmada`) y encola el primer job **en la misma transacción**, como el análisis.
  - *Decisión al construirla:* las filas que siguen en revisión no se importan; salen como «sin resolver». El botón lo dice antes de confirmar.
- **Cada fila hace lo que dijo el análisis con las acciones del panel** (`Importacion\ImportadorDeFilas`), así que ninguna regla se escribe dos veces:
  - `crear` → `CrearProductoNoFarmaceutico`;
  - `activar` → `ActivarProductoDesdeMaestro`;
  - `actualizar` → `CambiarPrecio`, si la lista decidió actualizar los precios;
  - el código de barras de la fila → `AsociarCodigoDeBarras`, también en una fila sin cambios: el producto aprende su código. Si el código es de otro producto, el producto queda y la fila dice que el código no se asoció. *Desviación del criterio 6 de HU-05.2, que pedía fallar la fila:* el producto es lo importante, y el código se arregla en el panel.

  Además:
  - **Una fila resuelta como «no es un medicamento»** se crea con los parecidos confirmados, **a nombre de quien la resolvió**. Los parecidos se confirman por su id: el `cum` del maestro, no el `cum_invima` que se le mostró de una referencia local. *La revisión encontró que con el CUM mostrado la fila de una local no se creaba nunca.*
  - **Resolver una fila queda en la bitácora** (`importacion.fila_resuelta`): la decisión, el motivo y los parecidos que vio la persona. *La revisión encontró que una fila que fue a revisión por una dosis o una forma, sin parecidos, se creaba sin dejar en la tabla inmutable que alguien confirmó que no era un medicamento.*
  - **El precio tachado de una promoción** se le pasa a `CambiarPrecio` tal cual. Si lo rechaza porque ya no es mayor que el nuevo, se cambia sin él y la fila dice que la promoción terminó. La regla queda en un solo lugar.
  - **Un medicamento retirado** que la lista trae vuelve a activarse, como en el panel, y la fila lo dice.
  - **El mismo no farmacéutico** (nombre, marca y presentación) es un solo scope, `Producto::mismoNoFarmaceutico`, para el análisis y la importación.
- **Nada se pisa si cambió después del análisis (S3-8):**
  - El análisis guardó `precio_actual`. Si el precio del panel ya es otro, la fila falla y dice cuál es.
  - Entre la lectura y el cambio, `CambiarPrecio` compara la `version`: gana quien llegó primero, y la otra fila sale como conflicto con un mensaje propio.
  - Un producto retirado no revive. Uno que alguien creó o activó después del análisis no se duplica ni se toca.
  - Un medicamento que el regente fusionó falla con su mensaje, y la lista sigue.
  - Si el maestro trajo un medicamento parecido después (la actualización mensual), `CrearProductoNoFarmaceutico` lo rechaza: **un medicamento no entra como no farmacéutico ni por esa rendija (S3-1)**.

  Los mensajes mandan a corregir en el panel, no a «volver a analizar»: al terminar, el archivo ya no está.
- **La cola** (`ImportarListaJob`) va en tramos encadenados de hasta 300 filas o 200 segundos, lejos del `timeout` (280 s).
  - **Cada fila es una transacción, con la fila bloqueada** (`lockForUpdate` sobre `importacion_filas`): el producto, su código y el resultado quedan juntos o no queda nada.
    - Una fila con resultado no se vuelve a tocar: dos jobs de la misma lista a la vez no la importan dos veces.
    - `tests/Concurrencia/ImportacionConcurrenteTest.php` lo prueba con dos procesos reales. Sin el bloqueo, las filas que cambian el precio terminan como fallidas por la `version`.
    - El orden de los bloqueos es fila → maestro → producto. El panel nunca bloquea `importacion_filas`, así que no hay ciclo con él (doc 07 #22).
  - **Un error del sistema en una fila no detiene la lista:** la fila queda «no se pudo importar», sin el texto del error, y se sigue. Al log van la clase y el código. Solo los errores pasajeros detienen el job, que se reintenta y repite la fila: un deadlock, una espera de bloqueo o la conexión caída (los detectores de Laravel). *La revisión encontró que una sola fila con un error inesperado detenía la importación para siempre: «Reanudar» volvía a chocar con ella.*
  - **Si el worker se cae** (un despliegue), el job vuelve a la cola al vencer el `retry_after` (300 s) y sigue donde iba, hasta tres intentos. Después, o si un error del sistema la detiene, queda un mensaje para la persona y se **reanuda** desde la pantalla. También se ofrece reanudar una que lleva diez minutos sin avanzar (`Importacion::importacionDetenida`).
  - **Al terminar**, una sola vez aunque dos jobs lleguen al final (un UPDATE condicional):
    - queda `importada`, con su hora;
    - en la misma transacción, la bitácora guarda `importacion.terminada` con el archivo, su huella, las filas y cuántas se crearon, activaron, cambiaron de precio, quedaron sin cambios, fallaron o quedaron sin resolver (RF05-10);
    - después se borra el archivo, porque lo importado queda en las filas.
- **El reporte** (`ReporteDeImportacion`) es un **Excel (.xlsx), no un CSV**, con cada celda escrita como texto. *Desviación del criterio 3, que pedía CSV.*
  - Un código de barras se ve completo, con sus ceros, cuando en un CSV Excel lo mostraba como `7,70212E+12`.
  - Nada que empiece por `=`, `+`, `-` o `@` se ejecuta (S3-4), y no hace falta agregarle un apóstrofo al dato, así que el reporte corregido se puede volver a subir.
  - Trae todas las filas, primero las que no se importaron: número en el archivo, lo que decía, qué decía el análisis, el resultado y el motivo.
  - Un CSV no puede meter un `=` en el reporte: el lector de HU-05.1 lee esa celda como fórmula sin valor, o sea vacía.
- **La pantalla:**
  - «Importar la lista» resume lo que va a pasar y pide confirmación.
  - Mientras importa, la sección se refresca cada dos segundos, también con un mensaje de detenida, porque el job puede seguir solo.
  - Al terminar, muestra el resumen y la descarga.
  - **«Listas recientes»**, bajo la subida, lleva a cualquier lista no cancelada. *La revisión encontró que, al salir de la pantalla, el reporte quedaba en una URL que nadie conservaba.*
  - Una importación en curso o terminada no se cancela, ni la limpia la tarea diaria: es el registro que HU-05.4 usa para deshacerla.
  - Con «dejarlos como están», el resumen ya no dice «cambia el precio» (pendiente #2 de HU-05.2).
- **Revisión con contexto limpio:** encontró 17 puntos. Quedaron corregidos, con su prueba y su mutación:
  - la fila con un error inesperado que detenía todo;
  - la confirmación sin bitácora;
  - los parecidos identificados de dos formas;
  - el reporte en CSV;
  - los mensajes que mandaban a volver a analizar;
  - el conflicto de `version` con el texto del panel;
  - `precio_antes` en filas fallidas;
  - la promoción que terminaba en silencio;
  - la consulta duplicada del mismo no farmacéutico;
  - el código muerto de «un intento anterior»;
  - el reactivado sin aviso;
  - `terminar` sin transacción;
  - la pantalla sin sondeo en la rama de error, sin doble clic protegido y sin listas recientes;
  - el resumen calculado en cada sondeo.

  Quedan como pendientes los tres de abajo.
- **Mutaciones:** 43.
  - Una equivalente: atrapar `LogicException` en vez de `CodigoRechazado`, que es una `DomainException`. Se repitió con otra excepción.
  - Sobrevivientes que mostraron pruebas que faltaban: quien confirma sin permiso para asociar códigos, la marca del mismo no farmacéutico y el bloqueo de la fila. Este último sobrevivía con una lista que solo creaba productos, porque el índice del slug también la protege; las filas que cambian el precio lo delatan.

**Pendientes de HU-05.3:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | ✅ *Hecho en HU-05.5: la lista guarda su proveedor, y la bitácora `importacion.terminada` lo lleva.* ~~El proveedor de la lista no se registra (criterio 4)~~ | Con HU-05.5 | — |
| 2 | Dentro de la transacción de la fila, los reintentos internos de las acciones (el slug de `CrearProductoNoFarmaceutico`, el deadlock de `ActivarProductoDesdeMaestro`) no corren: una carrera con el panel en el mismo instante se vuelve un error pasajero que repite el job, o una fila «no se pudo importar» | Si se nota | — |
| 3 | Al importar, una fila `crear` que no pasó por revisión solo vuelve a mirar los parecidos exactos, no la regla de comienzo de palabra: si el maestro cambia entre el análisis y la importación, ese caso pasaría (S3-1, probabilidad baja) | Con la primera lista real | — |

**Cómo quedó deshacer una importación (HU-05.4)** *(v2.34, sprint 3)*. RF05-11; riesgo S3-2.

```sql
importacion_filas                      -- gana: precio_anterior_antes (decimal 12,2), version_importada,
                                       --        deshecho (deshecha|no_se_pudo), mensaje_deshacer
importaciones                          -- gana: deshecha_por, deshacer_at, deshecha_at, error_deshacer,
                                       --        deshacer_correlation_id
                                       -- estados: … importada → deshaciendo → deshecha
```

- **Cuándo:** solo una importación `importada` hace menos de 24 horas, contadas desde que **terminó** (`Importacion::sePuedeDeshacer`, `PLAZO_PARA_DESHACER`; a las 24 horas justas ya no), y solo si dejó algo que deshacer. Una ya deshecha no se deshace otra vez, y una que todavía se importa tampoco.
  - La pide el administrador (`productos.editar` y `precios.editar`) con `DeshacerImportacion`. Pone `deshaciendo`, anota quién, cuándo y el `correlation_id` de la petición, y encola el job en la misma transacción.
  - Una reversión detenida se reanuda pidiéndola otra vez. **Reanudar no mira el plazo**: termina lo que se pidió a tiempo, y lo que cambió entre medio no se toca (abajo).
- **La cola** (`DeshacerImportacionJob`) va como la importación: en tramos, cada fila en su transacción con la fila bloqueada, y un error del sistema en una fila no detiene las demás.
  - Esa parte vive en **`Importacion\FilaPorFila`**, compartida con `ImportarListaJob`. Es el segundo caso, y se abstrajo entonces; al log van la importación, el paso y la fila.
  - Solo recorre las filas en las que la importación dejó algo (`scopeParaDeshacer`) y que no se han deshecho: deshacer dos veces es deshacer una (criterio 4).
  - `tests/Concurrencia/ImportacionConcurrenteTest.php` lo prueba también con dos procesos deshaciendo a la vez: sin la revisión dentro del bloqueo, el segundo deja filas como «no se pudo».
  - **Todo lo que hace lleva el `correlation_id` de la petición que la pidió**, también si se reanudó desde otra: el job lo pone en el Context.
  - **Si quien la pidió ya no puede** (se desactivó, cambió de rol), el job se detiene antes de tocar nada, sin reintentos, con un mensaje. Otro administrador la reanuda y firma desde ahí; la bitácora guarda a los dos. *La importación (HU-05.3) quedó igual: quien la reanuda firma lo que falta.*
- **Qué deshace cada fila** (`Importacion\DeshacedorDeFilas`), con las acciones del panel:
  - **Un producto que creó o activó** se retira (`RetirarProducto`, HU-04.9). Un medicamento que la importación reactivó vuelve a quedar retirado.
  - **Un precio que cambió** vuelve al anterior, con el precio tachado que la importación ahora guarda en `precio_anterior_antes` (`CambiarPrecio`, con R05 y la bitácora).
  - **Un código de barras que asoció** se quita (`QuitarCodigoDeBarras`), si sigue siendo el que asoció: apunta al mismo producto, o a su maestro en un medicamento (`CodigoBarras::destinoDe`, una sola definición con `AsociarCodigoDeBarras`), y no se volvió a asociar después. Si cambió, se deja y la fila lo dice.
  - **Primero la acción que se puede rechazar y al final el código:** un rechazo llega antes de cambiar nada, y la fila se deshace entera o nada. *La revisión encontró que el código se quitaba antes de intentar el retiro.*
- **Lo que cambió después de la importación no se toca:**
  - Cada fila guarda la `version` en que la importación dejó el producto (`version_importada`). Deshacer se la pasa a `RetirarProducto` y `CambiarPrecio`: si alguien lo cambió, publicó o le abrió una promoción después, su bloqueo optimista lo rechaza y la fila sale «no se pudo deshacer». La regla vive en un solo lugar, el de las acciones.
  - *La revisión encontró que solo se comparaba el precio: un producto creado y luego publicado se retiraba, y una promoción abierta después con el mismo precio se pisaba.*
  - Tampoco se retira un producto con **movimientos de inventario desde que se confirmó la importación**: un contrato nuevo de Inventario, `ConsultaInventario::conMovimientosDesde`, y todo lote nace con su movimiento de entrada. *Desviación del criterio 2, que decía «lotes o movimientos» sin fecha:* un medicamento reactivado trae los lotes de antes de retirarse, y contándolos nunca se podría devolver a como estaba.
  - Las filas importadas antes de esta historia no tienen `version_importada` ni el tachado anterior: no se tocan, y la fila lo dice.
- **La bitácora** registra:
  - `importacion.deshacer` (o `deshacer_reanudado`), con quién;
  - cada retiro, precio y código, de la acción del panel que los hizo;
  - `importacion.deshecha`, con cuántas filas se deshicieron y cuántas no, en la misma transacción que la marca, una sola vez.
- **El reporte** de una importación deshecha suma dos columnas, «Al deshacer» y su motivo, y pone primero las filas que no se pudieron deshacer.
- **La pantalla:**
  - En una importada dentro del plazo y con algo que deshacer, aparece «¿Se equivocó de archivo o de columnas?», con la hora límite, lo que hace y lo que no toca, y el botón «Deshacer la importación» con confirmación.
  - Mientras deshace, muestra el avance; detenida, el motivo y «Reanudar».
  - Al terminar, cuántas filas se deshicieron y cuántas no, y lo que había hecho la importación antes de deshacerla.
  - Pasado el plazo no se ofrece.
- **Revisión con contexto limpio:** encontró 14 puntos.
  - Corregidos con su prueba y su mutación:
    - el producto cambiado después que se retiraba;
    - la promoción que se pisaba;
    - el código quitado antes de un retiro rechazado;
    - la regla del destino del código en dos lugares;
    - el `correlation_id` que cambiaba al reanudar;
    - el firmante fijo y la autorización negada que cerraba la reversión;
    - el código vuelto a asociar;
    - las pruebas del plazo, de «dos veces» y de la pantalla deshaciendo;
    - los textos (cero filas, nada que deshacer, una deshecha que parecía vigente, «todavía se importa»);
    - el log de `FilaPorFila`.
  - Quedan los pendientes de abajo.
- **Mutaciones:** 37.
  - Equivalente, y quitada: la transacción dentro de cada fila al deshacer, porque el orden ya garantiza que un rechazo llegue antes de cambiar nada.
  - Las demás sobrevivientes mostraron pruebas que faltaban: el plazo exacto con el reloj congelado, el código vuelto a asociar al mismo producto, las cero filas y la revisión dentro del bloqueo, que solo se ve con dos procesos.

**Pendientes de HU-05.4:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Publicar un producto después de importarlo también le sube la `version`: deshacer ya no lo retira («alguien lo cambió»). Es el lado seguro, pero si el propietario publica en seguida lo que importa, deshacer servirá poco para los productos nuevos | Con la primera lista real | Propietario |
| 2 | Una recepción simultánea a la reversión puede dejar un producto retirado con un lote nuevo: la misma carrera que ya acepta `RetirarProducto` (doc 07 #25) | Si pasa | — |
| 3 | La prueba del `correlation_id` corre con la cola `sync`: que el Context viaje en la carga del job de la cola `database` es el mecanismo estándar de Laravel, y además el job lo vuelve a poner desde la importación | — | — |

**Cómo quedó recordar el mapeo de cada proveedor (HU-05.5)** *(v2.35, sprint 3)*. RF05-04; HU-04.3a.

```sql
importaciones                          -- gana: proveedor_id (clave compuesta a proveedores), encabezados (json)
                                       -- INDEX(drogueria_id, proveedor_id, estado, terminado_at)
```

- **El proveedor de la lista** se elige antes de subir el archivo o después, mientras se mapea (`SubirLista`, `ElegirProveedorDeLista`): uno activo de la droguería. Catalogo los pide por un contrato nuevo de Inventario, `ConsultaProveedores` (`activos()`, `nombre()`), sin importar su modelo. La importación lo guarda, y la bitácora `importacion.terminada` y las pantallas lo muestran: queda resuelto el pendiente #1 de HU-05.3.
- **No hay tabla de plantillas.** *Desviación del modelo del §6.4, que traía `plantillas_importacion` y `importaciones.plantilla_id`.*
  - La plantilla de un proveedor es **su última lista importada en la que algo se importó** (`ListasSubidas::plantillaDe`), con su hoja, su fila de encabezados, su mapeo y la fila de encabezados entera (`importaciones.encabezados`, que guarda `MapearLista` cuando todavía tiene el archivo).
  - *La revisión encontró que una tabla aparte guardaba también el mapeo de una importación que después se deshizo, justamente por mapear mal, y el de una en la que todo falló.* Derivada, una lista deshecha (HU-05.4) o sin nada importado no cuenta, y vuelve la anterior.
- **Cómo se pone sobre un archivo nuevo** (`ListasSubidas::segunPlantilla`):
  - La hoja con el mismo nombre, sin tildes ni mayúsculas. Si el libro ya no la trae, se abre la primera y se dice.
  - La fila de encabezados de la plantilla.
  - Cada dato en la columna con **el mismo encabezado**, donde esté. Las columnas se recuerdan por nombre, no por posición.
  - Si la persona cambia la hoja o la fila, o elige el proveedor después de subir, la plantilla se pone otra vez sobre lo elegido. Al recargar la página también vuelve.
- **No adivina (criterio 3).** Un dato cuyo encabezado ya no está, o está dos veces, o no tenía encabezado, queda sin asignar: se dice por qué y su selector se marca con el error. También se señalan:
  - los encabezados nuevos;
  - los que la lista anterior tenía (asignados o no) y ya no vienen, porque que desaparezca «Costo» es la señal de que el proveedor reorganizó la lista;
  - la hoja que no apareció;
  - la categoría por defecto que ya no se puede usar;
  - por qué no se pudieron leer los encabezados.

  Con la plantilla no se usan los sinónimos de la sugerencia de HU-05.1.
- **Directo a la vista previa (criterio 2)** solo al subir y solo si todo calza: mapeo completo, los mismos encabezados, la misma hoja y la categoría vigente. El aviso dice de qué proveedor, qué hoja y qué fila se usaron. Cambiar el mapeo a mano quita el «como en la última lista».
- *Decisión al construirla:* un dato cuya columna no tenía encabezado nunca permite ir directo, aunque el archivo sea idéntico: el criterio 1 recuerda las columnas por nombre.
- **Revisión con contexto limpio:** encontró 14 puntos.
  - Corregidos con su prueba y su mutación:
    - la plantilla de una importación deshecha;
    - la hoja que no aparecía y se cambiaba en silencio;
    - la plantilla perdida al recargar;
    - los encabezados no asignados que desaparecen;
    - la plantilla perdida al cambiar la fila o la hoja, y el proveedor que no se podía elegir después;
    - la categoría que se perdía en silencio;
    - el proveedor en la bitácora y en las pantallas;
    - el motivo real de una fila de encabezados que no se lee;
    - las lecturas de más (la plantilla devuelve las columnas ya leídas);
    - la carrera al guardar la plantilla, que desapareció con la tabla;
    - los textos y la accesibilidad;
    - la regla de nombres de este documento.
- **Mutaciones:** 28 sobre el diseño final, y 15 sobre el primero, el de la tabla. Dos equivalentes, quitadas: la guarda de un encabezado vacío, que nunca se indexa, y el aviso en `completa()`, que ya implica un mapeo vacío. Una sobreviviente mostró que faltaba la prueba de elegir a mano la hoja que cambió de nombre.

**Cómo quedó el inventario inicial (HU-05.7)** *(v2.36, sprint 3)*. `/panel/inventario/inicial`; ADR-16; R12; riesgo S3-3; Res. 1403 de 2007.

```sql
inventarios_iniciales                  -- INMUTABLE · el acta (ADR-16)
  id, drogueria_id, registrado_por, registro_firmante, registrado_at,
  observaciones, clave_idempotencia, correlation_id, created_at
inventario_inicial_items               -- INMUTABLE · un renglón por lote
  id, drogueria_id, inventario_inicial_id, producto_id, producto_nombre, numero_lote,
  fecha_vencimiento, vencimiento_solo_mes, cantidad, costo_unitario (nulo si no se sabe),
  registro_sanitario, registro_estado, registro_vence, registro_vigente, requeria_frio,
  resultado(apto|no_apto), motivo, lote_id (único)
  CHECK(apto: con lote, sin motivo y con registro · no apto: con motivo · sin registro: sin lote)
cierres_inventario_inicial             -- INMUTABLE · una fila por droguería
  drogueria_id (PK), cerrado_por, registro_firmante, cerrado_at, correlation_id
```

- **Quién:** el regente, con un permiso nuevo y exclusivo, `inventario.inventario_inicial`, que exige registro vigente. El acta guarda el número del registro del día del acta, y la bitácora recibe `inventario_inicial.registrado` e `inventario_inicial.cerrado`. Quien ve el inventario consulta las actas en la misma pantalla.
- **Qué revisa:**
  - lo mismo que la recepción, con `ReglasDeEntrada`: el producto de la droguería y vigente; ni por clasificar ni de control especial; el número de lote; un vencimiento a más de 10 años; el costo;
  - además, un vencimiento de hace más de 5 años, que casi seguro es un año mal escrito;
  - las observaciones sin documentos, teléfonos ni correos, como el ajuste, porque el acta no se borra.
- **No apto:**
  - vencido o sin la vida útil del motor: entra, queda fuera de la venta y lista para la baja; el motivo distingue «venció» de «no alcanza»;
  - registro INVIMA no vigente: no entra, y el acta lo dice.
- **Todo o nada**, con la transacción reintentada ante un deadlock. Si algo cambió entre la revisión y el registro (el producto se retiró, o el inventario inicial se cerró), no queda nada y se dice por qué. La misma clave del formulario devuelve la misma acta.
- **La pantalla:** el lector de código de barras elige un producto que el catálogo ya conoce, o se busca por nombre. Cada lote lleva número, vencimiento, unidades y costo si se sabe. Al firmar, aparece el acta. Con actas registradas, el regente ve «¿Terminó de contar todos los estantes?» y el cierre, con confirmación; cerrado, solo se consulta. El menú del panel lo ofrece a quien ve el inventario.
- **Revisión con contexto limpio:** encontró 19 puntos.
  - Corregidos:
    - la ventana, que reemplaza «uno solo por producto»;
    - la regla de qué puede tener lotes, que estaba en dos lugares;
    - la baja con fecha anterior al ingreso;
    - lo sin costo escondido en la alerta;
    - la bitácora;
    - el `EntradaRechazada` que llegaba como error 500;
    - los reintentos ante un deadlock;
    - los datos personales en las observaciones;
    - la integridad del acta en la base;
    - el enum `OrigenLote`;
    - la regla de arquitectura de la puerta;
    - la clave del formulario;
    - el vencimiento demasiado viejo;
    - el `down()`, que dice que no se revierte con datos;
    - los textos;
    - las pruebas que no medían lo que decían.
  - Quedan los pendientes de abajo.
- **Mutaciones:** 46 entre las dos versiones. Una equivalente: el «ya está cerrado» antes de escribir el cierre, que la clave primaria repite con el mismo mensaje. Las que sobrevivieron mostraron pruebas que faltaban: la carrera con el cierre, «venció» contra «no alcanza», el renglón del error y que `RegistrarEntrada` también exija las reglas.

**Pendientes de HU-05.7:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Confirmar la ventana que reemplaza «uno solo por producto», y que el cierre lo hace el regente antes de abrir la tienda | Al revisar el sprint | Propietario |
| 2 | Lo de registro INVIMA no vigente no entra al inventario: su devolución o destrucción no queda en ningún acta del sistema, solo en la de inventario inicial | Con la devolución a proveedor (M04) | Regente |
| 3 | El inventario inicial no pregunta el estado del empaque ni si el producto de cadena de frío estaba en la nevera, como sí la recepción | Al revisar el sprint | Regente |
| 4 | Los códigos de barras que se leen al contar no se aprenden (la recepción sí los asocia): el lector solo elige un producto que ya se conoce | Con HU-05.6 | Propietario |
| 5 | La misma clave del formulario con otros lotes devuelve la primera acta sin avisar (la recepción hace lo mismo) | Si se nota | — |

**Cómo quedó la clasificación del regente (HU-03.2)** *(v2.12, sprint 2)*. La primera pantalla del panel: `/panel/maestro` (cola), `/panel/maestro/{id}` (ficha) y `/panel/maestro/control-especial` (lista).

```sql
principios_control_especial            -- de todas las droguerías, como el maestro
  id, nombre(unique, mayúsculas sin tildes), agregado_por, timestamps
```

- **`maestro.clasificar` es un permiso exclusivo, como `formulas.validar`:** solo el director técnico, y solo con registro sanitario vigente, al asignarse y en cada uso (`PersonalSanitario::PERMISOS_EXCLUSIVOS`). El administrador no lo tiene aunque sea la misma persona (decisión del propietario).
- **La pila del panel vive en un solo lugar:** el grupo de middleware `panel` (sesión, `auth.session`, personal activo, dos pasos) y el alias `permiso:…`, que deja en la bitácora cada intento sin permiso. Los middlewares propios se registran como persistentes en Livewire: si no, una acción de un componente (otra petición, a `/livewire/update`) se saltaría lo que exige la ruta. Cada componente verifica el permiso también en `mount` y en cada acción.
- **La lista de control especial la mantiene el regente** (decisión del propietario: el INVIMA no marca el control especial y el listado oficial no está en datos abiertos). Solo advierte: si el principio activo contiene uno de la lista y se clasifica de otra forma, hace falta un motivo, que queda en la bitácora. Mientras la lista esté vacía no hay advertencias, pero nada sin clasificar se vende.
- **El precio máximo se valida y se guarda como texto** (hasta 10 enteros y 2 decimales, mayor que cero), nunca como float.
- **La cola** separa lo que la droguería ya activó (pocos, siempre arriba) del resto, paginado por nombre con el índice `(clasificado_at, nombre_comercial)`: con el maestro real, una página tarda 16 ms (mezclados y ordenados por «activado», 480 ms). Busca con LIKE por nombre, principio activo o CUM, con los comodines escapados; la búsqueda tolerante a errores es HU-03.3.

**Lo que agregó la revisión de contexto limpio (v2.12):**
- **Bloqueo optimista con `version`** (regla 9): el regente solo guarda si la fila sigue siendo la que vio. La importación sube `version` y bloquea las filas que lee (`lockForUpdate`): sin eso, si el INVIMA cambiaba una tableta por un inyectable mientras el regente tenía la ficha abierta, quedaba clasificado el inyectable, y una clasificación hecha entre la lectura y la escritura del importador se salvaba de volver a revisión.
- **Lo que era control especial** y volvió a *por clasificar* se marca en la cola y en la ficha, y sacarlo de control especial exige motivo, esté o no en la lista.
- **La lista llega tarde:** cada principio muestra cuántos medicamentos ya clasificados fuera de control especial lo contienen, con enlace para revisarlos.
- **La advertencia compara por palabra completa** y normaliza el texto pegado de un PDF (espacios duros, de ancho cero, tildes descompuestas). No reconoce sinónimos: si el INVIMA usa otro nombre, va también en la lista.
- **La acción misma exige el permiso** a quien firma (por el proveedor de autenticación, sin importar el modelo de Identidad), no solo la ruta. Cada componente lo revisa en `boot()`, en cada petición.
- **El precio lo valida `Shared\Valores\Pesos`** (una sola regla de formato) y acepta la coma decimal del teclado en español. Si el máximo nuevo deja productos activos por encima, se le avisa al regente: R05 los deja de vender.
- **Una regla de arquitectura nueva:** los componentes Livewire no consultan modelos (`Modelo::query()`…); la anterior solo veía importaciones de `Illuminate\Database` y se le pasaba.

**Pendientes de HU-03.2:**

| # | Pendiente | Cuándo |
|---|---|---|
| 1 | La carrera importación–regente está resuelta por el bloqueo de filas y `version`, razonado y probado por partes, no con dos procesos reales a la vez (como `tests/Concurrencia`) | Si aparece un caso |
| 2 | En el mostrador (M13), si un medicamento sin clasificar se vende en persona lo decide el regente; hoy el motor solo niega la venta en línea | M13 |

**Cómo quedó el buscador del maestro (HU-03.3)** *(v2.13, sprint 2)*. `Catalogo\Consultas\BuscarEnMaestro`: el personal encuentra un medicamento por nombre comercial, principio activo o CUM, aunque lo escriba con errores. Lo usarán la activación (HU-04.1) y la recepción (HU-04.3); la cola del regente sigue con su LIKE, que también busca por pedazos del CUM.

```sql
maestro_palabras                       -- índice derivado del buscador
  catalogo_maestro_id, palabra(60), en_nombre(bool)
  PRIMARY(catalogo_maestro_id, palabra), INDEX(palabra)
```

- **Un índice de palabras propio, no FULLTEXT.** Se probó FULLTEXT con n-gramas y se midió con el maestro real: cualquier búsqueda coincidía con 36.000 de las 37.000 presentaciones y ordenarlas tardaba hasta un segundo; además, InnoDB no ve en un índice FULLTEXT lo que no está confirmado. Con el índice de palabras, 20–65 ms.
- **Qué se indexa:** las palabras de nombre comercial, principio activo, concentración, forma farmacéutica y laboratorio, normalizadas (`TextoDeBusqueda`: sin tildes, números separados de las letras, y los trozos cortos que mezclan letras y números también enteros: «B12», «Q10»), de tres letras o más, o números. **Nunca el código ATC ni la vía.**
- **Cómo compara:** cada palabra escrita tiene que parecerse a una palabra de la presentación: igual, que la empiece («acetam») o, si tiene cinco letras o más, a Levenshtein con parecido de 0,75 («losartn», «lsoartan»). Solo se comparan las palabras del índice con la misma primera letra: **un error en la primera letra no se tolera**. Los números, solo iguales: 50 mg no es 500 mg. **Si una palabra escrita no está en ningún producto, no hay resultados**: ignorarla hacía que «dolor de cabeza» trajera DOLORAN (medido con el maestro real).
- **Orden:** por parecido; a igual parecido, primero lo que lo tiene en el nombre comercial (lo que se ve en la caja). Si hay más de 500 candidatos, entran primero los que tienen la palabra en el nombre.
- **CUM:** completo (también con espacios: «20048021 - 41») o el comienzo del expediente.
- **Quién lo mantiene:** el modelo al guardarse (si cambió el texto), la importación del INVIMA en cada bloque (y repara lo que esté sin indexar, aunque no haya cambiado) y `php artisan catalogo:reindexar`, con la misma función (`IndiceDePalabras::reconstruir`, todo o nada).
- **Ojo con los síntomas:** el INVIMA registra nombres comerciales que dicen la indicación («… CONTRA LOS SÍNTOMAS DE LA GRIPA», «NORAVER TOS»): «gripa» o «tos» encuentran esos productos por su nombre. En el panel es encontrar un producto por su nombre registrado. **En la tienda pública sería recomendar medicamentos para un síntoma: este buscador no se reutiliza allí sin decidirlo antes** (pendiente de M06).
- **Riesgo de nombre parecido:** «olsartan» encuentra OLMESARTAN. Al activar o recibir (HU-04.1, HU-04.3), la pantalla tiene que mostrar el principio activo y la concentración junto a cada resultado.
- **Costo:** la importación del maestro completo pasa de ~9 s a ~24 s. El `retry_after` de las colas sube a 300 s y el job a 280 s de tope.
- **Trampa encontrada al medir:** PHP convierte en entero la clave «500» de un arreglo, y MySQL, al comparar la columna de texto con un número, deja el índice: la búsqueda pasaba de 30 ms a casi 2 s. Las palabras se pasan siempre como texto.

**Pendientes de HU-03.3:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | **El buscador de la tienda pública** (R03: un medicamento solo aparece si se busca). Con nombres registrados que dicen la indicación, buscar «gripa» devolvería medicamentos: ¿se excluyen las palabras de indicación, se exige coincidir con el principio activo o la marca, o se acepta? | Antes de M06 | Propietario y asesoría legal |
| 2 | En una base que ya tenía el maestro antes del buscador: correr `php artisan catalogo:reindexar` una vez (o reimportar) | Al desplegar este paso | — |
| 3 | `DB_QUEUE_RETRY_AFTER` / `REDIS_QUEUE_RETRY_AFTER` en producción no pueden quedar en 90: el job de importación tiene 280 s de tope. Va al checklist de despliegue | Primer despliegue | — |
| 4 | Una actualización masiva del maestro con `query()->update()` sobre los campos buscables (HU-03.5) se salta el índice: tiene que llamar a `reconstruir` | HU-03.5 | — |

**Cómo quedó la activación de medicamentos (HU-04.1)** *(v2.14, sprint 2)*. `/panel/productos/activar`: el administrador busca en el maestro (con el buscador de HU-03.3) y activa con el precio. `ActivarProductoDesdeMaestro`:

- **Solo el administrador** (`productos.crear` y `precios.editar`, decisión del propietario), exigido por la ruta, por el componente en cada petición y por la acción a quien firma (`Support\Autorizacion\Firmante`, que también usa la clasificación del regente).
- **R05 lo decide el motor** (`precioPermitido`), no la acción, y con la fila del maestro bloqueada: si el regente baja el máximo en ese instante, una de las dos operaciones espera a la otra.
- **El texto de un medicamento tiene una sola fuente: el maestro** (R04). `productos.nombre` queda solo como etiqueta interna (copia del nombre comercial); `marca` y `presentacion` quedan en nulo. `ConsultaCatalogo` devuelve el nombre del maestro, así que si el INVIMA lo cambia, cambia para todos. Cierra el pendiente 1 del compliance del paso 4 (abajo).
- **Categoría «Medicamentos», oculta**, que el sistema crea la primera vez (decisión del propietario): agrupar medicamentos por para qué sirven sería información de indicación. El modelo `Categoria` se niega a guardarla como navegable, venga de donde venga el cambio.
- **Una sola vez por droguería**, garantizado por la base: `UNIQUE(drogueria_id, catalogo_maestro_id)` en `productos` (`productos_un_maestro_por_drogueria`). Solo un choque con *ese* índice se reporta como «ya está activo»; cualquier otro se propaga.
- **Si estaba borrado, se restaura como uno nuevo:** con el precio nuevo, sin publicar, sin destacar, sin precio anterior y con domicilio permitido. Lo que tenía era de otro momento; publicarlo es HU-04.5.
- **Quien firma tiene que estar activo:** `Firmante` rechaza una cuenta desactivada aunque conserve el rol, también desde la consola o un job.
- **Se bloquea el maestro, no el producto.** Un `SELECT … FOR UPDATE` sobre un producto que todavía no existe toma un bloqueo de hueco, y dos activaciones simultáneas (incluso de medicamentos distintos) caían en deadlock en MySQL 8.4. La categoría se crea antes y en su propia transacción. Lo prueba `tests/Concurrencia/ActivacionConcurrenteTest.php` con procesos reales, contando los deadlocks en `information_schema.innodb_metrics`: con el bloqueo sobre el producto, las dos pruebas fallan.
- **El precio escrito** lo convierte `Catalogo\Data\PrecioEscrito` (con `Shared\Valores\Pesos`): una sola regla para el precio de venta y el máximo regulado, con la coma decimal del teclado en español.
- Junto a cada resultado se muestran el principio activo y la concentración: el buscador tolera errores y «olsartan» también encuentra OLMESARTAN.
- `#[Locked]` en el componente evita que el navegador cambie el medicamento elegido a mano, pero no es la barrera: `elegir()` es pública y recibe cualquier id. La barrera es la acción, que exige permisos a quien firma y valida el maestro.

**Pendientes de HU-04.1** *(v2.14)*:

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | ¿Se puede activar un medicamento de **control especial**? Hoy sí: se activa y el motor impide publicarlo y venderlo en la web (R01). Falta decidir si debe existir como producto antes de M16 | Antes de HU-04.3 | Propietario |
| 2 | ¿Se puede activar un medicamento con el **registro sanitario vencido o cancelado**? La importación solo trae los vigentes, pero un registro puede vencer después. Es el pendiente 5 del compliance (abajo) | Antes de HU-03.5 | Asesoría legal |
| 3 | ✅ *Hecho en HU-04.4:* «Ya activo: ver» lleva a la ficha del producto. ~~El criterio 5 («me lleva al existente») se cumple a medias~~ | HU-04.4 | — |
| 4 | ✅ *Cumplido en HU-04.4:* la ficha de un medicamento muestra el texto del INVIMA sin campos para cambiarlo; `CambiarPrecio` solo toca precio y precio anterior. ~~HU-04.4 no puede volver editables `nombre`, `marca` ni `presentacion` de un medicamento~~ | HU-04.4 | — |

**Cómo quedó cambiar el precio (HU-04.4)** *(v2.20, sprint 2)*. `/panel/productos` (lista, la ve quien tiene `productos.ver`) y `/panel/productos/{id}` (ficha: el producto, su precio y el histórico). `CambiarPrecio`:

- **Solo el administrador** (`precios.editar`), exigido a quien firma; el vendedor ve la ficha y el precio, sin el formulario.
- **R05 lo decide el motor** (`precioPermitido`), con la fila del maestro bloqueada, como al activar.
- **El precio anterior** (el tachado de una promoción) se le pregunta al motor como `Vitrina::Promociones`: la regla que niega promociones de medicamentos (R03, y del lado seguro para los de venta libre) sigue en un solo lugar. Tiene que ser mayor que el precio de venta. En la ficha de un medicamento ni aparece el campo.
- **Bloqueo optimista** con `productos.version` (regla 9); guardar el mismo precio no hace nada.
- **El histórico de precios (RF04-12) ES la bitácora** (`producto.precio_cambiado`, con antes y después), leída por `Support\Auditoria\HistorialDeAuditoria`: solo lectura, con el nombre de quien lo hizo por el proveedor de autenticación. Escribir sigue siendo solo por `Bitacora`.
- El menú del panel muestra «Productos»; activar un medicamento y crear un producto se abren desde la lista.

**Pendientes de HU-04.4:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Si el regente baja el precio máximo de un medicamento por debajo del precio de venta, el producto queda por encima: el motor lo frena al publicar, al agregar al carrito y al confirmar, pero el panel no avisa. Un listado de «precios por encima del máximo». Lo mismo cuando un medicamento no tenía máximo (o estaba por clasificar) y se lo registran después: hoy la ficha solo avisa que no lo tiene | HU-04.5 | — |
| 3 | La revisión encontró y se corrigió: el histórico no usaba el índice de `auditoria` (comparaba `modelo_id`, que es texto, con un entero); reactivar no subía `version`; un precio anterior heredado en un medicamento impedía guardar; «Precio guardado» salía sin cambios; un id enorme en la dirección daba 500 | — | — |
| 2 | El histórico muestra los últimos 50 cambios | Si hace falta más | — |

**Cómo quedó publicar un producto (HU-04.5)** *(v2.21, sprint 2)*. Sección «En la tienda» de la ficha del producto. `PublicarProducto`:

- **Lo decide el motor**, no la pantalla: publicar con `puedePublicarse` (R01 control especial, sin clasificar, R05 precio sobre el máximo); destacar con `puedeExhibirseEn(Destacados)`, que niega todo medicamento (R03). La traducción del producto para el motor es una sola, `Consultas\DatosParaElMotor`, compartida con `CambiarPrecio`.
- **Un intento negado queda en la bitácora** (`producto.publicacion_negada`, con el campo y la regla; criterio 1), escrito después de la transacción de la acción, que se deshace. No se registra un conflicto de versión ni la falta de permisos. Si un día se llama dentro de otra transacción (una publicación masiva), esa tendrá que escribir la constancia aparte. El mensaje para quien administra dice qué hacer («está por clasificar: el regente tiene que clasificarlo antes»); los del motor están escritos para el cliente.
- **Un medicamento publicado solo aparecerá al buscarlo** (R03): lo aplicará la tienda (M06) preguntando al motor en cada vitrina.
- **Lo que deja de poder publicarse sale solo de la tienda** (decisión del propietario, 18 de noviembre de 2026: el lado seguro). Lo encontró la revisión: si el regente reclasificaba un medicamento publicado como control especial, le bajaba el máximo por debajo del precio, o el INVIMA lo devolvía a «por clasificar», el producto seguía marcado como publicado. Ahora `RetirarPublicacionesInvalidas` le vuelve a preguntar al motor por los productos publicados de ese maestro, en todas las droguerías (el maestro es de todas), dentro de la transacción de quien lo cambió; los que no pasan quedan sin publicar y sin destacar, con `producto.retirado_de_la_tienda` en la bitácora de cada droguería (`Bitacora::registrar` acepta la droguería cuando el hecho no es de la actual). Lo llaman `ClasificarMedicamento` e `ImportarMaestroInvima`. Retirar de la tienda siempre se puede, aunque el motor ya no deje publicarlo; y la ficha avisa, por defensa, si algo quedara marcado sin poder estarlo.
- **La casilla de destacar la decide el motor** (`puedeExhibirseEn(Destacados)`), no el ser medicamento. `DatosParaElMotor` falla cerrado si el maestro que recibe no es el del producto.
- **Retirarlo de la tienda le quita el destacado.** Solo `productos.editar` (el administrador), con bloqueo optimista.
- **Pendiente 1 de HU-04.4, en parte:** la lista de productos filtra los medicamentos con el precio por encima del máximo regulado.

**Pendientes de HU-04.5:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | La tienda (M06) tiene que preguntar al motor en cada vitrina, no confiar en `publicado` ni `destacable`: un contrato que ya traiga el veredicto del motor, para que ningún consumidor lea el `publicado` crudo de `ProductoCatalogo` | M06 | — |
| 3 | «Supera el precio máximo» está escrito en el motor (`precioPermitido`) y como SQL en dos consultas del panel (`ProductosSobrePrecioMaximo`, el filtro de la lista): si R05 cambia, hay que cambiarlo en los tres | Si R05 cambia | — |
| 2 | Un producto publicado sin foto (la foto llega antes de M06) | M06 | — |

**Cómo quedaron los códigos de barras (HU-03.4)** *(v2.19, sprint 2)*. El maestro del INVIMA no trae el EAN (riesgo S2-2): la primera vez que llega una caja, quien recibe elige el producto y el código queda asociado; la segunda, se reconoce solo.

- **Por droguería**, no global en el maestro como decía la versión anterior de este documento: lo que aprende una droguería, y sus errores, no cambian lo que ve otra. Si un día conviene compartir lo aprendido entre droguerías, será una decisión aparte.
- **Apunta al maestro o al producto, nunca a los dos** (CHECK): un medicamento por su maestro (el código sirve aunque el producto se borre y se reactive, y servirá para activar escaneando); lo demás, por su producto.
- **Se valida el dígito de control** (GS1, módulo 10; EAN-8, UPC-A, EAN-13 o GTIN-14): un código mal leído no se asocia a nada. Se guarda en su forma canónica de 14 cifras (`Catalogo\Data\Gtin`): el mismo artículo leído como UPC-A o como EAN-13 con cero, según cómo esté configurado cada lector, es un solo código. En pantalla se muestra como viene en la caja.
- **Quién:** asocia quien recibe (`inventario.registrar_entrada`); un código mal asociado lo quitan el regente o el administrador en `/panel/productos/codigos` (decisión del propietario, 16 de noviembre de 2026). Asociar y quitar quedan en la bitácora; la fila guarda quién lo asoció. Un código que ya es de otro producto se rechaza y dice de cuál.
- **El lector** escribe el código y un Enter. En la recepción, Enter nunca envía el formulario, desde ningún campo: en el buscador lee el código, y la recepción se registra solo con el botón. Un código conocido elige el producto.
- **Un código nuevo se asocia al registrar la recepción, no al tocar el producto** (lo encontró la revisión: asociar al elegir dejaba el código en el producto equivocado si se elegía mal y se corregía, o si se pasaba otra caja). El código queda a la vista en el renglón, con el producto al que se va a asociar y un botón para no asociarlo; viaja en `LineaRecibida::codigoDeBarras` y `RegistrarRecepcion` lo asocia dentro de su transacción. Si ya es de otro producto, no se registra nada y lo dice en ese lote. Escanear nunca asocia.
- **Un código de un producto retirado** (un pañal borrado) lo dice con su nombre y sigue ocupado hasta que el regente o el administrador lo quiten: es el lado seguro.
- **Dos personas asociando el mismo código a la vez** terminan bien las dos (`tests/Concurrencia/AsociacionConcurrenteTest.php`, procesos reales): al mismo producto, una sola fila; a productos distintos, una gana y la otra sabe de cuál es.
- **Contrato** `Catalogo\Contracts\CodigosDeBarras` (buscar y asociar): Inventario lo usa sin importar modelos; el mostrador (M13) lo usará igual.
- `Firmante::exigirAlguno()` para «el regente o el administrador».

**Pendientes de HU-03.4:**

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | Activar un medicamento escaneando la caja (HU-04.1): el código asociado al maestro ya lo permite; falta la pantalla | Con M05 | — |
| 2 | Una caja con un código interno de la droguería (no GTIN) no se puede asociar | Si aparece | Propietario |
| 3 | La cámara del celular como lector (RF05-06): con la página instalable (ADR-14) | M05 | — |
| 4 | El código de la caja de embalaje (GTIN-14 de varias unidades) se asocia igual que el de la unidad: al vender por caja habrá que distinguirlos | M13 | — |
| 5 | Catalogo exige `inventario.registrar_entrada` para asociar: conoce por nombre un permiso de Inventario. Cuando el mostrador (M13) también asocie, darle su propio permiso | M13 | — |
| 6 | La búsqueda en vivo del buscador no busca por código: un lector configurado sin Enter no reconoce la caja. Los lectores se configuran con Enter (lo usual) | Si aparece | — |

**Cómo quedó la creación de productos no farmacéuticos (HU-04.2)** *(v2.15, sprint 2)*. `/panel/productos/nuevo`: el administrador crea pañales, aseo, cosméticos, bebidas o dispositivos con nombre, marca, presentación, categoría, precio y si sale a domicilio. `CrearProductoNoFarmaceutico`:

- **Solo el administrador** (`productos.crear` y `precios.editar`), exigido por la ruta, el componente y la acción a quien firma, como en HU-04.1.
- **Nunca enlaza el maestro.** Ni el formulario ni el DTO (`Data\NuevoProductoNoFarmaceutico`) tienen campo para eso; `catalogo_maestro_id` sigue fuera de `$fillable`.
- **Un medicamento disfrazado se detiene** (decisión del propietario: avisar, no bloquear, por los falsos parecidos). `Consultas\MedicamentosParecidos` es una alarma, no el buscador del personal: basta con que **una** palabra distintiva del nombre, la marca o la presentación sea una palabra del nombre comercial o del principio activo de un medicamento. Distintiva: de 4 letras o más, no un número, fuera de una lista de genéricas (formas, sabores, empaques, «agua», «leche», «crema»…). Esa lista se calibró con el CSV real del INVIMA (39 163 presentaciones) y un surtido típico: «Pañales etapa 3 Winny», «Agua sin gas Cristal» o «Crema dental Colgate» no avisan; «Dolex», «Advil», «Electrolit», «Pedialyte», «Leche de magnesia» o «Talco Mexsana» sí. El laboratorio no cuenta. La primera versión usaba el buscador del personal, que exige todas las palabras: «Acetaminofén 500 caja» pasaba sin aviso (lo encontró la revisión).
- **La confirmación es de esos medicamentos.** La acción recibe los CUM confirmados, recalcula los parecidos y exige que todos estén entre ellos; si no, vuelve a avisar. En la pantalla, `parecidos` es `#[Locked]` y solo se confirman los que se mostraron: marcar la casilla y cambiar el nombre en el mismo envío (así lo manda `wire:model` sin `.live`), o marcarla desde la consola del navegador, no crea nada. La bitácora guarda los CUM confirmados, la marca, la presentación y el slug.
- **Categoría:** activa, de la droguería y nunca «Medicamentos». Una sola definición (`Consultas\CategoriasParaProductos`) para la lista del formulario y para la validación.
- **Categorías iniciales** (decisión del propietario): `CategoriasInicialesSeeder` siembra Pañales, Cuidado del bebé, Aseo personal, Cosméticos, Bebidas y Dispositivos médicos, navegables, en cada droguería activa que todavía no tenga categorías propias. Corre en cada despliegue y no devuelve las que el propietario quite. Editarlas es de M06.
- **Slug:** sale del nombre y la marca (`panales-etapa-3-winny`). Si otro vigente lo usa, se numera (`-2`, `-3`…). Es único solo entre los vigentes: columna generada `slug_vigente` = `if(deleted_at is null, slug, null)` con `UNIQUE(drogueria_id, slug_vigente)`; MySQL admite varios nulos. Si dos crean el mismo nombre en el mismo instante, el segundo choca con el índice y vuelve a intentar en una transacción nueva, que ya ve el slug del otro, hasta 5 veces: con N a la vez el último pierde N − 1 (`tests/Concurrencia/CreacionConcurrenteTest.php`, 4 procesos, sin deadlocks). El slug libre se busca sobre `slug_vigente`, que tiene índice; la ficha pública por slug (M06) tendrá que buscar por esa columna. Llamada dentro de otra transacción (una carga masiva, M05), el reintento leería la foto de la de afuera: esa carga tendrá que tenerlo en cuenta (doc 07 #14).
- **El precio se muestra como se lee en Colombia**: `Pesos::paraLeer()` («$ 45.900», «$ 45.900,50»). «45900.00» lo puede leer un adulto mayor como cuarenta y cinco pesos. Lo usan también los mensajes de HU-04.1.
- **`created_by` es `NOT NULL`** en la base. La migración se detiene si encuentra productos sin autor, en vez de inventarlo; su `down()` se detiene si un borrado y un vigente ya comparten slug. La factory crea el usuario con el modelo que da el proveedor de autenticación, sin importar el de Identidad.
- Nace sin publicar, sin destacar y sin foto. Publicar es HU-04.5; la foto va en su propio paso, con su revisión de seguridad (decisión del propietario).

**Pendientes de HU-04.2** *(v2.15)*:

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | La foto del producto: subida, tipo real, tamaño, nombre aleatorio, miniatura. La tienda (M06) la necesita | Antes de M06 | — |
| 2 | Restaurar un producto no farmacéutico borrado (HU-04.9) puede chocar con un vigente que tomó su slug: tendrá que renumerarlo | HU-04.9 | — |
| 3 | Un producto sin maestro nunca requiere cadena de frío para el motor; quitar «se puede enviar a domicilio» lo deja solo para retiro, pero no hay alerta de nevera para el mostrador (pendiente 9 del compliance) | M11 · M13 | Propietario |
| 4 | Dispositivos médicos, suplementos y cosméticos tienen su propio registro INVIMA y su propio régimen de publicidad: el formulario no lo pide ni lo controla | Antes de M06 | Asesoría legal |
| 5 | La lista de palabras genéricas de `MedicamentosParecidos` se calibró con un surtido supuesto. Con el surtido real, revisar en la bitácora (`confirmo_que_no_es_medicamento`) qué avisos se confirman siempre y ajustarla; un aviso que se confirma por reflejo deja de proteger | Tras la carga del surtido (M05) | — |
| 6 | Las vitaminas, el alcohol antiséptico, los sueros orales y el talco avisan a propósito: hay presentaciones que son medicamento y otras que no. Es la zona gris que la confirmación deja en la bitácora | — | Propietario, si quiere otra cosa |

**Pendientes del compliance del paso 4** *(v2.3)*. Ninguno bloquea este paso; cada uno tiene dueño y momento:

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | ✅ *Resuelto (v2.14, HU-04.1):* para un medicamento, el texto público sale del maestro INVIMA, no de `productos.nombre`/`presentacion`, que son texto libre y podrían decir para qué sirve (R04) | `ActivarProductoDesdeMaestro`, sprint 2 | — |
| 2 | ✅ *Hecho (v2.28, HU-03.6). Decidido (v2.4):* todo medicamento entra solo por el maestro, también los locales de RF03-07 (necesitan la columna `origen`); nunca por el formulario de no farmacéuticos (RF04-02) | Sprint 2 | Propietario |
| 3 | ✅ *Resuelto (v2.19, HU-03.4):* un código apunta al maestro (medicamento) o al producto (pañales, aseo), por droguería. ~~`codigos_barras` solo apunta al maestro, y los pañales tienen EAN y no tienen maestro: el mostrador no podría escanearlos~~ | M05 / M13 | — |
| 4 | ✅ *Decidido (v2.4):* ningún medicamento, ni de venta libre, está en una categoría navegable: todos viven en el buscador. Así ninguna categoría puede nombrarlos por uso | M06 | Propietario |
| 5 | Vender con registro sanitario vencido o cancelado: R01–R12 no lo impiden; falta decidir qué estados de `estado_registro` permiten vender | Paso 6 (motor) | Asesoría legal |
| 6 | Unidad y canal de `precio_maximo_regulado`: si es por unidad mínima o precio mayorista, R05 no puede compararlo directo con el precio por caja | Paso 6 (motor) | Asesoría legal |
| 7 | ✅ *Decidido (v2.4):* `busquedas` sin `user_id` (ya quitado del esquema de arriba): quién buscó un medicamento es dato de salud, y el panel de faltantes no lo necesita | M06 | Propietario |
| 8 | `precio_anterior` es promoción: en un medicamento bajo fórmula R03 la prohíbe (el motor debe rechazarlo), y en uno de venta libre la publicidad tiene régimen propio | Paso 6 · M06 | Asesoría legal (venta libre) |
| 9 | `permite_domicilio` es una segunda entrada a R10: el motor decide con las dos (sale a domicilio solo si lo permite y no requiere frío), y el DTO la expondrá cuando Domicilios la necesite. Un producto sin maestro hoy nunca requiere frío (¿probióticos, algún dispositivo?) | Paso 6 · M11 | Propietario |
| 10 | ✅ *Hecho (v2.28, HU-03.6). Decidido (v2.4):* una entrada local del maestro lleva `drogueria_id` y solo la ve quien la creó, hasta confirmarla contra el INVIMA; entonces pasa a compartida | Sprint 2 | Propietario |
| 11 | ✅ *Resuelto (v2.15, HU-04.2):* el slug es único solo entre los productos vigentes, con la columna generada `slug_vigente`. ~~`UNIQUE(drogueria_id, slug)` incluye los borrados: recrear un producto con el slug de uno borrado choca~~ | Sprint 2 | — |
| 12 | ✅ *Resuelto (v2.15, HU-04.2):* `created_by` es `NOT NULL`; la importación masiva (M05) tendrá que llenarlo | Sprint 2 · M05 | — |
| 13 | La falta de valor por defecto en el maestro depende del modo estricto de MySQL: una carga por fuera de la app (`LOAD DATA` del CSV del INVIMA) dejaría `requiere_cadena_frio = 0` en silencio. El maestro se carga siempre por la aplicación | M05 | — |

### 6.5 Módulo Inventario

```sql
proveedores
  id, drogueria_id, nombre, nit(con dígito de verificación), contacto, telefono, email,
  formato_lista(excel|csv|pdf|ninguno), dias_entrega, activo, version(int),
  autorizado_at, autorizado_por, autorizacion_soporte, autorizacion_vence, timestamps
  UNIQUE(drogueria_id, nit)
  CHECK(los tres de la autorización juntos, o ninguno)   -- HU-04.3a
  -- contacto, telefono y email son de una persona (Ley 1581): nunca a la bitácora

lotes                                  -- una fila por entrada (ADR-12)
  id, drogueria_id, producto_id, proveedor_id (nulo en el inventario inicial),
  origen(compra|inventario_inicial), numero_lote, fecha_vencimiento,
  cantidad_inicial, cantidad_actual, costo_unitario (nulo si no se sabía), version(int),
  fecha_ingreso, estado(disponible|agotado|vencido|bloqueado),
  motivo_bloqueo, bloqueado_at, bloqueado_por, timestamps
  INDEX(drogueria_id, producto_id, estado, fecha_vencimiento)    -- FEFO (R12)
  CHECK(cantidad_actual >= 0), CHECK(cantidad_inicial > 0)
  CHECK(compra: con proveedor y costo · inventario inicial: sin proveedor)   -- ADR-16
  -- `version` habilita el bloqueo optimista (§10)

recepciones                            -- INMUTABLE · el acta (HU-04.3, ADR-15)
  id, drogueria_id, proveedor_id, numero_factura, recibido_por, recibida_at,
  observaciones, correlation_id, created_at

recepcion_items                        -- INMUTABLE · un renglón por lote revisado
  id, drogueria_id, recepcion_id, producto_id, numero_lote, fecha_vencimiento,
  vencimiento_solo_mes, cantidad, costo_unitario(decimal 12,2), empaque_bueno,
  temperatura_llegada(decimal 4,1), registro_vigente,
  resultado(aceptado|rechazado), motivo_rechazo, lote_id, created_at
  CHECK(aceptado: con lote y sin motivo · rechazado: sin lote y con motivo)

movimientos_inventario                 -- INMUTABLE
  id, drogueria_id, producto_id, lote_id,
  tipo(entrada_compra|salida_venta|ajuste_positivo|ajuste_negativo|
       baja_vencimiento|devolucion_proveedor|devolucion_cliente|
       baja_devolucion|inventario_inicial),
  -- devolucion_cliente (+) entra a un lote bloqueado y baja_devolucion (−)
  -- la retira: una unidad devuelta nunca vuelve a la venta (§7)
  cantidad, saldo_anterior, saldo_nuevo, motivo,
  documento_tipo, documento_id, user_id, correlation_id, created_at
  INDEX(producto_id, created_at), INDEX(drogueria_id, created_at)
  -- triggers BEFORE UPDATE y BEFORE DELETE que fallan: inmutable en la base

-- importaciones e importacion_filas: como quedaron en HU-05.1 a HU-05.5 (§6.4).
-- No hay plantillas_importacion: la plantilla de un proveedor es su última
-- lista importada (HU-05.5).
```

**Cómo quedó en el paso 5** *(v2.5)*. Existen `proveedores`, `lotes` y `movimientos_inventario`; las acciones `RegistrarEntrada` (recepción técnica), `DescontarPorFefo` y `BloquearLote` (retiro por alerta sanitaria); y el contrato `ConsultaInventario::disponibles(ids, hoy)`. Decisiones:

- **`drogueria_id` en `lotes`**, que la v2.4 no traía, con claves compuestas hacia `productos` y `proveedores`: un lote solo puede ser de un producto y de un proveedor de su droguería. `productos` gana `UNIQUE(drogueria_id, id)` para eso.
- **Lo vendible se decide por fecha, no por estado:** un lote `disponible` cuya fecha ya pasó no se vende aunque ningún job lo haya marcado `vencido`. *(v2.8)* A un medicamento le deben quedar 30 días; lo demás se vende hasta la víspera. Lo que no se podría vender tampoco se recibe.
- **La base hace cumplir lo crítico:** movimientos inmutables por triggers (no solo por el modelo); `cantidad_actual` con signo y `CHECK >= 0`, porque sin modo estricto una columna sin signo recorta un negativo a 0 en silencio (se demostró); y cada movimiento verifica su propia aritmética al crearse.
- **El número de lote se normaliza** (sin espacios a los lados, en mayúsculas) al recibir y al bloquear.
- **Bloquear no deja movimiento** (no mueve unidades): deja quién, cuándo y por qué en el lote, y conserva el primer motivo.
- **Un documento de venta se descuenta entero o no se descuenta** (`DescontarPorFefo` recibe todas sus líneas), y **una sola vez**: repetirlo devuelve lo que se descontó entonces, y la base lo respalda con `UNIQUE(drogueria_id, documento_tipo, documento_id, tipo, lote_id)` (regla 10).
- **Un movimiento no puede decir otro producto que su lote**: la clave hacia el lote es compuesta `(drogueria_id, producto_id, lote_id)`. Y `CHECK (estado <> 'agotado' OR cantidad_actual = 0)` impide que "agotado" y la cantidad se contradigan.
- **El "hoy" se lee en hora de Colombia** venga en la zona que venga (`Lote::dia`), y la sesión de MySQL corre en `-05:00` (`DB_TIMEZONE`), para que lo que la base escriba por su cuenta coincida con Laravel aunque el servidor esté en UTC.

**Pendientes del compliance del paso 5** *(v2.5)*:

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | ✅ *Hecho (v2.8):* 30 días de vida útil mínima para vender o recibir un medicamento | — | Regente |
| 2 | Registro diario de temperatura y humedad del área y de la nevera (Res. 1403 de 2007) | Sprint 2 | Regente |
| 3 | ✅ *Hecho (v2.22, HU-04.6):* ajustes con motivo y responsable; sobre control especial, solo el regente. ~~Ajustes de inventario (RF04-06) con motivo y responsable~~ | Sprint 2 · M16 | Regente |
| 4 | Retiro por alerta sanitaria: además de bloquear, saber a quién se vendió el lote. Se deriva de los movimientos (lote → documento de venta); un `pedido_items.lote_id` sería una segunda fuente | Sprint 5 | — |
| 5 | ✅ *Hecho (v2.23, HU-04.7):* baja por vencimiento con acta inmutable, gestor y certificado; el movimiento lleva el acta como documento. ~~Baja por vencimiento y disposición final con gestor autorizado~~ | Sprint 2 | Regente |
| 6 | ✅ *Decidido:* la primera carga entra con un tipo de movimiento propio, `inventario_inicial`, con el acta de conteo como documento y su responsable; no como ajuste positivo | M05 | Propietario |
| 7 | ✅ *Hecho (v2.27, doc 11 §2.2):* `centrodrogas_migrador` (estructura y triggers, con `log_bin_trust_function_creators`) solo en el servicio `migrar`, y `centrodrogas_app` solo con datos. **Dos usuarios de MySQL en producción.** Con `log_bin` activo (por defecto en 8.4), crear un trigger sin el privilegio SUPER falla (error 1419): lo comprobó la revisión. Uno de migración (DDL, con `log_bin_trust_function_creators=1` o el privilegio que corresponda), que solo usa el despliegue; otro de ejecución, solo DML y sin `TRUNCATE`/`DROP` sobre `movimientos_inventario`. Sin esto, `migrate --force` falla o alguien termina usando `root` | Runbook · antes del primer despliegue | — |
| 8 | ✅ *Hecho (v2.9, HU-00):* el modelo llena `correlation_id` al crear cada movimiento, y la columna es obligatoria | — | — |
| 9 | ✅ *Hecho (v2.18, HU-04.3):* acta de recepción con empaque, temperatura de llegada, registro INVIMA vigente, proveedor autorizado, rechazo documentado y vencimiento de solo mes y año (último día del mes). ~~La "recepción técnica" de hoy registra producto, lote, vencimiento, cantidad, costo, proveedor, factura y quién recibe.~~ Le falta lo que la norma también pide verificar: temperatura de llegada (cadena de frío), estado del empaque, registro INVIMA vigente al recibir, proveedor autorizado y el rechazo documentado. Tampoco hay convención para vencimientos impresos solo con mes y año (se tomaría el último día del mes) | Sprint 2 | Regente |
| 10 | ✅ *Hecho (v2.9, HU-00):* cada alerta sanitaria, también la segunda sobre un lote ya bloqueado, queda en `auditoria` (`lote.bloqueado`, `lote.alerta_adicional`); el lote conserva el primer motivo | — | — |
| 11 | La aritmética del movimiento (saldo nuevo = anterior ± cantidad) la verifica el modelo, no la base: un INSERT escrito a mano la salta. Un CHECK por tipo duplicaría `TipoMovimiento::signo()` en SQL | Si aparece un camino que escriba sin el modelo | — |
| 12 | Cuando existan las reservas (ADR-12), se descuentan en dos lugares: en `ConsultaInventario` y en `DescontarPorFefo`. Que salgan de un solo scope | Sprint 5 | — |
| 13 | ✅ *Hecho (v2.8):* "vendible" vive en un solo predicado, `Consultas\LotesVendibles`: `de()` para la venta y la disponibilidad, `alcanza()` para la recepción. "Qué es medicamento" vive en el modelo `Producto`, en sus formas PHP y SQL juntas | — | — |
| 15 | ✅ *Hecho (v2.23, HU-04.7):* alertas desde el corte, listado de fuera de la venta con baja, y el mensaje del mostrador (`StockInsuficiente::fueraDeVenta`; la pantalla del mostrador es M13). **El corte de 30 días y las alertas de vencimiento (RF04-08).** Con el corte en 30 días, la alerta "vence en 30 días" llega el último día en que el medicamento se puede vender. Después el lote sigue `disponible` pero sale de la venta sin movimiento ni cambio de estado. Hace falta: contar las alertas desde el corte (vencimiento mínimo + 90/60/30), un listado de "no vendibles por vida útil" que lleve a devolución o baja, y un mensaje claro en el mostrador en vez de "no hay unidades" | Sprint 2 (alertas) · M13 | Regente |
| 16 | ✅ *Decidido por el regente:* lo que no está en el maestro INVIMA (dispositivos médicos, suplementos, fitoterapéuticos) se vende hasta la víspera, como un no farmacéutico; se revisa si aparece un caso concreto. Un medicamento recibido con 30 días justos solo se vende ese día: la regla es literal | — | Regente |
| 17 | ✅ *Hecho (v2.25, HU-04.9):* `ConsultaCatalogo::vigentes()` y `LotesVendibles` solo cuenta productos vigentes. *Decidido por el propietario:* **un producto borrado no se vende**; sus lotes salen de la venta y lo que quede va a devolución o baja. Hoy no hay ningún camino que borre productos; se implementa con el borrado de productos (M04): `ConsultaCatalogo` debe decir qué productos existen, y `LotesVendibles` excluir los demás | Sprint 2 (M04) | Propietario |
| 14 | ✅ *Hecho (v2.18, HU-04.3):* `RegistrarRecepcion` exige `inventario.registrar_entrada` a quien recibe con `Support\Autorizacion\Firmante`: busca al usuario por el proveedor de autenticación (con el ámbito de la droguería), exige que esté activo y pregunta a la Gate. No hizo falta un contrato nuevo de Identidad. `RegistrarEntrada` sola todavía no lo exige: hoy solo la llama la recepción | Sprint 2 | — |


**Cómo quedaron los proveedores (HU-04.3a)** *(v2.16, sprint 2)*. Historia nueva: la recepción necesita elegir un proveedor y no había dónde crearlo, y la Res. 1403 de 2007 pide recibir solo de proveedores autorizados (decisión del propietario, 16 de noviembre de 2026). `/panel/proveedores`:

- **El administrador crea y edita** (`proveedores.gestionar`); **el regente autoriza y revoca** (`proveedores.autorizar`, permiso exclusivo: exige registro sanitario vigente en cada uso y dos pasos, como `maestro.clasificar`). Cada uno ve la ficha del otro sin poder cambiarla; las acciones lo exigen a quien firma con `Support\Autorizacion\Firmante`, que se movió de Catalogo al aparecer su segundo usuario.
- **El NIT se valida con su dígito de verificación** (algoritmo de la DIAN, `Inventario\Data\Nit`) y se guarda limpio (`890903938-8`); `UNIQUE(drogueria_id, nit)` lo hace único por droguería.
- **La autorización** guarda quién, cuándo, qué soporte vio y, si el documento lo dice, hasta cuándo vale. La base exige que vaya completa o no esté (`proveedores_autorizacion_completa`). Un soporte que ya venció no autoriza; el último día de vigencia todavía cuenta. «Autorizado en un día» vive en el modelo, en sus dos formas juntas: `autorizadoEn()` y `scopeAutorizadosEn()` (activo, autorizado y vigente ese día). La usará la recepción.
- **Cambiar el nombre o el NIT de un proveedor autorizado, o reactivarlo después de desactivarlo, le quita la autorización**: lo que el regente verificó era otro proveedor u otro momento (lo de reactivar, decisión del propietario tras la revisión). Cambiar el teléfono o los días de entrega, no. Guardar sin cambios no hace nada: ni versión nueva (daría un conflicto falso al regente con la ficha abierta) ni bitácora.
- **La recepción ya exige un proveedor autorizado ese día** (`RegistrarEntrada`, con `scopeAutorizadosEn`): la revisión encontró que solo pedía que estuviera activo, y es el único camino que crea lotes. El estado (vigente, vencida, inactivo, sin autorizar) lo da `estadoAutorizacionEn()`, y la pantalla solo lo traduce a palabras.
- **Detalles que encontró la revisión:** un NIT con ceros a la izquierda (`0890903938-8`) es el mismo NIT; una fecha que no existe (`2027-02-31`) se rechaza en la acción, no se corre en silencio al 3 de marzo; buscar el NIT copiado de la factura, con el dígito, lo encuentra; si la base falla al guardar, el error no lleva el SQL con el teléfono y el correo al log.
- **Datos de la persona de contacto** (nombre, teléfono, correo; Ley 1581): opcionales, se pueden borrar, y la bitácora solo registra `contacto_cambio: true`, nunca el valor, porque es inmutable y no se podría suprimir después.
- **Bloqueo optimista** con `version` (regla 9): si otro guardó antes, la segunda edición no pisa; la pantalla muestra el aviso con los datos actuales.
- `permiso:a,b` en una ruta deja pasar con **cualquiera** de los dos (la lista la ven el administrador y el regente); para exigir los dos, dos middlewares.
- El regente recibe además `inventario.registrar_entrada` (decisión del propietario para HU-04.3).

**Pendientes de HU-04.3a** *(v2.16)*:

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | ✅ *Hecho en la revisión de HU-04.3a:* `RegistrarEntrada` solo recibe de un proveedor `autorizadosEn(hoy)`. Falta que la pantalla de recepción (HU-04.3) solo ofrezca esos | HU-04.3 | — |
| 2 | Qué documentos exactos verifica el regente (concepto sanitario, certificado de BPA o de capacidad de almacenamiento) y cada cuánto: hoy es texto libre | — | Regente |
| 3 | Un proveedor persona natural tendría como NIT su cédula: sería dato personal. Los de medicamentos son personas jurídicas; si aparece uno, revisarlo | Si aparece | — |
| 4 | Aviso antes de que venza la autorización de un proveedor (como las alertas de vencimiento de lotes) | HU-04.7 | — |
| 5 | La cuenta del propietario tiene los roles de administrador y de regente: puede renombrar un proveedor y volver a autorizarlo enseguida. La separación es de firma (queda con su registro sanitario en la bitácora), no de personas; es lo que permite que sean la misma persona | — | Propietario, si quiere otra cosa |

### 6.6 Módulo Formulas

```sql
formulas
  id, drogueria_id, user_id, consentimiento_id, codigo(unique),
  estado(cargada|procesando|extraida|en_validacion|validada|
         rechazada|vencida|purgada),
  medico_nombre, medico_registro, entidad, fecha_expedicion,
  dias_vigencia, vence_at,
  extraccion_json, confianza_global, motor_version, version_reglas,
  costo_procesamiento, validada_por, validada_at, motivo_rechazo,
  purgar_at, timestamps
  INDEX(drogueria_id, estado), INDEX(purgar_at)

formula_imagenes
  id, formula_id, ruta, hash_sha256, orden, mime, bytes, timestamps

formula_items
  id, formula_id, orden, texto_original,
  medicamento_detectado, concentracion, forma_farmaceutica,
  cantidad, posologia, duracion_dias,
  producto_id(null), estado_match(exacto|probable|sin_match|manual),
  confianza, aprobado, cantidad_aprobada, observacion_validador, timestamps

formula_auditoria                      -- INMUTABLE
  id, formula_id, user_id, accion, antes_json, despues_json,
  ip, user_agent, created_at
```

### 6.7 Módulos Pedidos, Pagos, Domicilios, Facturacion

```sql
carritos
  id, drogueria_id, user_id(null), session_id, expira_at, timestamps
carrito_items
  id, carrito_id, producto_id, cantidad, precio_unitario, timestamps

pedidos
  id, drogueria_id, user_id, codigo(unique),
  estado(borrador|pendiente_pago|pendiente_validacion|confirmado|
         en_alistamiento|listo|en_camino|entregado|cancelado|rechazado),
  canal(web|mostrador|whatsapp),
  formula_id(null), direccion_snapshot_json, zona_domicilio_id,
  subtotal, descuento, valor_domicilio, total,
  metodo_pago, estado_pago, requiere_validacion, version_reglas,
  observaciones, created_by, confirmado_at, entregado_at,
  timestamps, deleted_at
  INDEX(drogueria_id, estado, created_at), INDEX(user_id, created_at)

pedido_items
  id, pedido_id, producto_id, lote_id(null), nombre_snapshot,
  precio_unitario, cantidad, subtotal,
  requiere_formula, formula_item_id(null), timestamps

pedido_estados                         -- INMUTABLE
  id, pedido_id, estado_anterior, estado_nuevo, user_id, nota, created_at

pagos
  id, pedido_id, pasarela, referencia_externa(unique), metodo,
  monto, moneda, estado, respuesta_json, conciliado_at, timestamps

eventos_pasarela                       -- idempotencia de webhooks
  id, pasarela, evento_id(unique), payload_json, procesado_at, created_at

cierres_caja
  id, drogueria_id, user_id, tipo(mostrador|domiciliario), fecha,
  total_esperado, total_contado, diferencia, observaciones,
  cerrado_at, timestamps

zonas_domicilio
  id, drogueria_id, nombre, poligono_json, barrios_json,
  tarifa, tiempo_estimado_min, pedido_minimo, horario_json, activa, timestamps

entregas
  id, pedido_id, domiciliario_id, zona_domicilio_id,
  estado(asignada|recogida|en_ruta|entregada|fallida|devuelta),
  asignada_at, recogida_at, entregada_at, intentos,
  nombre_receptor, documento_receptor, evidencia_ruta,
  monto_recibido, cambio_entregado, observacion, timestamps

facturas
  id, pedido_id, tipo(factura_electronica|documento_pos),
  prefijo, numero, cufe, fecha_emision, proveedor,
  respuesta_json, pdf_ruta, xml_ruta,
  estado(pendiente|emitida|rechazada|anulada), timestamps
```

### 6.8 Módulos Notificaciones y Analitica

```sql
notificaciones
  id, user_id, canal(whatsapp|correo|push), plantilla,
  payload_json, estado(pendiente|enviada|fallida),
  clave_idempotencia(unique), enviada_at, error, timestamps

tratamientos
  id, user_id, producto_id, formula_item_id(null),
  dosis_dia, cantidad_entregada, fecha_inicio, fecha_fin_estimada,
  recordatorio_enviado_at, activo, timestamps
```

---

## 7. Máquina de estados del pedido

```
                         ┌──────────┐
                         │ borrador │
                         └────┬─────┘
                              │ ¿contiene ítems bajo fórmula?
                  ┌───────────┴────────────┐
                 sí                        no
        ┌─────────▼────────────┐   ┌────────▼────────┐
        │ pendiente_validacion │   │ pendiente_pago  │
        └───┬──────────────┬───┘   └───┬─────────┬───┘
      aprueba DT       rechaza DT    pagado   expira
            │              │            │         │
            │         ┌────▼─────┐      │    ┌────▼─────┐
            │         │ rechazado│      │    │ cancelado│
            │         └──────────┘      │    └──────────┘
            └──────────┬────────────────┘
                 ┌─────▼─────┐
                 │ confirmado│  ← RESERVA stock
                 └─────┬─────┘
              ┌────────▼────────┐
              │ en_alistamiento │  ← DESCUENTA por FEFO
              └────────┬────────┘
                  ┌────▼───┐
                  │ listo  │──► retiro en tienda ─┐
                  └────┬───┘                      │
                 ┌─────▼─────┐                    │
                 │ en_camino │                    │
                 └─────┬─────┘                    │
                  ┌────▼────┐                     │
                  │entregado│◄────────────────────┘
                  └─────────┘
```

**Invariantes:**

- La transición la ejecuta `MaquinaEstadosPedido`, que conoce el grafo. **Ningún código asigna `$pedido->estado` directamente** — hay una prueba de arquitectura que lo impide.
- `confirmado` **reserva**; `en_alistamiento` **descuenta** con movimiento por lote (FEFO, R12).
- Toda transición escribe en `pedido_estados`, tabla inmutable.
- `cancelado` libera la reserva y, si hubo descuento, genera un ajuste — **nunca** un borrado.
- Un medicamento entregado y devuelto **no reingresa a la venta**. La devolución son dos movimientos: `devolucion_cliente` (+1) sobre un lote en estado `bloqueado`, que registra que la unidad volvió físicamente, y `baja_devolucion` (−1), que la retira. El stock disponible nunca aumenta por una devolución. Política sanitaria, no decisión de producto.

---

## 8. Consistencia, idempotencia y concurrencia

Esta sección es la diferencia entre un sistema que aguanta y uno que corrompe datos un viernes a las 6 p.m.

### 8.1 Concurrencia sobre el stock

Hay **3 cajas vendiendo al mismo tiempo** sobre la misma base *[S13]*, más la tienda web. Dos cajas no pueden vender la misma última unidad.

```php
// DescontarPorFefo: un documento de venta entero (ticket o pedido), todo o nada.
DB::transaction(function () use ($lineas, $hoy) {          // [producto_id => unidades]
    // 0) Idempotencia: si este documento ya se descontó, se devuelve lo de entonces.
    // 1) Candidatos de TODOS los productos del documento, sin bloquear.
    $vendibles = $lotesVendibles->de(array_keys($lineas), $hoy);   // v2.8: un solo predicado
    $ids = (clone $vendibles)->pluck('id');

    // 2) Bloqueo forzado por clave primaria: recorrido en orden de id, solo record
    //    locks, y la condición de vendible se reevalúa con la última versión.
    $lotes = (clone $vendibles)->forceIndex('PRIMARY')->whereKey($ids)
        ->enOrdenFefo()->lockForUpdate()->get()->groupBy('producto_id');

    // 3) Si a una sola línea no le alcanza, no se descuenta nada.
    // 4) Por producto, FEFO a través de varios lotes; un movimiento por lote.
}, 3);  // red de seguridad si InnoDB declara un deadlock
```

**Por qué así (v2.5): el patrón de la v2.4 se bloqueaba mutuamente.**

- **El deadlock.** La prueba con 8 procesos reales lo mostró: 5 de 8 cajas murieron. Bloquear directamente con la consulta FEFO recorre el índice `(producto, estado, fecha)` con *gap locks*; al marcar un lote `agotado`, la caja que ganó mueve su entrada en ese índice y choca con los gap locks de las que esperan.
- **Por qué hace falta `FORCE INDEX`.** Separar el paso de candidatos del de bloqueo no basta: el global scope de la droguería agrega `drogueria_id = ?`, y con estadísticas al día MySQL deja de usar PRIMARY y vuelve a recorrer un índice secundario con next-key locks. Lo encontró la revisión con contexto limpio, que midió deadlocks absorbidos en silencio por el reintento y, dentro de una transacción externa (donde Laravel no reintenta), 6 de 8 cajas caídas. Una primera versión de esta sección decía que bastaba bloquear por clave primaria; era falso: se había comprobado con un solo lote, cuyo plan va siempre por PRIMARY.
- **Lo que se comprueba ahora.** `tests/Concurrencia` mide en `performance_schema.data_locks` que una venta solo toma *record locks* sobre los lotes de su producto. Sin `FORCE INDEX`, MySQL bloquea los lotes de toda la droguería: no hay deadlock, pero cada venta haría esperar a las otras cajas aunque vendieran otra cosa.
- **Varias líneas en una transacción.** Un ticket o pedido de varias líneas se bloquea en una sola consulta ordenada por id, así que dos tickets con los mismos productos en orden inverso no se cruzan. El reintento vive en el nivel del documento.
- **Un lote, no varios.** La v2.4 tomaba un solo lote con `cantidad_actual >= cantidad`, y rechazaba la venta aunque entre dos lotes sí alcanzara.

Bloqueo **pesimista** en el descuento (la operación dura milisegundos y la corrección importa más que la espera). Bloqueo **optimista** con la columna `version` en las ediciones de inventario desde el panel, donde un usuario puede tener el formulario abierto minutos.

### 8.2 Idempotencia

Todo lo que puede llegar dos veces tiene defensa:

- **Webhooks de pasarela** → tabla `eventos_pasarela` con `evento_id` único. Si llega repetido, se ignora.
- **Jobs en cola** → los reintentos de Laravel pueden duplicar. Cada job comprueba su efecto antes de aplicarlo (`if ($pedido->estado === Estado::Confirmado) return;`).
- **Notificaciones** → `clave_idempotencia` única por evento y destinatario.
- **Importaciones** → detección de duplicados por EAN/CUM antes de crear.

### 8.3 Transacciones

- Un Action que toca varias tablas se envuelve en una transacción.
- **Los eventos se despachan después del commit** (`DB::afterCommit()`). Nunca notificar de algo que todavía puede revertirse.
- Ninguna llamada HTTP externa dentro de una transacción. Se encola.

### 8.4 Trazabilidad

Cada petición genera un `correlation_id` que viaja por logs, jobs, movimientos de inventario y auditoría. Cuando algo salga mal, una sola búsqueda reconstruye la historia completa.

---

## 9. Requisitos no funcionales

| Atributo | Objetivo | Cómo se verifica |
|---|---|---|
| Rendimiento catálogo | < 1,5 s en 3G | Lighthouse móvil ≥ 85 |
| Búsqueda | < 300 ms con 3.000 productos | Prueba con datos reales |
| Concurrencia | 3 cajas + 50 usuarios web sin degradación | Prueba con k6 |
| Consultas por petición | < 20; cero N+1 | Telescope + prueba automatizada |
| Disponibilidad | 99% mensual | Monitoreo de uptime |
| Móvil | Mobile-first; 80%+ del tráfico será celular | Pruebas en dispositivo real |
| Accesibilidad | Contraste AA, fuente base 16px, botones ≥ 44px | axe + revisión manual |
| Respaldo | Copia diaria, restauración probada | Simulacro mensual |
| Cifrado | Imágenes de fórmulas cifradas en reposo | Revisión de código |
| Auditoría | Toda acción sobre inventario, precios y fórmulas registrada | Prueba de integración |
| Validación de fórmula | < 15 min dentro del horario publicado *[S03]* | Métrica en el panel |

---

## 10. Seguridad y datos sensibles

1. **HTTPS obligatorio**, HSTS, cookies `secure` + `httponly` + `samesite=lax`.
2. Contraseñas con bcrypt (coste 12) o Argon2id.
3. **Rate limiting**: 5 intentos/min en login, 10 cargas de fórmula/hora por usuario, 60 req/min en rutas públicas.
4. **Autorización por política** en cada modelo. Ocultar un botón no es seguridad.
5. **Imágenes de fórmulas**: disco privado, nombre aleatorio, cifradas, URL firmada de 5 minutos con verificación de política.
6. **Mínimo privilegio**: un auxiliar no ve fórmulas ajenas; un domiciliario solo ve sus entregas.
7. **Purga automática** de fórmulas vencidas, conservando la traza sin datos clínicos.
8. **Nunca en logs**: documentos, direcciones completas, contenido de fórmulas.
9. Cabeceras: CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy.
10. Copia de seguridad **cifrada y fuera del VPS**.

---

## 11. Estrategia de pruebas

| Nivel | Qué cubre | Meta |
|---|---|---|
| **Arquitectura** | Fronteras entre módulos, pureza del dominio, forma de las clases | Falla la suite si se rompe una frontera |
| **Unitarias** | Motor de reglas R01–R12, máquina de estados, FEFO, cálculos | 100% de las reglas, caso positivo y negativo |
| **Integración** | Actions completos con base de datos y transacciones | Todos los flujos críticos |
| **Feature (HTTP)** | Rutas y autorización por rol | Toda ruta con permiso asociado |
| **Concurrencia** | Dos procesos comprando la última unidad | Nunca stock negativo |
| **Manual** | Fórmulas reales, mostrador, entrega | Antes de cada release |

**No negociable:** ninguna regla del motor entra a producción sin su prueba. Si una regla no se puede probar, está mal formulada.

**Las pruebas de integración corren en MySQL 8.4** *(v2.3)*, sobre la base `centrodrogas_testing`; host, puerto y credenciales salen del `.env`. SQLite compara fechas como texto y dejó pasar un `>=` cambiado por `>` en una vigencia con 31 pruebas en verde. Tres guardas acompañan el cambio:

- **La suite no arranca contra una base cuyo nombre no termine en `_testing`** (`tests/TestCase.php`). `RefreshDatabase` borra la base entera, y una variable del shell gana sobre `phpunit.xml`: sin la guarda, `DB_DATABASE=centrodrogas php artisan test` o un `DB_URL` que apunte a otra base borran la base de desarrollo. La guarda pregunta a la conexión, no a la configuración, porque Laravel aplica `DB_URL` al conectarse sin reescribir la clave `database`. Los dos caminos se demostraron con una base de sacrificio.
- **La suite corre en MySQL 8.4, no en el MariaDB de XAMPP** (`tests/Feature/Support/MotorDeBaseDeDatosTest.php`).
- **Toda clave foránea dice qué pasa al borrar** (`tests/Feature/Support/ClavesForaneasTest.php`): MySQL reporta `NO ACTION` cuando la migración no lo dijo. Que la decisión sea la correcta lo prueba cada módulo (por ejemplo, que no se borre una categoría con productos).

**Concurrencia con procesos reales** *(v2.5)*, `tests/Concurrencia/`, con procesos PHP que tienen cada uno su conexión:

- **Ocho cajas, dos productos de tres lotes cada uno**, tickets con los dos productos en orden inverso. Exactamente tres tickets completos, cinco "sin stock", ninguno a medias. MySQL reporta **cero deadlocks** y **sí hubo esperas por bloqueo**, porque sin esperas las cajas no compitieron y la prueba no mediría nada.
- **Una venta solo bloquea los lotes de su producto**, medido en `performance_schema.data_locks`.
- **Un lote que se bloquea mientras una caja espera no se vende**: la caja lo vuelve a mirar con el bloqueo puesto.

Corre `ANALYZE TABLE` antes de medir, porque con estadísticas al día MySQL elige el plan que tendrá producción. Como los otros procesos solo ven datos confirmados, la suite usa `DatabaseTruncation` en vez de `RefreshDatabase`, corre al final y limpia al terminar. Mutaciones que detecta: sin `lockForUpdate` (sobreventa), sin `FORCE INDEX` (bloquea de más), el patrón de la v2.4 y sin volver a exigir "vendible" en el paso 2.

En CI, el job de pruebas necesita un servicio `mysql:8.4` con esa base.

---

## 12. Despliegue e integración continua

```
Internet
   ▼ nginx (host, 80/443)
   ▼ Traefik (Dokploy)
   ├── app        · PHP-FPM 8.4 + nginx
   ├── worker     · queue:work --tries=3
   ├── scheduler  · schedule:work
   ├── mysql:8.4  · volumen persistente
   └── redis:7    · cache, sesiones, colas
```

**CI en cada push** (GitHub Actions): `pint --test` → `pest` (incluye pruebas de arquitectura) → build. **Si la suite no pasa, no se despliega.** *(v2.8: `.github/workflows/ci.yml`, con un `mysql:8.4` real y un job aparte de `composer audit`; doc 07, deuda #1.)*

**Despliegue:** merge a `main` → build → `migrate --force` → `optimize` → reinicio del worker. Rollback por etiqueta de imagen.

*(v2.27: cómo quedó, en el doc 11.)* Dokploy con *Compose* desde el repositorio y MySQL como servicio aparte; sin Redis por ahora (cola, caché y sesiones en la base). Cuatro servicios con la misma imagen: `migrar` (una vez por despliegue, el único con el usuario que migra), `app`, `worker` y `scheduler`. El CI prueba, construye la imagen y empuja el commit probado a la rama `produccion`, que es la que Dokploy despliega: nada sin probar llega al servidor. Volver atrás es revertir en `main`; Dokploy no guarda imágenes anteriores de un compose. Las cabeceras de seguridad (`Support\Seguridad\CabecerasDeSeguridad`) y `robots.txt` niegan la indexación hasta que la tienda abra (`SITIO_INDEXABLE`).

**Tareas programadas:** purga de fórmulas (02:00), alertas de vencimiento (06:00), recordatorios de tratamiento (09:00), respaldo (03:00), conciliación de pagos (cada hora).

---

## 13. Qué significa "escalable" aquí — y qué NO vamos a hacer

Vale la pena ser explícito, porque "escalable" es la palabra con la que más proyectos se hunden.

### El techo real

Una droguería en Florencia con 3 cajas y domicilios urbanos. Un escenario de éxito grande sería **10 droguerías y 500 pedidos diarios**. Eso lo mueve un monolito Laravel bien hecho sobre un VPS modesto, sin despeinarse. MySQL con índices correctos aguanta órdenes de magnitud más de lo que este negocio va a generar.

**El primer cuello de botella no va a ser la base de datos: va a ser el procesamiento de fórmulas**, que es lento y cuesta dinero por llamada. Por eso está aislado en su módulo, corre en cola y vive detrás de una interfaz. Cuando haga falta, se extrae a su propio worker o servicio sin tocar nada más. Esa es la escalabilidad que este sistema necesita: **una puerta preparada, no una autopista construida por si acaso.**

### Lo que sí hace este diseño escalable

1. **Fronteras verificadas automáticamente** — el código no se enreda con el tiempo.
2. **Comunicación por eventos** — agregar un módulo no obliga a tocar los existentes.
3. **`drogueria_id` desde el día uno** — pasar de 1 a 10 droguerías es configuración, no migración.
4. **Integraciones detrás de interfaces** — cambiar de pasarela, de OCR o de facturador es cambiar un binding.
5. **Trabajo pesado en colas** — la web nunca se bloquea por el OCR ni por una importación.
6. **Reglas normativas en un solo lugar y versionadas** — cuando cambie una resolución, se toca un archivo.
7. **Tablas inmutables** — el histórico jamás se corrompe, y de ahí sale cualquier reporte futuro.

### Lo que deliberadamente NO haremos

| Tentación | Por qué no |
|---|---|
| Microservicios | Multiplica la complejidad operativa por diez para un problema que no existe. Un desarrollador no opera un sistema distribuido |
| Event sourcing | Las tablas inmutables ya dan la trazabilidad que la norma exige, con una fracción del costo |
| CQRS completo | El volumen de lecturas no lo justifica ni de lejos |
| Repositorios sobre Eloquent | Ceremonia sin beneficio real (ADR-10) |
| SPA con API separada | Duplica el trabajo y mata el SEO local, que es de donde va a venir el tráfico |
| Kubernetes | Dokploy sobre un VPS hace el trabajo. Cambiarlo sería resolver un problema que no se tiene |
| Abstraer "por si acaso" | Cada abstracción sin usuario real es deuda. Se abstrae cuando aparece el segundo caso, no antes |

> **El criterio:** una decisión de arquitectura se justifica por un problema que ya existe o que la norma obliga a prever. Todo lo demás es peso muerto que hay que cargar cada día.

---

## 14. Fuentes normativas

- [Resolución 1896 de 2023 — venta de medicamentos por canales digitales (MinSalud)](https://www.minsalud.gov.co/Normatividad_Nuevo/Resoluci%C3%B3n%20No%201896%20de%202023.pdf)
- [Resolución 1403 de 2007 — Modelo de Gestión del Servicio Farmacéutico](https://www.invima.gov.co/sites/default/files/resolucion_1403_2007.pdf)
- [Resolución 1478 de 2006 — Medicamentos de control especial](https://www.invima.gov.co/invima_website/static/attachments/normatividad_normatividad_interna/resolucion_20001478_20de_202006_1.pdf)
- [Ley 1581 de 2012 — Protección de Datos Personales](https://www.funcionpublica.gov.co/eva/gestornormativo/norma.php?i=49981)
