# Centrodrogas — Documento Maestro del Proyecto

**Versión:** 1.3 · *v1.3 (22 de noviembre de 2026): riesgos del sprint 3 (§13.3)*
**Fecha:** 29 de agosto de 2026 · *v1.1: incorpora la Resolución 1896 de 2023 y acota la cobertura de entrega*
**Autor:** Manuel Andrés Cárdenas Suárez
**Estado:** Pre-validación con el cliente (el propietario de Centrodrogas aún no ha sido entrevistado)
**Documento raíz:** de este documento se derivan la arquitectura, el modelo de datos, los requisitos y las historias de usuario.

> **Advertencia de alcance.** Todo lo que sigue es una propuesta técnica construida sin entrevista previa con el propietario. Los supuestos están marcados como **[SUPUESTO]** y deben confirmarse en la primera reunión (ver §12). Las afirmaciones regulatorias están respaldadas por fuentes públicas (§14) pero **no constituyen asesoría legal**: antes de operar hay que validarlas con el director técnico de la droguería y, si el volumen lo justifica, con un abogado.

---

## 1. Visión

Convertir a Centrodrogas en la primera droguería de Caquetá con venta en línea real —no un catálogo de WhatsApp— construyendo una plataforma que:

1. Le permita al cliente comprar medicamentos de venta libre en minutos, con domicilio en Florencia.
2. Le permita **subir la fórmula médica en foto** y recibir una cotización preparada automáticamente, validada por un humano antes de despachar.
3. Le permita al droguista **cargar y mantener el inventario sin morir en el intento** (el cuello de botella real de cualquier droguería con 3.000+ referencias).
4. Mantenga un solo inventario compartido entre el mostrador físico y la tienda en línea.

**Frase de posicionamiento:** *"Manda la foto de tu fórmula y te la tenemos lista."*

> **Nota de contexto (v1.2).** El propietario y administrador de la droguería es también su regente farmacéutico, lo que resuelve favorablemente el mayor riesgo del proyecto: hay validador sanitario disponible a diario. El perfil operativo real del negocio está en el documento 03 §1.

---

## 2. Problema y oportunidad

### 2.1 Lo que duele hoy [SUPUESTO — confirmar en entrevista]

| Dolor | Consecuencia |
|---|---|
| Las ventas por WhatsApp no dejan registro estructurado | No hay datos de qué se vende, ni facturación automática |
| El inventario vive en un POS aislado (o en la cabeza del droguista) | Se promete lo que no hay; se pierde la venta |
| Cargar productos nuevos toma minutos por referencia | El catálogo en línea nunca está completo ni actualizado |
| Las fórmulas se leen a mano, una por una | Cada cotización toma 5–15 min y depende del vendedor |
| No hay control de lotes ni vencimientos sistemático | Pérdida por vencimiento + riesgo sanitario |
| La competencia grande (cadenas nacionales) no cubre bien Caquetá | Ventana de oportunidad local |

### 2.2 La oportunidad

Florencia y los municipios cercanos tienen baja penetración de las cadenas farmacéuticas nacionales con entrega rápida. Una droguería local con logística propia puede ganar en tiempo de entrega, y una plataforma bien hecha convierte esa ventaja logística en ventaja comercial sostenible.

---

## 3. Restricciones legales (esto define el diseño, no al revés)

Esta es la parte que diferencia un ecommerce de medicamentos de un ecommerce de zapatos. **La normativa no es un anexo: es el motor de reglas del sistema.**

### 3.1 Clasificación obligatoria de productos

Cada producto del catálogo **debe** tener una clasificación que gobierna si puede venderse en línea y bajo qué condiciones:

| Clasificación | Venta en línea | Regla en el sistema |
|---|---|---|
| **Venta libre (OTC)** | Sí, directa | Compra normal, sin fórmula |
| **Venta bajo fórmula médica** | Sí, **condicionada** | Requiere fórmula cargada + validación del director técnico antes de despachar |
| **Control especial (estupefacientes y psicotrópicos)** | **No** | El producto **no se publica** en la tienda. Solo se gestiona en el módulo de mostrador, con los libros y controles del FNE |
| **Dispositivos médicos / cosméticos / aseo** | Sí, directa | Compra normal |

> **Regla dura:** el sistema debe hacer **imposible** que un medicamento de control especial se agregue al carrito público. No basta con ocultarlo en la UI: se bloquea en la capa de dominio.

> **Segunda regla dura (Res. 1896/2023, art. 25):** los medicamentos de venta bajo fórmula **no se exhiben**. No aparecen en la página de inicio, ni en categorías navegables, ni en "los más vendidos", ni en promociones. Solo se muestran cuando el usuario los escribe en el buscador. Esto condiciona toda la arquitectura de navegación del catálogo público y hay que diseñarlo así desde el primer wireframe.

### 3.2 Normas aplicables

- **Resolución 1896 de 2023 (MinSalud)** — **la norma que regula directamente lo que vamos a construir.** Vigente desde el 1 de enero de 2024. Puntos críticos:
  - *Art. 23:* la venta debe ser **directa desde el establecimiento farmacéutico, con intervención del talento humano facultado**. El establecimiento **es responsable del transporte hasta el domicilio del paciente aunque contrate a un tercero**, y debe garantizar que el medicamento llegue en las condiciones de almacenamiento definidas por el fabricante.
  - *Art. 24:* el sitio web debe mostrar los datos de contacto del establecimiento y un **enlace a la Entidad Territorial de Salud** (en este caso la Secretaría de Salud del Caquetá) para que el cliente verifique que está autorizado.
  - *Art. 25:* los **medicamentos bajo fórmula sí pueden venderse en línea**, por droguerías y farmacias que cumplan el modelo de gestión del servicio farmacéutico, pero **solo pueden aparecer como resultado de una búsqueda activa del consumidor** — nunca en pestañas de navegación, carruseles, destacados ni estrategias que sugieran su beneficio.
  - *Arts. 25 y 26:* la ficha de producto solo puede contener **la foto de la cara principal del producto**, principio activo, concentración, forma farmacéutica, marca, presentación aprobada, número de registro sanitario y precio en pesos.
  - *Art. 17:* prohíbe información fuera del registro sanitario, exagerar bondades del producto y comercializar en redes sociales fuera de los canales oficiales del titular.
  → **Impacto en el sistema (grande):** la ficha de producto **no puede describir para qué sirve el medicamento**. Nada de "alivia el dolor de cabeza". El buscador busca productos, no síntomas. Los medicamentos de fórmula no van en la home ni en "más vendidos": solo aparecen si el usuario los busca. Y el módulo de domicilios carga con responsabilidad legal sobre la condición del producto al llegar, incluso si el transporte lo hace un tercero.
