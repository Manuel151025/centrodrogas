# Centrodrogas — Especificación Funcional por Módulo

**Documento:** 04 · **Versión:** 1.2 · **Fecha:** 29 de agosto de 2026 · *v1.2 (13 de noviembre de 2026): M03 ajustado a lo que trae el maestro público del INVIMA*
**Depende de:** 01 — Documento Maestro · 03 — Arquitectura y Modelo de Datos
**Convenciones:** `RFxx-nn` = requisito funcional · `Rnn` = regla del motor de dispensación (doc. 03 §4) · `[Sxx]` = supuesto (doc. 03 §1)

---

## Índice de módulos

| Cód. | Módulo | Fase | Depende de |
|---|---|---|---|
| M01 | Autenticación y usuarios | 1 | — |
| M02 | Roles y permisos | 1 | M01 |
| M03 | Catálogo maestro de medicamentos | 1 | — |
| M04 | Productos e inventario | 1 | M03 |
| M05 | Carga masiva | 1 | M03, M04 |
| M06 | Tienda y catálogo público | 1 | M04 |
| M07 | Carrito y checkout | 1 | M06 |
| M08 | Pagos | 1 | M07 |
| M09 | Pedidos | 1 | M07 |
| M18 | Administración y configuración | 1 | M02 |
| M10 | Fórmulas médicas | 2 | M04, M09 |
| M11 | Domicilios | 2 | M09 |
| M12 | Facturación electrónica | 2 | M09 |
| M13 | POS / Mostrador | 2 | M04, M09 |
| M14 | Notificaciones | 2 | M09 |
| M15 | Reportes y analítica | 3 | M09, M04 |
| M16 | Control especial | 2 | M04 |
| M17 | Adherencia y recompra | 3 | M10, M14 |

---

## M01 · Autenticación y usuarios · Fase 1

**Propósito:** identificar a clientes y personal, con el mínimo de fricción para el cliente y la trazabilidad que exige la norma para el personal.

**Requisitos**

- **RF01-01** Registro de cliente con nombre, apellidos, celular, correo y contraseña. Documento opcional en el registro, obligatorio antes de comprar bajo fórmula.
- **RF01-02** Verificación de celular por código de 6 dígitos (canal WhatsApp o SMS). El correo se verifica por enlace.
- **RF01-03** Inicio de sesión con correo o celular.
- **RF01-04** Recuperación de contraseña por enlace de un solo uso con vigencia de 60 minutos.
- **RF01-05** Compra como invitado, **solo para productos de venta libre** (R02: sin cuenta no hay a quién asociar un dato de salud).
- **RF01-06** Aceptación explícita y registrada de términos y de la política de tratamiento de datos en el registro (tabla `consentimientos`).
- **RF01-07** Consentimiento adicional, separado y específico para datos de salud, solicitado la primera vez que el usuario va a cargar una fórmula. Es revocable.
- **RF01-08** El personal es creado por un administrador; no hay auto-registro de personal.
- **RF01-09** Registro de personal sanitario con tipo, número de registro y vigencia (`personal_sanitario`).
- **RF01-10** Bloqueo temporal tras 5 intentos fallidos en 1 minuto.
- **RF01-11** Perfil del cliente: datos personales, direcciones, historial de pedidos, fórmulas y consentimientos otorgados.

**Criterios de aceptación**

- Un usuario puede registrarse y comprar un producto de venta libre en menos de 3 minutos desde el celular.
- Ningún consentimiento se otorga por casilla premarcada.
- Un usuario puede revocar el consentimiento de datos de salud y, al hacerlo, se programa la purga de sus fórmulas.

---

## M02 · Roles y permisos · Fase 1

**Propósito:** que cada persona vea y pueda hacer exactamente lo que su función requiere, ni más.

**Requisitos**

- **RF02-01** Roles base: `cliente`, `vendedor`, `director_tecnico`, `domiciliario`, `administrador`.
- **RF02-02** Permisos granulares por recurso y acción (`productos.crear`, `formulas.validar`, `precios.editar`, `reportes.ver`…).
- **RF02-03** Un usuario puede tener varios roles simultáneos (el dueño suele ser administrador y vendedor).
- **RF02-04** El permiso `formulas.validar` solo puede asignarse a un usuario con registro sanitario vigente (R09). El sistema lo verifica al asignar y en cada uso.
- **RF02-05** Toda acción sensible queda en `auditoria` con usuario, IP, valor anterior y nuevo.
- **RF02-06** Pantalla de administración de usuarios con activación/desactivación (nunca borrado físico).