- **Resolución 1403 de 2007 (MinProtección Social)** — Modelo de Gestión del Servicio Farmacéutico. Establece que la dispensación solo puede hacerla personal autorizado bajo un **director técnico** (Químico Farmacéutico o Tecnólogo en Regencia de Farmacia), que la fórmula debe verificarse antes de dispensar y que deben mantenerse registros de entradas/salidas, temperaturas, devoluciones y acciones correctivas. Prohíbe explícitamente a las droguerías administrar medicamentos IV o prestar consulta médica.
  → **Impacto en el sistema:** el rol *Director Técnico / Regente* no es decorativo; es quien firma digitalmente la validación de cada fórmula. Se necesita bitácora de auditoría inmutable.
- **Resolución 1478 de 2006** — Control de medicamentos de control especial (FNE). Registros especializados, custodia y libros habilitados.
  → **Impacto:** módulo separado, fuera del ecommerce.
- **Ley 1581 de 2012 y Decreto 1377 de 2013** — Protección de datos personales. Los **datos de salud son datos sensibles**: exigen autorización previa, expresa e informada, finalidad específica, y el titular no está obligado a autorizar su tratamiento. Una fórmula médica es un dato de salud.
  → **Impacto:** consentimiento explícito y registrado antes de subir una fórmula; cifrado en reposo de las imágenes; política de retención y borrado; registro de base de datos ante la SIC si aplica; rol con acceso mínimo necesario.
- **Facturación electrónica DIAN** — obligación general para quien venda bienes o servicios, con documento equivalente POS electrónico. Se implementa con software propio o **proveedor tecnológico**.
  → **Impacto:** el módulo de facturación se integra vía API a un proveedor tecnológico habilitado; no se construye desde cero.
- **Control de publicidad de medicamentos (INVIMA)** — la promoción de medicamentos, sobre todo los de venta bajo fórmula, está regulada.
  → **Impacto:** el catálogo público muestra información técnica, no publicidad; los medicamentos de fórmula no se promocionan con descuentos ni banners.
- **Precios regulados** — algunos medicamentos tienen precio máximo de venta regulado por la Comisión Nacional de Precios de Medicamentos.
  → **Impacto:** campo `precio_maximo_regulado` en el producto y validación que impida publicar por encima.

### 3.3 Consecuencia arquitectónica

Todo lo anterior se traduce en un **motor de reglas de dispensación** en la capa de dominio, no en `if`s regados por los controladores. Es el componente que más va a cambiar con el tiempo y el que más caro sale equivocarse.

---

## 4. Actores y roles

| Rol | Quién es | Qué puede hacer |
|---|---|---|
| **Cliente (registrado)** | Comprador final | Navegar catálogo, comprar OTC, subir fórmulas, ver historial y estado de pedidos, gestionar direcciones, recordatorios de tratamiento |
| **Cliente (invitado)** | Comprador sin cuenta | Comprar OTC únicamente. Sin fórmulas (no hay a quién asociar el dato sensible) |
| **Vendedor / Auxiliar** | Personal de mostrador | Ver y preparar pedidos, atender mostrador (POS), consultar inventario, registrar entradas, atender el chat |
| **Director Técnico / Regente** | Responsable sanitario — en Centrodrogas es la misma persona que el propietario y administrador | **Único** que valida y aprueba fórmulas y autoriza la dispensación de medicamentos bajo fórmula. Firma digital + trazabilidad |
| **Domiciliario** | Repartidor | App/PWA: ver ruta asignada, marcar entregado, registrar pago contraentrega, evidencia de entrega |
| **Administrador** | Dueño / gerente | Todo lo anterior + precios, márgenes, usuarios, reportes, configuración, cierre de caja |

> **Confirmado:** la droguería ya cuenta con moto propia o mensajero fijo que cubre casi toda Florencia, y trabajan entre 3 y 5 personas con 3 equipos simultáneos sobre una base de datos compartida en red. El inventario unificado ya es una realidad operativa, no algo por convencer.
>
> **Riesgo del validador único:** al ser el regente la misma persona que el dueño, si él no está no se aprueban fórmulas. El sistema publica un horario de validación explícito en vez de dejar al cliente esperando indefinidamente.

**Modelo de permisos:** RBAC con permisos granulares (`spatie/laravel-permission`), no roles hardcodeados. Un usuario puede tener varios roles.

---

## 5. El diferenciador: lectura de fórmulas médicas

Esta es la funcionalidad que hace del proyecto algo vendible, y también la más delicada. **Decisión tomada: OCR + IA con validación humana obligatoria.**

### 5.1 Flujo

```
1. El cliente acepta el consentimiento de datos de salud  ──► sin esto, no se sube nada
2. Sube foto(s) de la fórmula desde el celular
3. El sistema encola el procesamiento (job asíncrono)
4. Pipeline: normalización de imagen → OCR → extracción estructurada con LLM
5. Salida: {médico, fecha, diagnóstico?, ítems:[{medicamento, concentración, forma, cantidad, posología}]}
6. Cada ítem se intenta emparejar contra el catálogo (nombre comercial, principio activo, CUM)
   → match exacto / match probable / sin match
7. Se crea una COTIZACIÓN EN BORRADOR, nunca un pedido
8. El Director Técnico ve la imagen original + lo extraído lado a lado, corrige y APRUEBA
9. Solo entonces el cliente recibe la cotización y puede pagar
```

### 5.2 Salvaguardas no negociables