**Criterios de aceptación**

- Un vendedor que intente acceder por URL directa a la validación de fórmulas recibe 403 y queda registrado el intento.
- Al vencer el registro sanitario del director técnico, pierde automáticamente la capacidad de validar y el sistema alerta al administrador.

---

## M03 · Catálogo maestro de medicamentos · Fase 1

**Propósito:** que el droguista no cree productos desde cero. Es la pieza que hace viable la carga masiva.

**Requisitos**

- **RF03-01** Base precargada con los datos públicos de registros sanitarios del INVIMA: CUM, registro sanitario, nombre comercial, principio activo, concentración, forma farmacéutica, presentación y laboratorio. *(v1.2: la fuente pública no trae condición de venta, cadena de frío, código de barras ni precio máximo; los decide el regente. Ver doc 01 §13.2 y doc 09, HU-03.1 y HU-03.2.)*
- **RF03-02** Clasificación obligatoria de condición de venta: `venta_libre`, `bajo_formula`, `control_especial`.
- **RF03-03** Marca de `requiere_cadena_frio` y de `precio_maximo_regulado` cuando aplique.
- **RF03-04** Asociación de uno o varios códigos de barras (EAN-13) por referencia.
- **RF03-05** Búsqueda por nombre comercial, principio activo, CUM o código de barras, con tolerancia a errores de digitación.
- **RF03-06** Proceso de actualización periódica del maestro sin sobrescribir los datos comerciales de la droguería (precio, stock).
- **RF03-07** Cuando una referencia del maestro no exista, se puede crear una entrada local marcada como `origen = local` para revisión posterior.

**Criterios de aceptación**

- Buscar "acetaminofén 500" devuelve las presentaciones disponibles en menos de 300 ms.
- Escanear un EAN-13 de una caja real identifica la referencia correcta **a partir de la segunda vez**: la primera, el código se asocia al recibirla (v1.2: el maestro público no trae códigos de barras; doc 09, HU-03.4).
- Actualizar el maestro no altera ningún precio ni stock de la droguería.

---

## M04 · Productos e inventario · Fase 1

**Propósito:** un solo inventario, confiable, con lotes y vencimientos.

**Requisitos**

- **RF04-01** Activar un producto desde el catálogo maestro digitando únicamente precio y stock inicial.
- **RF04-02** Crear productos que no son medicamentos (aseo, cosméticos, dispositivos) con formulario propio.
- **RF04-03** Control de lotes con número, fecha de vencimiento, cantidad y costo unitario.
- **RF04-04** Descuento de inventario por FEFO: primero el lote que vence primero (R12).
- **RF04-05** Registro inmutable de todo movimiento de inventario con saldo anterior y nuevo.
- **RF04-06** Ajustes de inventario con motivo obligatorio y usuario responsable.
- **RF04-07** Bloqueo de venta de lotes vencidos y baja automática al llegar la fecha.
- **RF04-08** Alertas configurables de vencimiento a 90, 60 y 30 días.
- **RF04-09** Alerta de stock mínimo por producto.
- **RF04-10** Validación de precio contra `precio_maximo_regulado` al guardar (R05).
- **RF04-11** Un producto con condición `control_especial` no puede marcarse como publicado (R01); el sistema lo impide en la capa de dominio, no solo en la vista.
- **RF04-12** Histórico de cambios de precio con usuario y fecha.

**Criterios de aceptación**

- Vender 3 unidades descuenta del lote que vence primero y deja el movimiento registrado.
- Intentar publicar un medicamento de control especial falla con mensaje claro y queda en auditoría.
- El tablero muestra los productos que vencen en 30 días ordenados por valor en riesgo.

---

## M05 · Carga masiva · Fase 1

**Propósito:** el módulo que decide si el proyecto vive o muere. **Meta: 500 referencias cargadas en menos de 2 horas de trabajo de una persona.**