- **Ningún ítem extraído automáticamente llega al cliente sin aprobación humana.** El estado inicial de toda fórmula es `pendiente_validacion`.
- **Nivel de confianza por ítem.** Si el emparejamiento no es exacto, el ítem se marca en rojo para el validador.
- **La imagen original siempre visible** junto a la extracción. El validador aprueba contra el original, no contra el texto.
- **Trazabilidad completa:** quién validó, cuándo, qué cambió respecto a lo extraído. Inmutable.
- **Sin diagnóstico ni consejo clínico.** El sistema nunca sugiere tratamientos, no interpreta el diagnóstico, no reemplaza al médico. Eso sería ejercicio ilegal de la medicina.
- **Vigencia de la fórmula.** El sistema calcula si está vencida según la fecha de expedición y alerta.
- **Cifrado en reposo** de las imágenes, almacenamiento fuera del webroot, URLs firmadas de corta duración.
- **Retención definida:** las fórmulas se conservan el tiempo que exija la norma y luego se purgan automáticamente. [PENDIENTE: confirmar plazo exacto con el director técnico]

### 5.3 Opciones técnicas para el OCR

| Opción | Costo | Precisión con letra manuscrita | Nota |
|---|---|---|---|
| Tesseract (local) | Gratis | Baja | Sirve para fórmulas impresas de EPS |
| Google Cloud Vision | ~USD 1.5 / 1.000 img | Alta | Buena relación costo/beneficio |
| Modelo multimodal (Claude/GPT vision) | Variable | Muy alta, entiende contexto | Extrae estructura directamente, sin OCR intermedio |

**Recomendación:** empezar con un modelo multimodal —resuelve OCR y extracción estructurada en un solo paso y maneja mejor la letra de médico— con Tesseract como respaldo para fórmulas impresas. Medir costo real por fórmula antes de comprometerse.

> **Realidad a considerar:** la letra manuscrita de un médico es el caso más difícil que existe en OCR. La expectativa correcta no es "el sistema lee la fórmula perfecta", sino **"el sistema le ahorra el 80% del trabajo al validador"**. Esa es la promesa que se le hace al cliente.

---

## 6. El otro cuello de botella: carga ágil de medicamentos

Es la parte que dijiste que hay que "ver bien", y con razón: **una droguería con 3.000 referencias no va a llenar un formulario 3.000 veces.** Si esto no se resuelve, el proyecto muere en el arranque.

Propuesta de **cinco vías de carga**, de mayor a menor volumen:

### 6.1 Catálogo maestro precargado (la clave del asunto)

El sistema trae un **catálogo maestro nacional de medicamentos** precargado, construido desde los datos públicos de registros sanitarios del INVIMA (CUM, nombre comercial, principio activo, concentración, forma farmacéutica, laboratorio, condición de venta).

El droguista **no crea productos: los activa.** Busca "acetaminofén 500", encuentra la referencia exacta y solo digita **precio y stock**. Dos campos en vez de quince.

> Este es el diferenciador técnico más grande frente a un ecommerce genérico, y el que hace viable la carga masiva.

### 6.2 Alta por código de barras desde el celular

PWA que usa la cámara del celular para leer el **EAN-13** de la caja:
- Si el EAN existe en el catálogo maestro → pide precio, stock, lote y vencimiento. **~8 segundos por producto.**
- Si no existe → captura foto de la caja y la IA precarga los campos para que el droguista solo confirme.

El auxiliar puede recorrer las estanterías con el celular y cargar el inventario físico real.

### 6.3 Importación masiva desde Excel

El proveedor mayorista (Copidrogas, Coopidrogas, Cofarma, etc.) entrega listados en Excel. El módulo permite:
- Subir el archivo y **mapear columnas visualmente** (arrastrar "Descripción" → "nombre del producto").
- **Previsualizar** las primeras 20 filas antes de confirmar.
- Detectar duplicados por EAN/CUM y decidir: crear, actualizar precio, ignorar.
- Guardar el mapeo como **plantilla del proveedor** para la próxima vez (segunda importación: dos clics).
- Procesamiento asíncrono en cola con reporte de errores por fila descargable.

### 6.4 Entrada por foto de factura del proveedor

El droguista fotografía la factura de compra → OCR extrae ítems, cantidades y costos → genera un borrador de **entrada de inventario** para confirmar. Actualiza stock y costo promedio de una sola vez.

### 6.5 Alta manual asistida

Para el caso residual. Formulario con autocompletado desde el catálogo maestro, duplicación de referencia similar ("crear como copia de...") y valores por defecto por categoría.

### 6.6 Métrica de éxito de este módulo

> **Objetivo:** cargar 500 referencias en menos de 2 horas de trabajo de una persona. Si no se logra, el módulo no está terminado.

---

## 7. Módulos del sistema

| Cód. | Módulo | Descripción | Fase |
|---|---|---|---|
| M01 | Autenticación y usuarios | Registro, login, verificación, recuperación, sesiones | 1 |
| M02 | Roles y permisos | RBAC granular, auditoría de accesos | 1 |
| M03 | Catálogo maestro de medicamentos | Base nacional precargada, CUM, principio activo, ATC | 1 |
| M04 | Productos e inventario | Precios, stock, lotes, vencimientos, ubicación | 1 |
| M05 | Carga masiva | Importación Excel, código de barras, foto de factura | 1 |
| M06 | Tienda y catálogo público | Búsqueda, filtros, ficha de producto, SEO local | 1 |
| M07 | Carrito y checkout | Reglas de dispensación, direcciones, cobertura | 1 |
| M08 | Pagos | Pasarela + contraentrega | 1 |
| M09 | Pedidos | Estados, preparación, alistamiento, seguimiento | 1 |
| M10 | **Fórmulas médicas** | Carga, OCR/IA, validación, cotización | 2 |
| M11 | Domicilios | Zonas, tarifas, asignación, ruta, evidencia de entrega | 2 |
| M12 | Facturación electrónica | Integración DIAN vía proveedor tecnológico | 2 |
| M13 | POS / Mostrador | Venta presencial, cierre de caja, inventario unificado | 2 |
| M14 | Notificaciones | WhatsApp, correo, push | 2 |
| M15 | Reportes y analítica | Ventas, rotación, faltantes, margen, vencimientos | 3 |
| M16 | Control especial | Libros FNE, fuera del ecommerce | 3 |
| M17 | Adherencia y recompra | Recordatorios de tratamiento, suscripción de crónicos | 3 |
| M18 | Administración | Configuración, parámetros, respaldo | 1 |

---

## 8. Ideas adicionales que propongo (para tu decisión)

Pediste sugerencias. Estas son las que a mi juicio valen la pena, ordenadas por relación valor/esfuerzo:

### Alto valor, esfuerzo bajo-medio

1. **Inventario unificado mostrador + web (M13).** Si el ecommerce no comparte inventario con la caja física, se va a vender lo que no hay. Esto no es opcional, es condición de que el sistema funcione. Además le da al dueño una razón para usar el sistema todos los días.
2. **Alertas de vencimiento y control de lotes.** Dolor real y costoso (plata que se bota), y además exigencia normativa de trazabilidad. Tablero de "vence en 30/60/90 días" con sugerencia de promoción o devolución al proveedor.
3. **Buscador por principio activo con equivalente genérico.** El cliente busca "Dolex" y el sistema muestra también "Acetaminofén 500mg genérico — $X menos". Le ahorra plata al cliente y le sube margen a la droguería (el genérico suele dejar más). Es un gancho comercial fuerte y honesto.
4. **Panel de faltantes.** Registrar qué buscó la gente y no había o estaba agotado. Es información de compra que hoy nadie tiene y que se convierte directamente en ventas.
5. **WhatsApp como canal de notificación (no de venta).** En Caquetá la gente vive en WhatsApp. "Tu pedido va en camino", "tu fórmula fue aprobada, aquí está tu cotización". Mucho mejor conversión que el correo.
6. **Cobertura de domicilio por zonas.** Polígonos/barrios de Florencia con tarifa y tiempo estimado por zona. Evita aceptar pedidos que no se pueden entregar.

### Alto valor, esfuerzo alto

7. **Recordatorio de tratamiento y recompra (M17).** Si el cliente compró 30 tabletas con posología de 1 diaria, a los 25 días llega un mensaje: "se te está acabando el tratamiento, ¿te lo enviamos?". Convierte una venta única en recurrente. Es la funcionalidad con mayor impacto en ingresos a mediano plazo y la que más se apoya en la lectura de fórmulas.
8. **Programa de crónicos / suscripción mensual.** Hipertensos, diabéticos. Entrega programada mensual con precio preferencial. Ingreso predecible para la droguería.
9. **Alerta de interacciones medicamentosas para el validador.** Cuando el Director Técnico valida una fórmula, el sistema le advierte de interacciones conocidas entre los ítems. **Solo para el personal profesional, nunca visible al cliente.** Es apoyo a la decisión de un profesional, no consejo médico automatizado. Requiere una fuente de datos confiable de interacciones.

### Considerar más adelante

10. **PWA offline para el vendedor.** Ya tienes experiencia en offline-first con ColOffline; el mostrador debe poder seguir vendiendo si se cae internet, y sincronizar después.
11. **Convenios con EPS/IPS locales** para entrega de medicamentos del POS. Cambia el modelo de negocio; requiere conversación comercial, no técnica.
12. **Cotizador multi-droguería.** Si el modelo funciona, vender el software a otras droguerías de Caquetá como SaaS. **Diseña el modelo de datos con esto en mente desde ahora** (ver §9.4): sale casi gratis al inicio y carísimo después.

### Lo que recomiendo NO hacer

- **Teleconsulta o cualquier cosa que se parezca a diagnosticar.** Prohibido para droguerías y riesgo legal serio.
- **Venta de control especial en línea.** Ni con validación. No.
- **Sugerir medicamentos "para" un síntoma.** El buscador busca productos, no recomienda tratamientos.

---

## 9. Arquitectura técnica

### 9.1 Stack (decidido)

| Capa | Tecnología | Razón |
|---|---|---|
| Backend | **Laravel 11 (PHP 8.3)** | Aprovecha tu base en PHP; trae Eloquent, migraciones, colas, políticas, testing y validación de fábrica |
| Base de datos | **MySQL 8** | Ya lo manejas; suficiente para el volumen esperado |
| Frontend | Blade + Livewire 3 + Bootstrap 5 | Reactividad sin montar una SPA. Una sola base de código |
| Cache / colas | Redis | Sesiones, cache de catálogo, cola de OCR |
| Cola de trabajos | Laravel Queue + Horizon | OCR, importaciones, notificaciones, correos |
| Almacenamiento | Disco local cifrado (fase 1) → S3-compatible | Imágenes de fórmulas y productos |
| Búsqueda | MySQL FULLTEXT (fase 1) → Meilisearch (fase 2) | 3.000 productos no justifican Meilisearch al inicio |
| Despliegue | Docker + Dokploy + Traefik en el VPS Hostinger | Tu infraestructura actual |
| Observabilidad | Laravel Telescope (dev) + logs estructurados + Sentry | Sin esto no se depura producción |

> **Nota sobre Livewire:** si más adelante se quiere app móvil nativa, la capa de servicios ya estará separada y solo hay que exponer controladores de API. Por eso importa la disciplina de capas (§9.2).

### 9.2 Capas

```
┌─────────────────────────────────────────────────────┐
│ PRESENTACIÓN   Controllers · Livewire · API Resources│
├─────────────────────────────────────────────────────┤
│ APLICACIÓN     Services · Actions · DTOs · Jobs      │
│                (casos de uso: RealizarPedido,        │
│                 ValidarFormula, ImportarCatalogo)    │
├─────────────────────────────────────────────────────┤
│ DOMINIO        Entidades · Reglas de dispensación ·  │
│                Políticas · Eventos de dominio        │
├─────────────────────────────────────────────────────┤
│ INFRAESTRUCTURA Eloquent · Repositorios · Pasarela · │
│                 OCR · WhatsApp · DIAN · Storage      │
└─────────────────────────────────────────────────────┘
```

**Reglas de disciplina (las que hacen la diferencia entre "escalable" y "escalable en el papel"):**
- Los controladores **no** contienen lógica de negocio. Reciben, delegan a un Service/Action, responden.
- Las reglas normativas viven en el **dominio**, en una sola clase (`MotorReglasDispensacion`), testeada con pruebas unitarias.
- Toda integración externa (pasarela, OCR, WhatsApp, DIAN) va detrás de una **interfaz**. Cambiar de proveedor debe ser cambiar una línea en el contenedor de servicios, no reescribir el módulo.
- Nada que tarde más de 1 segundo se hace en el ciclo petición-respuesta: va a una **cola**.
- Todo evento relevante emite un **evento de dominio** que alimenta la bitácora de auditoría.