**Requisitos**

- **RF05-01 · Importación desde Excel/CSV** con mapeo visual de columnas (arrastrar "Descripción" → "nombre").
- **RF05-02** Previsualización de las primeras 20 filas antes de confirmar, con los errores marcados.
- **RF05-03** Detección de duplicados por EAN o CUM, con decisión por lote: crear, actualizar solo precio, actualizar todo, ignorar.
- **RF05-04** Guardar el mapeo como plantilla del proveedor; la siguiente importación del mismo proveedor toma dos clics.
- **RF05-05** Procesamiento asíncrono en cola con barra de progreso y reporte de errores descargable por fila.
- **RF05-06 · Alta por código de barras** desde el celular usando la cámara (PWA). Si el EAN existe en el maestro, pide solo precio, stock, lote y vencimiento.
- **RF05-07** Si el EAN no existe, permite tomar foto de la caja y precargar los campos con extracción asistida para que el usuario solo confirme.
- **RF05-08 · Entrada por foto de factura del proveedor**: OCR de la factura → borrador de entrada de inventario con ítems, cantidades y costos para confirmar.
- **RF05-09 · Alta manual asistida** con autocompletado desde el maestro y opción "crear como copia de…".
- **RF05-10** Toda importación queda registrada con quién, cuándo, cuántas filas y cuántos errores.
- **RF05-11** Reversión de una importación completa dentro de las 24 horas siguientes.

**Criterios de aceptación**

- Un auxiliar con capacitación de 15 minutos carga 50 productos con el celular en menos de 10 minutos.
- Un archivo del proveedor con 800 filas se importa sin bloquear la interfaz, y el reporte lista exactamente qué filas fallaron y por qué.
- Repetir la importación del mismo archivo no duplica productos.

---

## M06 · Tienda y catálogo público · Fase 1

**Propósito:** vender, cumpliendo estrictamente la Resolución 1896 de 2023. **Este módulo es donde más fácil se incumple la norma.**

**Requisitos**

> **Estrategia del catálogo público (ver doc. 03 §1.4).** La droguería vende pañales, aseo, cosméticos, dispositivos médicos y bebidas *[S15]*, y sobre ese surtido **no pesa ninguna restricción de exhibición**. La tienda se construye entonces como una tienda de cuidado personal y bebé, con la droguería detrás: portada, categorías, promociones y SEO se apoyan en lo no farmacéutico; los medicamentos viven en la capa del buscador. Así se cumple la Resolución 1896 sin dejar el sitio sin cara comercial.

- **RF06-01** Página de inicio con categorías navegables **que contengan únicamente productos no farmacéuticos** (R03; *decisión del propietario, oct. 2026: ningún medicamento, ni de venta libre, va en una categoría navegable*): pañales y bebé, aseo personal, cosméticos, dispositivos médicos, bebidas.
- **RF06-02** Los productos bajo fórmula **no aparecen** en inicio, categorías, destacados, promociones ni recomendados. Solo como resultado de una búsqueda escrita por el usuario (R03).
- **RF06-03** Buscador por nombre comercial, principio activo y marca. **No busca por síntoma ni por indicación.**
- **RF06-04** Ficha de producto limitada a los campos permitidos (R04): foto de la cara principal, principio activo, concentración, forma farmacéutica, marca, presentación aprobada, número de registro sanitario y precio en pesos. **Sin descripción de para qué sirve.**
- **RF06-04b** Los productos no farmacéuticos (aseo, bebé, cosméticos, bebidas) **no** están sujetos a R04: admiten descripción, fotos múltiples, promociones y aparecen en destacados. Son el motor comercial de la portada.
- **RF06-05** Aviso visible en la ficha de un producto bajo fórmula: "Este medicamento requiere fórmula médica. Deberá cargarla para completar la compra."
- **RF06-06** Pie de página con datos de contacto del establecimiento y enlace a la Entidad Territorial de Salud para verificación (R11).
- **RF06-06b** Horario de validación de fórmulas visible en la sección de fórmulas, ya que el establecimiento cuenta con un único regente *[S03]*. El sitio dice cuándo se revisan, en vez de dejar al cliente esperando.
- **RF06-07** Filtros por categoría, laboratorio, precio y disponibilidad.
- **RF06-08** Sugerencia de equivalente genérico por principio activo, mostrando la diferencia de precio, sin afirmar equivalencia terapéutica ni recomendar.
- **RF06-09** Registro de cada búsqueda en la tabla `busquedas` para el panel de faltantes (M15).
- **RF06-10** Mostrar disponibilidad real (stock disponible), no "consultar".
- **RF06-11** SEO local: metadatos, datos estructurados de organización local y URLs limpias.
- **RF06-12** Diseño mobile-first, contraste AA y tipografía legible para clientes adultos mayores.

**Criterios de aceptación**

- Navegar por todas las categorías sin usar el buscador nunca muestra un medicamento bajo fórmula.
- Ninguna ficha de producto contiene texto sobre indicaciones, beneficios o usos.
- El pie de página enlaza a la página de verificación de la Secretaría de Salud del Caquetá.
- Lighthouse móvil ≥ 85 en rendimiento y ≥ 90 en accesibilidad.

---

## M07 · Carrito y checkout · Fase 1

**Propósito:** convertir la intención en pedido aplicando las reglas de dispensación antes de cobrar.

**Requisitos**

- **RF07-01** Carrito persistente por sesión para invitados y por usuario para registrados.
- **RF07-02** Validación de stock disponible al agregar y al confirmar (R06).
- **RF07-03** Bloqueo absoluto de productos de control especial (R01).
- **RF07-04** Si el carrito contiene productos bajo fórmula, el checkout exige una fórmula validada o el inicio del flujo de carga (M10).
- **RF07-05** Selección o creación de dirección de entrega, con detección de la zona de domicilio.
- **RF07-06** Cálculo del valor del domicilio según zona; aviso claro si la dirección está fuera de cobertura.
- **RF07-07** Los productos que requieren cadena de frío se marcan como "solo retiro en tienda" *[S11]* (R10). La droguería tiene nevera pero no procedimiento validado de transporte refrigerado.
- **RF07-08** Opción de retiro en tienda sin costo.
- **RF07-09** Resumen antes de confirmar: ítems, subtotal, domicilio, total y tiempo estimado.
- **RF07-10** Selección de método de pago: contraentrega o pasarela.
- **RF07-11** Aviso de horario de atención; los pedidos fuera de horario se encolan y se avisa al cliente cuándo será atendido.
- **RF07-12** Reserva de stock por 30 minutos al llegar a la pasarela de pago; liberación automática si no se completa.

**Criterios de aceptación**

- Con la dirección fuera de cobertura, el sistema lo dice antes de pedir el pago, no después.
- Un carrito que mezcla venta libre y bajo fórmula genera un pedido en estado `pendiente_validacion`, no `pendiente_pago`.
- Dos usuarios comprando la última unidad al mismo tiempo: solo uno la obtiene, sin stock negativo.

---

## M08 · Pagos · Fase 1

**Propósito:** cobrar sin perder ventas por fricción, en un mercado donde el efectivo aún manda *[S07]*.

**Requisitos**

- **RF08-01** Interfaz `PasarelaDePago` con implementación Wompi (tarjetas, PSE, Nequi, Bancolombia).
- **RF08-02** Pago contraentrega en efectivo, con campo "¿con cuánto paga?" para preparar el cambio.
- **RF08-03** Webhook de confirmación con verificación de firma e idempotencia (un mismo evento no se procesa dos veces).
- **RF08-04** Estados de pago independientes del estado del pedido.
- **RF08-05** Conciliación automática cada hora contra la pasarela; reporte de discrepancias.
- **RF08-06** Registro de recaudo por domiciliario y cierre de caja diario con diferencia calculada.
- **RF08-07** Reembolso registrado (aunque se ejecute manualmente en la pasarela) con motivo y responsable.
- **RF08-08** Implementación falsa de pasarela para el entorno de pruebas.

**Criterios de aceptación**

- Un webhook duplicado no genera dos pagos.
- El cierre de caja del domiciliario cuadra el efectivo esperado contra el contado y deja constancia de la diferencia.
- El sistema funciona completo con contraentrega, sin pasarela configurada.