### 9.3 Entidades principales (borrador)

```
usuarios ──< roles_usuario >── roles ──< permisos
usuarios ──< direcciones
usuarios ──< pedidos ──< items_pedido >── productos
usuarios ──< formulas ──< items_formula >── productos

catalogo_maestro (CUM, EAN, nombre, principio_activo, concentracion,
                  forma_farmaceutica, laboratorio, condicion_venta,
                  precio_maximo_regulado)
        │
        └──< productos (id_droguería, precio, activo, imagen)
                  │
                  ├──< lotes (numero, fecha_vencimiento, cantidad, costo)
                  └──< movimientos_inventario (tipo, cantidad, motivo, usuario)

formulas (id_cliente, imagen_cifrada, estado, medico, fecha_expedicion,
          extraccion_json, confianza, validada_por, validada_en,
          consentimiento_id, fecha_purga)

pedidos (estado, subtotal, domicilio, total, metodo_pago,
         requiere_formula, formula_id?, zona_id)

auditoria (usuario, accion, entidad, entidad_id, antes, despues, ip, fecha)
consentimientos (usuario, tipo, texto_version, aceptado_en, ip)
zonas_domicilio (nombre, poligono, tarifa, tiempo_estimado, activa)
```

### 9.4 Preparar el terreno para multi-droguería

Aunque la fase 1 sea solo Centrodrogas, incluir desde el inicio una tabla `droguerias` y una columna `drogueria_id` en productos, inventario, pedidos y usuarios de personal. Con un *global scope* de Eloquent, el sistema opera exactamente igual con una sola droguería, pero queda listo para vender como SaaS sin una migración traumática.

**Costo hoy:** una tabla y una columna. **Costo dentro de un año:** un mes de refactor. Es la decisión de arquitectura con mejor retorno del proyecto.

### 9.5 Requisitos no funcionales

| Atributo | Objetivo |
|---|---|
| Rendimiento | Catálogo < 1.5 s en 3G; búsqueda < 300 ms |
| Disponibilidad | 99% (no es un banco; ser honesto en la propuesta) |
| Seguridad | HTTPS obligatorio, hash Argon2id/bcrypt, CSRF, consultas preparadas, rate limiting en login y carga de fórmulas, headers de seguridad |
| Datos sensibles | Cifrado en reposo de fórmulas, acceso por rol, URLs firmadas, purga automática |
| Auditoría | Bitácora inmutable de toda acción sobre inventario, precios y fórmulas |
| Respaldo | Backup diario automático de BD + almacenamiento, con restauración probada |
| Móvil | Mobile-first. **El 80%+ del tráfico será celular** |
| Accesibilidad | Contraste AA, tipografía legible — mucho cliente adulto mayor |

---

## 10. Pagos y logística

### 10.1 Pasarela de pago

Comparativa de comisiones vigentes en 2026 (verificar tarifas directamente con cada proveedor antes de firmar):

| Pasarela | Tarjetas | PSE | Nota |
|---|---|---|---|
| **Wompi** (Bancolombia) | ~2,99% + fijo | ~1,49% | Tarifa preferencial en Nequi; conviene si la cuenta de la droguería es Bancolombia |
| **Mercado Pago** | ~2,99% + IVA | ~1,99% | Base de usuarios registrados grande, opción de cuotas |
| **ePayco** | 2,79%–3,50% según volumen | Competitiva | Buen soporte local para pymes |

**Recomendación:** **Wompi**, siempre que la droguería tenga cuenta Bancolombia — la integración con Nequi y PSE barato pesa mucho en un mercado donde la mayoría paga por transferencia. Detrás de la interfaz `PasarelaDePago`, cambiarla después no cuesta.

**Contraentrega en efectivo:** imprescindible en fase 1. Buena parte del mercado local no paga en línea todavía. Requiere manejo de cambio, conciliación por domiciliario y cierre de caja.

### 10.2 Domicilios

Fase 1: flota propia (el mismo personal), zonas por comuna/barrio de Florencia con tarifa fija por zona. Nada de integración con operadores logísticos hasta que el volumen lo justifique.

> **Restricción legal sobre la cobertura.** Por el art. 23 de la Resolución 1896 de 2023, la droguería responde por la condición del medicamento hasta la entrega, **aunque el transporte lo haga un tercero**. Enviar por encomienda a municipios lejanos (Solano, Cartagena del Chairá, San Vicente del Caguán) traslada un riesgo real al establecimiento, sin control sobre temperatura ni tiempos.
>
> **Recomendación:** fase 1 limitada a **Florencia urbana**. Los demás municipios del Caquetá entran como *pedido especial* — cotización manual, flete a cargo del cliente, fuera de la promesa de tiempo de entrega — y solo si el propietario acepta el riesgo por escrito. Los medicamentos que requieren cadena de frío quedan excluidos del envío intermunicipal mientras no exista un procedimiento validado. Ver el Bloque B del documento 02 (guía de entrevista) para las preguntas que definen esto.

### 10.3 Facturación electrónica

Integrar con un **proveedor tecnológico habilitado por la DIAN** vía API (Alegra, Siigo, Factus, etc.). **No construir facturación electrónica desde cero** — es un proyecto entero por sí solo y cambia con cada resolución de la DIAN. [PENDIENTE: verificar qué software contable usa hoy la droguería; puede que ya tenga proveedor.]

---

## 11. Hoja de ruta

### Fase 0 — Descubrimiento (1–2 semanas)
Entrevista con el propietario (§12), auditoría de lo que ya usa, definición de alcance real, propuesta comercial y cronograma. **No se escribe una línea de código en esta fase.**

### Fase 1 — MVP vendible (8–10 semanas)
Autenticación y roles · catálogo maestro precargado · productos e inventario con lotes · **carga masiva (Excel + código de barras)** · tienda pública · carrito con reglas de dispensación · pago con pasarela + contraentrega · pedidos con estados · panel de administración.

**Criterio de aceptación:** la droguería puede cargar su inventario completo y recibir su primera venta en línea real de un producto de venta libre.

### Fase 2 — El diferenciador (6–8 semanas)
**Módulo de fórmulas con OCR/IA y validación** · POS de mostrador con inventario unificado · domicilios con zonas · notificaciones por WhatsApp · facturación electrónica.