---

## M09 · Pedidos · Fase 1

**Propósito:** que nadie pierda un pedido y que cada cambio de estado quede registrado.

**Requisitos**

- **RF09-01** Máquina de estados según el doc. 03 §6, con transiciones válidas verificadas en el dominio.
- **RF09-02** Registro inmutable de cada transición con usuario, marca de tiempo y nota.
- **RF09-03** Bandeja de pedidos para el vendedor, con filtros por estado, canal y fecha, y alerta sonora o visual de pedido nuevo.
- **RF09-04** Lista de alistamiento imprimible con ubicación física de cada producto.
- **RF09-05** Descuento de inventario por lote al pasar a `en_alistamiento`, con selección automática FEFO y opción de corregir el lote.
- **RF09-06** Pedido parcial: si falta un ítem, se puede quitar con motivo, recalcular el total y notificar al cliente antes de despachar.
- **RF09-07** Cancelación con motivo, liberación de reserva y ajuste de inventario cuando corresponda.
- **RF09-08** Seguimiento público del pedido por código, sin necesidad de iniciar sesión.
- **RF09-09** Los pedidos de mostrador y de WhatsApp se registran con el mismo modelo, marcando el canal.
- **RF09-10** Un medicamento devuelto no reingresa al inventario vendible: se registra como `devolucion_cliente` y va a baja.

**Criterios de aceptación**

- Ninguna transición inválida es posible, ni siquiera manipulando la petición.
- El histórico de un pedido permite reconstruir exactamente qué pasó, quién lo hizo y cuándo.
- El cliente puede consultar el estado de su pedido con solo el código.

---

## M18 · Administración y configuración · Fase 1

**Requisitos**

- **RF18-01** Datos del establecimiento: razón social, NIT, dirección, concepto sanitario y su vencimiento, enlace de verificación ante la ETS.
- **RF18-02** Horarios de atención por día, incluidos festivos.
- **RF18-03** Parámetros de negocio: tiempo de reserva de stock, umbrales de alerta de vencimiento, pedido mínimo, textos legales.
- **RF18-04** Gestión de usuarios y roles.
- **RF18-05** Editor de las páginas legales (términos, política de datos, política de devoluciones) con versionado — necesario para probar qué versión aceptó cada usuario.
- **RF18-06** Alerta al administrador cuando el concepto sanitario o el registro del director técnico esté por vencer.
- **RF18-07** Consulta de la bitácora de auditoría con filtros.

---

## M10 · Fórmulas médicas · Fase 2 · **El diferenciador**

**Propósito:** que el cliente mande una foto y reciba su cotización lista, con un profesional respondiendo por lo que se dispensa.

**Requisitos — Cliente**

- **RF10-01** Solicitud del consentimiento específico de datos de salud antes de la primera carga; sin él no se sube nada.
- **RF10-02** Carga de una o varias imágenes desde la cámara o la galería, con recorte y ayuda de encuadre.
- **RF10-03** Validación de calidad de imagen (resolución mínima, detección de desenfoque) con opción de repetir antes de enviar.
- **RF10-04** Estado visible para el cliente: recibida → en revisión → cotización lista / requiere atención.
- **RF10-05** Notificación por WhatsApp y correo cuando la cotización esté lista (M14).
- **RF10-06** El cliente puede aceptar la cotización total o parcialmente, y pagar.
- **RF10-07** Historial de fórmulas propias, con opción de solicitar su eliminación.

**Requisitos — Procesamiento**

- **RF10-08** Encolamiento inmediato; el cliente nunca espera bloqueado.
- **RF10-09** Pipeline: normalización de imagen → extracción estructurada con modelo multimodal → respaldo con OCR clásico para fórmulas impresas.
- **RF10-10** Salida estructurada: médico, registro, entidad, fecha de expedición e ítems con medicamento, concentración, forma, cantidad y posología.
- **RF10-11** Emparejamiento de cada ítem contra el catálogo, con estado `exacto`, `probable` o `sin_match` y nivel de confianza.
- **RF10-12** Cálculo automático de vigencia de la fórmula y marca de vencida (R08).
- **RF10-13** Registro del costo de procesamiento por fórmula, para controlar el gasto operativo.
- **RF10-14** Reintento automático ante fallo transitorio; tras 3 intentos, pasa a revisión manual sin perder la fórmula.

**Requisitos — Validación (Director Técnico)**

- **RF10-15** Bandeja de fórmulas pendientes ordenada por antigüedad, con tiempo de espera visible.
- **RF10-16** Pantalla de validación con la **imagen original y la extracción lado a lado**, con zoom.
- **RF10-17** Los ítems con confianza baja o sin coincidencia se resaltan en rojo.
- **RF10-18** El validador puede corregir cualquier campo, cambiar el producto asociado, ajustar la cantidad (nunca por encima de lo prescrito, R07), y aprobar o rechazar ítem por ítem.
- **RF10-19** Rechazo con motivo tipificado (ilegible, vencida, no corresponde, medicamento no disponible) y mensaje al cliente.
- **RF10-20** Solo un usuario con registro sanitario vigente puede aprobar (R09).
- **RF10-21** Toda acción sobre una fórmula queda en `formula_auditoria`, incluyendo qué cambió respecto de lo extraído automáticamente.
- **RF10-22** Alerta al validador sobre interacciones conocidas entre los ítems de la fórmula. **Visible solo para personal profesional, nunca para el cliente.**

**Requisitos — Datos sensibles**

- **RF10-23** Imágenes cifradas en reposo, en disco privado, servidas solo por URL firmada de 5 minutos.
- **RF10-24** Ningún rol distinto de director técnico y administrador accede a las imágenes.
- **RF10-25** Purga automática al cumplirse `purgar_at`, conservando la traza de auditoría sin la imagen ni los datos clínicos.
- **RF10-26** El contenido de las fórmulas nunca aparece en logs.

**Reglas absolutas**

1. Ningún ítem extraído automáticamente llega al cliente sin aprobación humana.
2. El sistema **nunca** interpreta el diagnóstico, ni sugiere tratamientos, ni recomienda medicamentos para un síntoma.
3. La cotización se construye sobre lo aprobado por el validador, no sobre lo extraído por la máquina.

**Criterios de aceptación**

- Con 20 fórmulas reales de prueba, el validador tarda menos tiempo revisando la extracción que transcribiéndola a mano. **Si no se cumple, el módulo no aporta valor y hay que replantearlo.**
- Una fórmula vencida nunca genera cotización.
- Un vendedor sin registro sanitario no puede aprobar, ni por interfaz ni por petición directa.
- Purgada una fórmula, la imagen desaparece del disco y el registro de auditoría permanece.

---

## M11 · Domicilios · Fase 2

**Propósito:** entregar en Florencia urbana con promesas que la operación pueda cumplir.

**Decisión de alcance:** **la versión 1 entrega solo en Florencia urbana.** Los demás municipios del Caquetá se atienden como pedido especial con cotización manual y flete a cargo del cliente, fuera de la promesa de tiempo, y solo si el propietario acepta por escrito la responsabilidad del art. 23 de la Resolución 1896 de 2023.

**Requisitos**

- **RF11-01** Definición de zonas por barrio o polígono, con tarifa, tiempo estimado y pedido mínimo por zona. El mensajero ya cubre casi toda Florencia *[S05]*, así que el mapa se arma sobre cobertura urbana amplia con tarifa escalonada por distancia.
- **RF11-02** Detección de zona a partir de la dirección; si no corresponde a ninguna, se ofrece retiro en tienda.
- **RF11-03** Horario de cobertura por zona (algunas pueden no atenderse de noche).
- **RF11-04** Asignación de pedidos a un domiciliario, manual en la v1.
- **RF11-05** Vista móvil del domiciliario: pedidos asignados, dirección, teléfono, indicaciones, monto a recaudar.
- **RF11-06** Marcar recogido / en ruta / entregado, con nombre y documento de quien recibe.
- **RF11-07** Registro de entrega fallida con motivo e intento; a los 2 intentos, el pedido vuelve y se dispara el proceso de devolución.
- **RF11-08** Recaudo de contraentrega asociado al domiciliario para su cierre de caja.
- **RF11-09** Productos con cadena de frío excluidos del domicilio mientras no exista procedimiento validado *[S11]* (R10).
- **RF11-10** Notificación al cliente en cada cambio: en camino, entregado.