**Criterio de aceptación:** un cliente sube una foto de su fórmula y recibe una cotización validada en menos de 15 minutos en horario hábil.

### Fase 3 — Escalar (continuo)
Reportes y analítica · adherencia y recompra · alertas de vencimiento · panel de faltantes · control especial · preparación multi-droguería.

---

## 12. Preguntas para el propietario de Centrodrogas

Llevar esta lista a la primera reunión. Las respuestas cambian el alcance, el precio y hasta la viabilidad.

### Negocio
1. ¿Cuántas referencias maneja el inventario aproximadamente? ¿Cuántas se mueven realmente?
2. ¿Cuántas ventas al día, y de qué ticket promedio?
3. ¿Ya vende por WhatsApp? ¿Cuántos pedidos así al día?
4. ¿Hace domicilios hoy? ¿Con quién, con qué costo, hasta dónde llega?
5. ¿Cuál es el objetivo con la página: vender más, atender mejor, o dejar de perder tiempo en el mostrador?

### Operación
6. ¿Qué software usa hoy para inventario y facturación? ¿Se puede exportar? ¿Ya factura electrónicamente y con qué proveedor?
7. ¿Cuántas personas trabajan en la droguería y en qué turnos?
8. ¿Quién es el director técnico (Químico Farmacéutico o Regente)? ¿Está disponible para validar fórmulas y en qué horario?
9. ¿Cómo llega la mercancía? ¿Qué proveedores y en qué formato entregan los listados de precios?
10. ¿Maneja medicamentos de control especial? ¿Cómo lleva los libros hoy?
11. ¿Tiene convenios con EPS, IPS o empresas?

### Técnico y legal
12. ¿La droguería tiene cuenta bancaria empresarial? ¿En qué banco? (define la pasarela)
13. ¿Tiene NIT, RUT actualizado y concepto sanitario vigente?
14. ¿Tiene política de tratamiento de datos personales publicada? (la va a necesitar sí o sí)
15. ¿Tiene dominio y redes sociales? ¿Fotos de productos?
16. ¿Quién va a mantener el catálogo actualizado día a día? **Esta es la pregunta que más proyectos ha matado.**

### Comercial (tu lado)
17. ¿Cuál es el presupuesto? ¿Pago único, mensualidad, o porcentaje de ventas?
18. ¿Quién asume los costos recurrentes (hosting, pasarela, OCR, WhatsApp API, dominio)?
19. ¿De quién es el software al final? Definir licencia y propiedad intelectual **por escrito**.
20. ¿Qué pasa si el proyecto no funciona comercialmente? Definir criterios de éxito medibles desde el día uno.

---

## 13. Riesgos

Se revisa al abrir cada sprint (skill `operations:risk-assessment`). Nivel = probabilidad × impacto: alta × alto es **crítico**; alta × medio o media × alto, **alto**; media × medio o baja × alto, **medio**; lo demás, **bajo**.

### 13.1 Riesgos del proyecto

| Riesgo | Nivel | Mitigación | Estado (sprint 3) |
|---|---|---|---|
| El propietario no valida el proyecto o no tiene presupuesto | Crítico | **Hacer la Fase 0 antes de construir nada.** No invertir semanas en código sin acuerdo | Mitigado: el propietario participa y decide (vida útil, domicilios, clasificación de lo exhibible) |
| El catálogo no se mantiene actualizado | Crítico | Que la carga sea trivial (§6) + inventario unificado con el mostrador, para que actualizar sea consecuencia de vender, no una tarea extra | Abierto: M03 y M04 cerrados en el sprint 2; se juega en M05, la carga masiva (ver 13.3) |
| El OCR de fórmulas manuscritas falla más de lo esperado | Alto | Validación humana desde el diseño; vender "ahorro de tiempo", no "lectura automática" | Abierto (sprint 7) |
| Incumplimiento normativo | Alto | Motor de reglas en el dominio, revisión con el director técnico, bloqueo duro de control especial | Parcial: R01–R06, R08 (vigencia) y R12 en el motor con pruebas; tres preguntas esperan asesoría legal (doc 07) |
| Fuga de datos de salud | Alto | Cifrado, acceso mínimo, auditoría, purga, consentimiento explícito | Parcial: documento cifrado, consentimientos versionados, bitácora `auditoria` inmutable y copias cifradas fuera del servidor; la política de datos, antes del primer cliente |
| Baja adopción de pago en línea en Caquetá | Medio | Contraentrega desde el día uno | Abierto (sprint 5) |
| Alcance que crece sin control | Medio | Fases con criterio de aceptación explícito y firmado | Abierto |
| Dependencia de una sola persona (tú) | Medio | Documentación, pruebas automatizadas, código legible | Parcial: README, diagramas, deuda y runbook de despliegue documentados; CI con compuerta a producción |

### 13.2 Riesgos del sprint 2 (M03 catálogo maestro + M04 productos e inventario)

Hallazgo que los origina: el conjunto de datos abiertos **«Código Único de Medicamentos Vigentes»** del INVIMA (datos.gov.co, `i7cb-raxc`, actualización mensual, ~157 000 filas a octubre de 2026) trae 29 columnas: expediente, producto, titular, registro, fechas, estado del registro y del CUM, ATC, vía, principio activo, concentración, forma farmacéutica, presentación, entre otras. **No trae condición de venta, ni marca de control especial, ni código de barras, ni precio máximo.** Y `catalogo_maestro.condicion_venta` es obligatoria.