**Criterios de aceptación**

- Una dirección fuera de las zonas definidas nunca genera un pedido con domicilio.
- El cierre del domiciliario cuadra contra lo recaudado.

---

## M12 · Facturación electrónica · Fase 2

**Requisitos**

- **RF12-01** Interfaz `ProveedorFacturacion` con implementación para un proveedor tecnológico habilitado por la DIAN *[S08]*.
- **RF12-02** Emisión automática al pasar el pedido a `entregado` (o al cobrar, en mostrador).
- **RF12-03** Documento equivalente POS electrónico para la venta de mostrador; factura electrónica cuando el cliente la solicite con sus datos fiscales.
- **RF12-04** Almacenamiento de PDF, XML y CUFE asociados al pedido.
- **RF12-05** Envío del documento al cliente por correo y WhatsApp.
- **RF12-06** Reintento ante fallo del proveedor y bandeja de documentos pendientes de emisión.
- **RF12-07** Registro de notas crédito por cancelación o devolución.

**Criterios de aceptación**

- Ningún pedido entregado queda sin documento emitido o marcado explícitamente como pendiente con su causa.
- La caída del proveedor no impide vender: la emisión se encola.

---

## M13 · POS / Mostrador · Fase 2

**Propósito:** que el inventario sea uno solo. **Sin este módulo el catálogo en línea se desactualiza solo.**

**Requisitos**

- **RF13-01** Pantalla de venta rápida con búsqueda por nombre o lector de código de barras. El personal ya usa lector a diario *[S14]*, así que el flujo por defecto es escanear.
- **RF13-02** Venta en menos de 15 segundos para un producto de venta libre.
- **RF13-03** Registro del director técnico que autoriza cuando la venta incluye medicamentos bajo fórmula, con captura de los datos de la fórmula física.
- **RF13-04** Medios de pago: efectivo con cálculo de cambio, datáfono, Nequi, transferencia.
- **RF13-05** Descuento de inventario en tiempo real, compartido con la tienda en línea.
- **RF13-05b** **Concurrencia sobre el stock:** hay 3 equipos vendiendo al mismo tiempo *[S13]*. El descuento de inventario usa bloqueo optimista por lote y transacción; dos cajas no pueden vender la misma última unidad.
- **RF13-06** Cierre de caja por turno, con arqueo y diferencia.
- **RF13-07** Impresión del documento equivalente POS.
- **RF13-08** Modo de contingencia: si se cae internet, la venta se registra localmente y se sincroniza al restablecerse *[S12]*.

**Criterios de aceptación**

- Vender en el mostrador reduce el stock visible en la tienda en línea en menos de 5 segundos.
- Un turno completo cierra con arqueo cuadrado o con la diferencia documentada.

---

## M14 · Notificaciones · Fase 2

**Requisitos**

- **RF14-01** Interfaz `CanalNotificacion` con implementaciones WhatsApp, correo y push.
- **RF14-02** Plantillas versionadas por evento: pedido recibido, fórmula en revisión, cotización lista, pedido en camino, pedido entregado, factura emitida.
- **RF14-03** Envío asíncrono con reintentos y registro de estado.
- **RF14-04** Preferencias de canal por usuario y baja de notificaciones comerciales.
- **RF14-05** Las notificaciones **nunca** incluyen el contenido clínico de una fórmula ni el nombre de medicamentos bajo fórmula en el cuerpo del mensaje: enlazan al detalle protegido en la plataforma.
- **RF14-06** Notificaciones internas al personal: pedido nuevo, fórmula pendiente hace más de X minutos, stock mínimo alcanzado.

**Criterios de aceptación**

- Un mensaje de WhatsApp no revela qué medicamento compró el cliente.
- El personal se entera de una fórmula pendiente sin tener que refrescar la pantalla.

---

## M15 · Reportes y analítica · Fase 3

**Requisitos**

- **RF15-01** Ventas por día, semana y mes, por canal (web, mostrador, WhatsApp).
- **RF15-02** Productos más vendidos y de menor rotación.
- **RF15-03** Margen por producto y por categoría.
- **RF15-04** **Panel de faltantes:** qué buscaron los clientes y no existía o estaba agotado, ordenado por frecuencia. Es información de compra que hoy nadie tiene.
- **RF15-05** Valor del inventario y valor en riesgo por vencimiento.
- **RF15-06** Tiempo promedio de validación de fórmulas y de entrega.
- **RF15-07** Tasa de conversión: visitas → carritos → pedidos.
- **RF15-08** Exportación a Excel de todo reporte.

**Criterios de aceptación**

- El panel de faltantes se puede leer en 30 segundos y sugiere una lista de compra.

---

## M16 · Control especial · Fase 2 *(confirmado: la droguería sí los maneja, S09)*

**Propósito:** cumplir la Resolución 1478 de 2006 **fuera** de la tienda en línea.

**Requisitos**

- **RF16-01** Estos productos nunca se publican ni son visibles en el canal web (R01), en ninguna circunstancia.
- **RF16-02** Módulo exclusivo de mostrador, accesible solo para director técnico y administrador.
- **RF16-03** Registro de dispensación con datos del paciente, del médico, número de fórmula y retención del original.
- **RF16-04** Libro de control con saldos, ajustado al formato exigido por el Fondo Nacional de Estupefacientes *[S09]*.
- **RF16-05** Generación de los informes periódicos requeridos.
- **RF16-06** Auditoría reforzada: toda consulta a este módulo queda registrada, no solo las modificaciones.

---

## M17 · Adherencia y recompra · Fase 3

**Propósito:** convertir una venta única en una relación. Es la funcionalidad con mayor impacto en ingresos a mediano plazo.

**Requisitos**

- **RF17-01** A partir de la posología aprobada en una fórmula, calcular la fecha estimada de fin del tratamiento.
- **RF17-02** Recordatorio configurable (por defecto, al 80% del tratamiento) por WhatsApp: "tu tratamiento está por terminar, ¿te lo enviamos?".
- **RF17-03** Recompra en un clic desde el recordatorio, respetando la exigencia de fórmula vigente para medicamentos bajo prescripción.
- **RF17-04** Programa de crónicos: entrega mensual programada con recordatorio y precio preferencial.
- **RF17-05** El cliente puede desactivar los recordatorios en cualquier momento.
- **RF17-06** Los recordatorios **no** mencionan el medicamento ni la condición en el mensaje; enlazan a la plataforma.
- **RF17-07** Reporte de adherencia para el negocio: cuántos clientes recompran y en qué proporción.

**Criterios de aceptación**

- Un cliente que compró 30 tabletas con posología de 1 diaria recibe el recordatorio al día 24, no antes ni después.
- El mensaje no revela información de salud a quien vea la pantalla del celular.

---

## Trazabilidad de las reglas normativas

| Regla | Módulos donde se aplica |
|---|---|
| R01 · Control especial fuera del canal web | M04, M06, M07, M16 |
| R02 · Bajo fórmula requiere fórmula validada | M07, M09, M10 |
| R03 · Bajo fórmula solo por búsqueda activa | M06 |
| R04 · Campos permitidos en la ficha | M06 |
| R05 · Precio máximo regulado | M04 |
| R06 · Stock disponible | M04, M07 |
| R07 · Cantidad ≤ prescrita | M10 |
| R08 · Fórmula vigente | M10 |
| R09 · Solo personal sanitario valida | M02, M10 |
| R10 · Cadena de frío | M07, M11 |
| R11 · Datos del establecimiento y enlace ETS | M06, M18 |
| R12 · FEFO y lotes vencidos | M04, M09 |

---

## Definición de "terminado" para cualquier módulo

Un módulo se considera terminado cuando:

1. Todos sus requisitos funcionales están implementados.
2. Sus criterios de aceptación se cumplen y están verificados.
3. Las reglas del motor de dispensación que le corresponden tienen prueba unitaria en verde.
4. Los permisos están definidos y probados por rol.
5. Las acciones sensibles quedan en la auditoría.
6. Funciona en un celular real, no solo en el navegador de escritorio redimensionado.