| # | Riesgo | Prob. | Imp. | Nivel | Mitigación | Responsable |
|---|---|---|---|---|---|---|
| S2-1 | **Condición de venta mal clasificada al importar el maestro.** Como la fuente no la trae, un importador que asuma `venta_libre` exhibiría y vendería sin fórmula medicamentos que la exigen (R02, R03), y uno de control especial podría publicarse (R01) | Alta | Alto | **Crítico** | Ningún registro entra como `venta_libre` por defecto: entra como `bajo_formula` (el lado seguro: no se exhibe y exige fórmula) y marcado como *por clasificar*. Solo el regente lo pasa a `venta_libre`. Control especial se cruza con el listado del Fondo Nacional de Estupefacientes (Res. 1478 de 2006) y además lo confirma el regente. Prueba: importar un registro nuevo nunca lo deja en venta libre | Desarrollador · regente |
| S2-2 | **El código de barras no viene en el maestro.** El criterio de RF03-04 («escanear un EAN-13 de una caja real identifica la referencia») no se cumple con datos públicos | Alta (cierto) | Medio | **Alto** | El EAN se **aprende**: se asocia la primera vez que se escanea una caja al recibirla, y desde ahí el mostrador lo reconoce. Ajustar el criterio de aceptación del doc 04. Va junto con la deuda #11 (EAN de lo no farmacéutico) | Desarrollador |
| S2-3 | **Forma y volumen del conjunto de datos.** Unas 157 000 filas, con indicios de una fila por principio activo (las combinaciones se repetirían). Una importación ingenua duplicaría presentaciones, y la búsqueda tolerante a errores en menos de 300 ms (RF03-05) no está garantizada en MySQL | Media | Medio | **Medio** | Antes de diseñar el importador, descargar el CSV y medir: filas por CUM, valores de `estadocum`, nulos. Agrupar por expediente + consecutivo CUM. Importar en cola, por bloques e idempotente por CUM. Medir la búsqueda con los datos reales, no con 10 de prueba | Desarrollador |
| S2-4 | **La actualización mensual cambia el estado de un registro** (vencido, cancelado) y la droguería sigue vendiéndolo | Media | Alto | **Alto** | La actualización solo toca columnas del maestro, nunca precio ni stock (RF03-06). Todo cambio de `estado_registro` deja rastro y avisa al regente. Qué estados permiten vender espera asesoría legal (doc 07, deuda bloqueada) | Desarrollador · asesoría legal |
| S2-5 | **El precio máximo regulado no está en el maestro** y su unidad (caja o unidad mínima) está sin resolver: R05 no protege nada si el campo está vacío | Media | Alto | **Alto** | En el sprint 2, el regente lo captura a mano para los productos regulados que la droguería vende. La unidad, con la asesoría legal antes de vender fraccionado. La fuente oficial (circulares de la Comisión Nacional de Precios) se evalúa como importación en M05 | Regente · asesoría legal |
| S2-6 | **Pantallas de M04 antes que la bitácora `auditoria`.** Cambios de precio, bloqueos de lote y ajustes de inventario quedarían sin rastro inmutable (RF02-05, RF04-06, RF04-12) | Alta | Medio | **Alto** | `auditoria` y `correlation_id` van antes de la primera pantalla (doc 07, #4 y #8) | Desarrollador |
| S2-7 | **Clasificar le cae al regente**, que es también el propietario y el que atiende. Si la cola *por clasificar* es de miles, no avanza y la tienda arranca vacía | Media | Medio | **Medio** | No se clasifica el maestro entero: solo lo que la droguería activa. Se empieza por lo no farmacéutico (pañales: no necesita clasificación) y por las ~200 referencias de más rotación. Medir el tiempo por referencia en la primera sesión real | Propietario · desarrollador |
| S2-8 | **Fotos de producto tomadas de internet.** Las fotos de los laboratorios tienen derechos, y R04 limita la ficha a la cara principal del empaque | Media | Bajo | **Bajo** | Fotos propias de la caja, tomadas en la droguería al recibir. Si un laboratorio da autorización por escrito, se usan las suyas | Propietario |
| S2-9 | ~~**La integración continua no está verificada.**~~ **Cerrado** el 13 de noviembre de 2026: el primer build en GitHub salió en verde (pruebas en MySQL 8.4 y `composer audit`) | — | — | — | — | — |

**Decisión del propietario sobre S2-1** (13 de noviembre de 2026): todo registro del maestro entra como `bajo_formula` y *por clasificar*; solo el regente lo pasa a `venta_libre`; control especial se cruza con el listado del FNE y lo confirma el regente.

### 13.3 Riesgos del sprint 3 (M05 carga masiva)

Alcance decidido el 22 de noviembre de 2026: importar listas en Excel o CSV y dar de alta con la cámara del celular. Las fotos con IA (factura del proveedor, caja sin código) quedan para M10, que también las necesita, midiendo antes el costo. No hay listas reales de proveedores todavía: el importador se diseña para cualquier Excel o CSV y se prueba con listas reales cuando el propietario las consiga.

| # | Riesgo | Prob. | Imp. | Nivel | Mitigación | Responsable |
|---|---|---|---|---|---|---|
| S3-1 | **Un medicamento entra como producto no farmacéutico por una fila del Excel.** Lo no farmacéutico se exhibe: la tienda mostraría un medicamento en portada o categorías (R03), sin la ficha limitada de R04, y quizá uno bajo fórmula o de control especial (R01, R02) | Alta | Alto | **Crítico** | Un medicamento **solo** entra emparejado con el maestro (CUM o código de barras aprendido) y queda *por clasificar* si no lo está. Una fila que no empareja y se parece a medicamentos del maestro **no se crea**: va a una lista de revisión, como en HU-04.2. La importación nunca confirma «no es medicamento» por su cuenta | Desarrollador · administrador |
| S3-2 | **Un mapeo equivocado cambia cientos de precios** (la columna del costo tomada por la del precio de venta, o un archivo con precios viejos) | Media | Alto | **Alto** | Vista previa con los errores marcados y el resumen de lo que cambiaría (cuántos precios suben o bajan y cuánto), antes de confirmar. Cada precio pasa por `CambiarPrecio`, con R05 y la bitácora. La importación se deshace entera en 24 horas | Desarrollador · administrador |
| S3-3 | **Entrar inventario sin recepción técnica.** Una columna de existencias en el Excel crearía lotes sin acta, sin revisar el vencimiento ni el registro INVIMA (Res. 1403 de 2007) | Alta | Alto | **Crítico** | La importación crea productos y precios, **nunca inventario**. La mercancía que llega entra por la recepción (HU-04.3). Lo que ya está en los estantes el día que arranca el sistema entra por un **inventario inicial** con acta, lote por lote, con las mismas reglas de la recepción (vencimiento, registro, 30 días) | Desarrollador · regente |
| S3-4 | **Archivo malicioso o enorme**: un .xlsx que es un zip bomba, XML con entidades externas, o un CSV con fórmulas (`=HYPERLINK(...)`) que se ejecutan al abrir el reporte de errores en Excel | Media | Medio | **Medio** | Lector por flujo que no evalúa fórmulas ni resuelve entidades, límite de tamaño y de filas, archivo en disco privado con nombre aleatorio, borrado al terminar. El reporte descargable escapa lo que empieza por `=`, `+`, `-` o `@`. Revisión con la skill de seguridad antes de construir la subida | Desarrollador |
| S3-5 | **Las listas reales no se parecen al formato genérico**: varias hojas, encabezados en la fila 4, precios con «$» y puntos de miles, códigos de barras convertidos a notación científica por Excel | Alta | Medio | **Alto** | Mapeo de columnas manual con la vista previa; lectura de números en formato colombiano. Un EAN en notación científica es una fila con error, no un código inventado. Probar con listas reales en cuanto lleguen, antes de cerrar el sprint | Desarrollador · propietario |
| S3-6 | **Repetir la importación duplica productos** o la deja a medias si el worker se reinicia en la mitad (un despliegue) | Media | Medio | **Medio** | Cada fila es idempotente: busca primero por código de barras, CUM o producto ya creado por esta importación. El trabajo se parte en tramos que se pueden reanudar. Criterio de aceptación del doc 04: repetir el mismo archivo no duplica | Desarrollador |
| S3-7 | **La cámara del celular no lee bien** en equipos de gama baja, con poca luz o sin la API `BarcodeDetector` | Media | Medio | **Medio** | Lector en el navegador con respaldo (biblioteca de lectura por software) y siempre la opción de escribir el código. El lector láser del mostrador ya funciona (HU-03.4). Medir con el celular real de quien va a cargar | Desarrollador |
| S3-8 | **Una importación choca con alguien que edita el mismo producto** en el panel | Baja | Medio | **Bajo** | Cada fila usa las mismas acciones que el panel, con su `version` y sus bloqueos en el orden maestro → producto (doc 07 #22). Un conflicto es una fila con error en el reporte, no un precio pisado | Desarrollador |
| S3-9 | **La meta de M05 (500 referencias en menos de 2 horas) no se cumple** porque el cuello de botella es clasificar medicamentos (S2-7), no cargarlos | Media | Medio | **Medio** | Medir con el propietario: cuánto tarda cargar 50 productos y cuánto clasificarlos. Empezar por lo no farmacéutico y por las referencias de más rotación | Propietario · desarrollador |
| S3-10 | **La droguería ya usa otro programa (Magister) para el mostrador y el inventario**, en dos computadores, y probablemente para la factura electrónica. Hallazgo del 28 de noviembre de 2026. Con dos sistemas, las existencias de la tienda en línea se desfasan de las del mostrador (R06) y el personal tendría que llevar las dos cosas | Alta | Alto | **Alto** | Antes del sprint 4, el propietario decide entre reemplazar Magister (M13 y la factura electrónica), sincronizar desde Magister o hacerlo por etapas. Averiguar qué hace Magister (factura DIAN, lotes y vencimientos, exportación a Excel). La carga masiva del sprint 3 sirve para importar su exportación | Propietario · desarrollador |

---

## 14. Fuentes consultadas

- [Resolución 1896 de 2023 — Venta de medicamentos por canales digitales (MinSalud, PDF)](https://www.minsalud.gov.co/Normatividad_Nuevo/Resoluci%C3%B3n%20No%201896%20de%202023.pdf)
- [Comercialización de medicamentos en canales digitales: normativa actualizada](https://consultorsalud.com/comercializacion-medicamentos-canales-digitales/)
- [Resolución 1403 de 2007 — Modelo de Gestión del Servicio Farmacéutico (INVIMA)](https://www.invima.gov.co/biblioteca/resolucion-1403-2007-modelo-gestion-servicio-farmaceutico)
- [Resolución 1403 de 2007 — texto completo (PDF)](https://www.invima.gov.co/sites/default/files/resolucion_1403_2007.pdf)
- [Resolución 1403 de 2007: lo que toda droguería debe cumplir](https://www.clubdeldroguista.com/resolucion-1403-de-2007-lo-que-toda-drogueria-debe-cumplir/)
- [Resolución 1478 de 2006 — Medicamentos de control especial (PDF)](https://www.invima.gov.co/invima_website/static/attachments/normatividad_normatividad_interna/resolucion_20001478_20de_202006_1.pdf)
- [Fondo Nacional de Estupefacientes — MinSalud](https://www.minsalud.gov.co/salud/MT/Paginas/fondo-nacional-de-estupefacientes-fne.aspx)
- [Código Único de Medicamentos Vigentes — INVIMA, datos abiertos (metadatos y columnas)](https://www.datos.gov.co/api/views/i7cb-raxc.json)
- [Ley 1581 de 2012 — Protección de Datos Personales](https://www.funcionpublica.gov.co/eva/gestornormativo/norma.php?i=49981)
- [Preguntas frecuentes sobre protección de datos — SIC](https://sic.gov.co/preguntas-frecuentes-pdp)
- [Control de publicidad de medicamentos — INVIMA](https://www.invima.gov.co/productos-vigilados/medicamentos-y-productos-biologicos/control-de-publicidad)
- [Pasarelas de pago en Colombia 2026: comisiones y cómo elegir](https://www.studiocontra.co/es/ideas/payment-gateways-in-colombia-2026-fees-how-to-choose)
- [Factura electrónica 2026: quién está obligado](https://www.ikaservices.com.co/factura-electronica-2026-quien-esta-obligado-cambios-radian/)
- [Requisitos para abrir una droguería en Colombia](https://www.clubdeldroguista.com/requisitos-para-abrir-una-drogueria-en-colombia-en-2025/)

---

## 15. Siguiente paso

Con este documento aprobado, los entregables inmediatos son:

1. **Documento de Arquitectura + ADRs** — decisiones técnicas justificadas (Laravel vs. alternativas, Livewire vs. SPA, estrategia de OCR, multi-tenancy).
2. **Modelo de datos completo** — MER, diccionario de datos y migraciones de Laravel.
3. **Requisitos e historias de usuario por módulo** — con criterios de aceptación.
4. **Propuesta comercial para el propietario** — alcance, cronograma, costos recurrentes y precio.

> **Recomendación de orden:** prepara la **propuesta comercial y el cuestionario (§12) primero**, y habla con el dueño antes de escribir código. El documento técnico ya está; lo que falta es el sí del cliente.
