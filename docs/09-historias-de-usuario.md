# Centrodrogas — Historias de usuario

**Documento:** 09 · **Versión:** 1.1 · **Fecha:** 22 de noviembre de 2026 · *v1.1: sprint 3, M05 carga masiva*
**Depende de:** 01 §13 (riesgos) · 03 (modelo de datos y pendientes) · 04 (requisitos) · 07 (deuda técnica)
**Se actualiza:** al abrir cada sprint, con las historias de los módulos que tocan (skill `engineering:documentation`).

Cada historia dice **quién** la usa, **qué** hace y **para qué**; enlaza los requisitos del doc 04 (`RFxx-nn`), las reglas del motor (`Rnn`) y la deuda del doc 07 (`#n`). Los criterios de aceptación están escritos para convertirse en pruebas: cada uno es un *Dado / Cuando / Entonces*, y cada uno debe verse fallar antes de darlo por cumplido (CLAUDE.md, «Pruebas»).

**Roles** (doc 04, RF02-01): *regente* es el director técnico, con registro sanitario vigente; *administrador*; *vendedor*. En Centrodrogas, propietario, administrador y regente son la misma persona, pero el sistema los trata por separado, porque lo que decide el regente es una decisión sanitaria.

**Tamaño:** S, hasta un día; M, dos a tres días; L, una semana.

---

## Sprint 2 · M03 catálogo maestro + M04 productos e inventario

### Lo que cambió al abrir el sprint

El conjunto de datos abiertos del INVIMA («Código Único de Medicamentos Vigentes») **no trae condición de venta, control especial, cadena de frío, código de barras ni precio máximo** (doc 01 §13.2). Tres consecuencias atraviesan las historias:

1. **Nada del maestro entra en venta libre por omisión.** Entra como `bajo_formula` y *por clasificar*; el regente decide (decisión del propietario, 13 de noviembre de 2026).
2. **El código de barras se aprende** al recibir la primera caja, no se importa.
3. **El precio máximo regulado lo captura el regente** para lo que la droguería vende.

### Orden propuesto

Primero lo que habilita (la bitácora va antes de cualquier pantalla que cambie precios o inventario), después el maestro, y al final el inventario, que se apoya en los dos.

| Orden | Historia | Tamaño |
|---|---|---|
| 1 | HU-00 · Rastro de quién hizo qué | M |
| 1b | HU-00b · El personal inicia sesión en el panel *(agregada)* | M |
| 2 | HU-03.1 · Importar el maestro del INVIMA | L |
| 3 | HU-03.2 · Clasificar un medicamento | M |
| 4 | HU-03.3 · Buscar en el maestro | M |
| 5 | HU-04.1 · Activar un medicamento desde el maestro | M |
| 6 | HU-04.2 · Crear un producto no farmacéutico | S |
| 7a | HU-04.3a · Proveedores, y cuáles están autorizados *(nueva, 16 de noviembre de 2026)* | M |
| 7 | HU-04.3 · Recibir mercancía (recepción técnica) | L |
| 8 | HU-03.4 · Reconocer una caja por su código de barras | M |
| 9 | HU-04.4 · Cambiar el precio | S |
| 10 | HU-04.5 · Publicar un producto | S |
| 11 | HU-04.6 · Ajustar el inventario | M |
| 12 | HU-04.7 · Vencimientos: alertas, retiro y baja | L |
| 13 | HU-04.8 · Stock mínimo | S |
| 14 | HU-04.9 · Retirar un producto del catálogo | S |
| 15 | HU-03.5 · Actualizar el maestro cada mes | M |
| 16 | HU-03.6 · Crear una referencia que no está en el maestro | S |

Si el sprint no alcanza, se cortan desde abajo: **HU-03.5 y HU-03.6 pueden pasar al sprint 3** sin riesgo, porque el maestro recién importado está al día y la carga masiva (M05) es donde más aparecen referencias que faltan.

---

### HU-00 · Rastro de quién hizo qué

**Como** propietario, **quiero** que cada cambio sensible deje un registro que nadie pueda editar ni borrar, **para** responder ante una visita de la Secretaría de Salud o aclarar un faltante sabiendo quién hizo qué, cuándo y desde dónde.

**Traza:** RF02-05 · regla 8 y 15 del CLAUDE.md · doc 07 #4 y #8 · riesgo S2-6 · doc 03 §6.5 pendiente 10.

**Criterios de aceptación**

1. **Dado** un cambio de precio, una clasificación, un bloqueo de lote o un ajuste de inventario, **cuando** se guarda, **entonces** queda una fila en `auditoria` con usuario, acción, entidad, valor anterior, valor nuevo, IP y `correlation_id`.
2. **Dado** un registro de `auditoria`, **cuando** algo intenta modificarlo o borrarlo, **entonces** la base lo rechaza (trigger), igual que en `movimientos_inventario`.
3. **Dada** una petición HTTP, **cuando** genera movimientos de inventario y registros de auditoría, **entonces** todos comparten el mismo `correlation_id`, que también aparece en los logs y viaja a los jobs que esa petición despacha.
4. **Dado** un lote ya bloqueado, **cuando** llega una segunda alerta sanitaria sobre él, **entonces** también queda en la bitácora (hoy solo se guarda el primer motivo).
5. **Dado** un cambio que se revierte (la transacción falla), **entonces** no queda auditoría de algo que no ocurrió.

**Notas:** la auditoría **nunca** guarda el contenido de una fórmula ni el número de documento en claro (CLAUDE.md, «Seguridad»). Sin esta historia no se construye ninguna pantalla de M04.

---

### HU-00b · El personal inicia sesión en el panel

*Agregada al empezar HU-03.2: la primera pantalla del panel necesitaba un ingreso que ninguna historia cubría.*

**Como** vendedor, regente o administrador, **quiero** entrar al panel con mi correo y mi contraseña, **para** hacer mi trabajo sin que nadie más pueda hacerlo en mi nombre.

**Traza:** RF01-03, RF01-04, RF01-08, RF01-10 · ADR-13 · doc 07 #9 · ADR-04 (tenancy que falla cerrada).

**Criterios de aceptación**

1. **Dado** personal activo de la droguería, **cuando** entra con su correo y su contraseña, **entonces** llega al panel con la sesión regenerada.
2. **Dados** una contraseña equivocada, un correo que no existe, una cuenta de cliente, una cuenta desactivada o personal de otra droguería, **entonces** no entra, y el mensaje es el mismo en todos los casos.
3. **Dado** el sexto intento fallido en un minuto con el mismo correo e IP, **entonces** tiene que esperar.
4. **Dado** quien puede gestionar usuarios, editar precios o validar fórmulas (administrador, regente), **entonces** no usa el panel sin la verificación en dos pasos confirmada: solo llega a la pantalla donde se configura. Activarla o desactivarla queda en la bitácora.
5. **Dado** que alguien pide el enlace para cambiar la contraseña, **entonces** la respuesta es la misma exista o no el correo; el enlace sirve una vez y vence en 60 minutos; la contraseña nueva tiene al menos 12 caracteres.
6. **Dado** un sitio sin droguería activa, o con más de una, **entonces** falla cerrado en vez de adivinar.

---

### HU-03.1 · Importar el maestro del INVIMA

**Como** administrador, **quiero** cargar el listado público de medicamentos vigentes del INVIMA, **para** que nadie en la droguería tenga que digitar un medicamento desde cero.

**Traza:** RF03-01, RF03-02, RF03-03 · R01, R02, R03, R10 · riesgos S2-1 y S2-3 · doc 03 §6.4 pendiente 13.

**Criterios de aceptación**

1. **Dado** el CSV del INVIMA, **cuando** se importa, **entonces** corre en una cola, por bloques, sin bloquear la interfaz, y muestra el avance.
2. **Dado** un registro nuevo, **cuando** entra al maestro, **entonces** queda con `condicion_venta = bajo_formula` y marcado *por clasificar*. **Nunca** queda en `venta_libre` sin que lo decida el regente.
3. **Dado** un registro nuevo, **cuando** entra, **entonces** queda con `requiere_cadena_frio = true` y *por clasificar*: mientras no se clasifique, solo se retira en tienda (R10).
4. **Dado** un CUM que el archivo trae en varias filas (una por principio activo, en las combinaciones), **cuando** se importa, **entonces** queda **una** referencia con todos sus principios activos.
5. **Dado** el mismo archivo importado dos veces, **entonces** el maestro queda idéntico: la importación es idempotente por CUM.
6. **Dado** un registro con CUM vacío o un campo obligatorio ausente, **entonces** se salta y queda en el reporte de errores, sin detener el resto.
7. **Dado** un registro que la importación crea, **entonces** `codigo_atc` se guarda pero nunca se expone fuera del panel interno (R04).

**Notas:** antes de escribir el importador se descarga el CSV real y se mide: filas por CUM, valores de `estadocum` y `estadoregistro`, nulos por columna. El diseño sale de esos números, no de los nombres de las columnas. El maestro **siempre** se carga por la aplicación, nunca con `LOAD DATA` (pendiente 13).

---

### HU-03.2 · Clasificar un medicamento

**Como** regente, **quiero** decidir la condición de venta, la cadena de frío y el precio máximo de un medicamento del maestro, **para** que la tienda lo muestre y lo venda según la norma, y no según una suposición del sistema.

**Traza:** RF03-02, RF03-03 · R01, R02, R03, R05, R10 · riesgos S2-1, S2-5 y S2-7.

**Criterios de aceptación**

1. **Dado** un usuario sin el permiso `maestro.clasificar` (solo el regente lo tiene, con registro vigente, como `formulas.validar`), **cuando** intenta clasificar, **entonces** recibe 403 y el intento queda en auditoría.
2. **Dado** un medicamento *por clasificar*, **cuando** el regente elige la condición de venta y la cadena de frío, **entonces** deja de estar *por clasificar*, y la clasificación queda en auditoría con quién y cuándo.
3. **Dado** un principio activo que figura en el listado de control especial (Resolución 1478 de 2006), **cuando** el regente intenta marcarlo como `venta_libre` o `bajo_formula`, **entonces** el sistema lo advierte y exige confirmación explícita con motivo. *(Decisión del propietario: el listado lo mantiene el regente en el panel, porque el INVIMA no marca el control especial y el listado oficial no está en datos abiertos.)*
4. **Dada** la cola *por clasificar*, **entonces** muestra primero los medicamentos que la droguería ya activó, y no obliga a revisar todo el maestro.
5. **Dado** un precio máximo regulado, **cuando** el regente lo captura, **entonces** R05 lo aplica desde ese momento a todo precio que se guarde.

**Notas:** el grupo ATC puede ayudar a ordenar la cola, pero **no** sugiere una clasificación (decisión del propietario). Mientras la asesoría legal no defina la unidad del precio máximo (doc 07, deuda bloqueada), se captura por la presentación comercial que vende la droguería.

---

### HU-03.3 · Buscar en el maestro

**Como** vendedor o administrador, **quiero** encontrar un medicamento escribiendo su nombre comercial, su principio activo o su CUM, aunque lo escriba con errores, **para** activarlo o recibirlo sin perder tiempo.

**Traza:** RF03-05 · riesgo S2-3.

**Criterios de aceptación**

1. **Dado** el maestro completo importado, **cuando** busco «acetaminofen 500» (sin tilde), **entonces** aparecen las presentaciones de acetaminofén 500 mg en menos de 300 ms, medido con los datos reales.
2. **Dado** un error de digitación de una letra («losartn»), **entonces** el resultado esperado está entre los primeros cinco.
3. **Dado** un CUM exacto, **entonces** el único resultado es esa referencia.
4. **Dado** un término que es un síntoma («dolor de cabeza»), **entonces** la búsqueda **no** usa el grupo ATC ni ninguna indicación para resolverlo: busca productos, no síntomas.

---

### HU-03.4 · Reconocer una caja por su código de barras

**Como** vendedor, **quiero** que el sistema reconozca un producto al pasar el lector láser por la caja, **para** recibir y vender sin escribir.

**Traza:** RF03-04 · doc 07 #11 · riesgo S2-2 · doc 03 §6.4 pendiente 3.

**Criterios de aceptación**

1. **Dado** un EAN que el sistema no conoce, **cuando** se escanea en la recepción, **entonces** pide elegir el producto y deja asociado el código, con quién lo asoció.
2. **Dado** un EAN ya asociado, **cuando** se escanea, **entonces** identifica el producto sin preguntar.
3. **Dado** un producto no farmacéutico (pañales), **entonces** también se le puede asociar un EAN: `codigos_barras` apunta al maestro **o** al producto, nunca a los dos ni a ninguno.
4. **Dado** un EAN ya asociado a otro producto, **cuando** se intenta asociar de nuevo, **entonces** el sistema lo rechaza y muestra a cuál pertenece.
5. **Dado** un lector que envía el código como teclado seguido de Enter, **entonces** el campo de búsqueda lo recibe sin pasos adicionales.

6. **Dado** un código mal asociado, **entonces** el regente o el administrador lo quitan, y queda en la bitácora. *(Decisión del propietario, 16 de noviembre de 2026: asocia quien recibe.)*

**Notas:** reemplaza el criterio del doc 04 «escanear un EAN-13 de una caja real identifica la referencia correcta», que no se puede cumplir con datos públicos. El nuevo: *la segunda vez* que se escanea una caja, la identifica.

---

### HU-03.5 · Actualizar el maestro cada mes

**Como** administrador, **quiero** volver a importar el listado del INVIMA cuando se publique, **para** que el maestro refleje registros nuevos, vencidos o cancelados, sin perder lo que la droguería ya configuró.

**Traza:** RF03-06 · riesgo S2-4 · doc 03 §6.4 pendiente 5.

**Criterios de aceptación**

1. **Dada** una referencia ya clasificada por el regente, **cuando** se reimporta, **entonces** su condición de venta, cadena de frío y precio máximo **no** cambian.
2. **Dado** un producto activo con precio y lotes, **cuando** se reimporta, **entonces** precio, stock y lotes quedan iguales.
3. **Dada** una referencia cuyo `estado_registro` cambia, **cuando** se reimporta, **entonces** el cambio queda en auditoría y el regente recibe un aviso en el panel con los productos activos afectados.
4. **Dada** una referencia que desaparece del listado de vigentes, **entonces** no se borra: se marca su estado.

**Notas:** si un registro vencido o cancelado puede venderse sigue esperando la asesoría legal; esta historia solo garantiza que el regente se entere.

---

### HU-03.6 · Crear una referencia que no está en el maestro

**Como** regente, **quiero** crear un medicamento que todavía no está en el listado del INVIMA, **para** poder recibirlo y venderlo mientras aparece.

**Traza:** RF03-07 · doc 03 §6.4 pendientes 2 y 10.

**Criterios de aceptación**

1. **Dada** una referencia local, **entonces** lleva `origen = local` y `drogueria_id`, y solo la ve la droguería que la creó.
2. **Dada** una referencia local, **entonces** exige registro sanitario y clasificación al crearse: no pasa por la cola *por clasificar*.
3. **Dado** que la referencia aparece después en el maestro con el mismo CUM, **cuando** se reimporta, **entonces** se propone fusionarla y el regente confirma.

---

### HU-04.1 · Activar un medicamento desde el maestro

**Como** administrador, **quiero** activar un medicamento del maestro digitando solo precio y categoría, **para** venderlo sin llenar formularios largos.

**Traza:** RF04-01 · R04, R05 · doc 03 §6.4 pendiente 1.

**Criterios de aceptación**

1. **Dado** un medicamento del maestro, **cuando** lo activo con su precio, **entonces** queda un producto de mi droguería enlazado al maestro, con `created_by`, en la categoría «Medicamentos», oculta, que crea el sistema. *(Decisión del propietario, 13 de noviembre de 2026: no se elige categoría, y solo el administrador activa.)*
2. **Dado** un precio mayor que el precio máximo regulado, **entonces** se rechaza con un mensaje que dice el máximo (R05).
3. **Dado** un medicamento activado, **entonces** nombre, principio activo, concentración, forma y presentación se leen del maestro; no hay texto libre que pueda decir para qué sirve (R04).
4. **Dado** un medicamento *por clasificar*, **entonces** se puede activar y recibir, pero **no se publica ni se vende** hasta que el regente lo clasifique: el motor lo niega con `SIN_CLASIFICAR` (decisión del propietario, 13 de noviembre de 2026; puede ser de control especial y el INVIMA no lo dice).
5. **Dado** un medicamento ya activo en mi droguería, **cuando** intento activarlo otra vez, **entonces** el sistema me lleva al existente. *(Cumplido a medias en HU-04.1: la búsqueda lo marca «Ya activo» y la activación lo rechaza; llevar al producto espera a que exista su página, en HU-04.4. Doc 03 §6.4, pendientes de HU-04.1.)*

---

### HU-04.2 · Crear un producto no farmacéutico

**Como** administrador, **quiero** crear pañales, aseo, cosméticos o bebidas con su propio formulario, **para** armar la parte de la tienda que sí se puede exhibir.

**Traza:** RF04-02 · doc 03 §6.4 pendiente 2 · doc 07 #14.

**Criterios de aceptación**

1. **Dado** el formulario de no farmacéuticos, **entonces** no permite enlazar un maestro: un medicamento solo entra por HU-04.1 o HU-03.6.
2. **Dado** un producto borrado con el slug «panales-etapa-3», **cuando** creo otro con el mismo nombre, **entonces** se crea sin chocar (doc 07 #14).
3. **Dado** un producto creado, **entonces** `created_by` es obligatorio.
4. **Dado** un nombre que se parece a medicamentos del maestro, **cuando** intento crearlo, **entonces** el sistema me muestra esos medicamentos y solo lo crea si confirmo que no es un medicamento; la confirmación queda en la bitácora. *(Decisión del propietario, 13 de noviembre de 2026.)*
5. **Dado** que el formulario pide categoría, **entonces** ofrece las categorías iniciales que siembra el sistema (Pañales, Cuidado del bebé, Aseo personal, Cosméticos, Bebidas, Dispositivos médicos), nunca «Medicamentos». *(Decisión del propietario, 13 de noviembre de 2026. La foto queda para otro paso.)*

---

### HU-04.3a · Proveedores, y cuáles están autorizados

**Como** administrador, **quiero** registrar a mis proveedores; **como** regente, **quiero** marcar cuáles verifiqué que están autorizados, **para** que la recepción solo acepte mercancía de un proveedor autorizado (Res. 1403 de 2007).

**Traza:** RF04-03 · doc 03 §6.5 pendiente 9 · HU-04.3. *Nueva: la recepción necesita elegir un proveedor y no había dónde crearlo (decisión del propietario, 16 de noviembre de 2026).*

**Criterios de aceptación**

1. **Dado** el administrador, **cuando** crea o edita un proveedor, **entonces** el NIT se valida con su dígito de verificación y no se repite en la droguería.
2. **Dado** el regente con registro vigente, **cuando** autoriza un proveedor, **entonces** escribe el soporte que verificó (por ejemplo, el concepto sanitario) y, si lo tiene, hasta cuándo vale; queda firmado por él en la bitácora. El administrador no autoriza, aunque sea la misma persona.
3. **Dado** un proveedor autorizado, **cuando** el administrador le cambia el nombre o el NIT, **entonces** la autorización se cae: lo verificado era otro.
4. **Dado** un proveedor con la autorización vencida, revocada o inactivo, **entonces** la recepción no lo ofrece. Reactivarlo no le devuelve la autorización: el regente lo verifica otra vez (decisión del propietario, 16 de noviembre de 2026).
5. **Dados** el nombre, teléfono y correo de la persona de contacto, **entonces** son opcionales, se pueden borrar y nunca entran a la bitácora (Ley 1581: la bitácora es inmutable).
6. **Dadas** dos personas que editan el mismo proveedor a la vez, **entonces** la segunda recibe un aviso de conflicto (`version`).

---

### HU-04.3 · Recibir mercancía (recepción técnica)

**Como** vendedor o regente, **quiero** registrar la llegada de un pedido del proveedor, lote por lote, **para** que el inventario sea real y quede constancia de que se revisó lo que exige la norma.

**Traza:** RF04-03 · R12 · doc 07 #7 y #13 · doc 03 §6.5 pendiente 9 · Res. 1403 de 2007.

**Criterios de aceptación**

1. **Dado** un medicamento con menos de 30 días de vida útil, **cuando** intento recibirlo, **entonces** se rechaza y queda constancia del rechazo con motivo (ya lo impide `LotesVendibles::alcanza`; falta la constancia).
2. **Dado** un producto con cadena de frío, **entonces** la recepción exige la temperatura de llegada, y fuera de rango (2 a 8 °C) se rechaza.
3. **Dada** una recepción, **entonces** registra estado del empaque, registro INVIMA vigente al recibir y proveedor, además de lote, vencimiento, cantidad, costo y factura.
4. **Dado** un vencimiento impreso solo con mes y año, **entonces** se toma el último día de ese mes.
5. **Dado** quién recibe, **entonces** debe ser personal de la droguería actual con el permiso `inventario.registrar_entrada`, validado por un contrato de Identidad (doc 07 #13). Lo tienen el vendedor, el regente y el administrador.
6. **Dado** un lote con el empaque averiado, **entonces** no entra al inventario: queda rechazado en el acta de recepción, con su motivo, para devolverlo al proveedor.
7. **Dado** un medicamento cuyo registro INVIMA ya no está vigente (estado distinto de «Vigente» o fecha de vencimiento del registro pasada), **entonces** se rechaza con constancia.
8. **Dado** un proveedor que no está autorizado (HU-04.3a), **entonces** no se le recibe.

9. **Dado** un medicamento por clasificar o de control especial, **entonces** no se recibe por esta pantalla: el primero, hasta que el regente lo clasifique; el segundo, hasta que exista M16.
10. **Dada** un acta registrada, **entonces** se puede volver a consultar después, con lo que entró y lo rechazado.

*Decisiones del propietario (16 de noviembre de 2026): criterios 5 a 10, y la pantalla de proveedores antes (HU-04.3a).*

---

### HU-04.4 · Cambiar el precio

**Como** administrador, **quiero** cambiar el precio de un producto, **para** ajustarlo a la competencia o a un nuevo costo.

**Traza:** RF04-10, RF04-12 · R05 · regla 9 del CLAUDE.md (bloqueo optimista).

**Criterios de aceptación**

1. **Dado** un precio mayor que el máximo regulado, **entonces** se rechaza (R05).
2. **Dado** un cambio de precio, **entonces** queda en auditoría con precio anterior, nuevo, usuario y fecha: el histórico de RF04-12 **es** la auditoría, no otra tabla.
3. **Dadas** dos personas que editan el mismo producto a la vez, **cuando** la segunda guarda, **entonces** recibe un aviso de conflicto en lugar de pisar el cambio (`version`).
4. **Dado** un medicamento, **cuando** se intenta poner `precio_anterior`, **entonces** el motor lo rechaza (promoción, R03; doc 03 §6.4 pendiente 8).
5. **Dado** un producto, **entonces** tiene su ficha en el panel, con el histórico de precios; un medicamento ya activo lleva a ella desde la activación (HU-04.1, criterio 5).

---

### HU-04.5 · Publicar un producto

**Como** administrador, **quiero** marcar un producto como publicado, **para** que aparezca en la tienda cuando exista.

**Traza:** RF04-11 · R01, R03.

**Criterios de aceptación**

1. **Dado** un medicamento de control especial, **cuando** intento publicarlo, **entonces** falla con un mensaje claro y el intento queda en auditoría (R01). La regla la aplica el motor, no la vista.
2. **Dado** un medicamento bajo fórmula o de venta libre, **cuando** lo publico, **entonces** queda publicado, pero solo aparece al buscarlo: nunca en portada, categorías ni destacados (R03).
3. **Dado** un no farmacéutico, **entonces** se publica y se puede destacar.

---

### HU-04.6 · Ajustar el inventario

**Como** regente o administrador, **quiero** corregir la cantidad de un lote cuando el conteo físico no coincide, **para** que el sistema diga la verdad sobre lo que hay.

**Traza:** RF04-05, RF04-06 · doc 03 §6.5 pendiente 3.

**Criterios de aceptación**

1. **Dado** un ajuste, **entonces** exige motivo y deja un movimiento `ajuste_positivo` o `ajuste_negativo` con usuario, saldo anterior y nuevo.
2. **Dado** un ajuste negativo mayor que la cantidad del lote, **entonces** se rechaza: el stock nunca queda negativo.
3. **Dado** un producto de control especial, **entonces** solo el regente puede ajustarlo.
4. **Dado** un ajuste concurrente con una venta del mostrador, **entonces** los dos se aplican sin perder unidades (`lockForUpdate`).

---

### HU-04.7 · Vencimientos: alertas, retiro y baja

**Como** regente, **quiero** ver con tiempo lo que va a dejar de venderse, y darle de baja con su acta cuando venza, **para** devolverlo al proveedor a tiempo o, si no, sacarlo del inventario como exige la norma.

**Traza:** RF04-07, RF04-08 · R12 · doc 07 #5 · doc 03 §6.5 pendientes 5 y 15.

**Criterios de aceptación**

1. **Dado** un medicamento, **entonces** las alertas de 90, 60 y 30 días se cuentan **desde el corte de vida útil** (vencimiento menos 30 días), no desde el vencimiento.
2. **Dado** un lote que ya salió de la venta por vida útil, **entonces** aparece en el listado «no vendibles», con su valor, para devolución o baja.
3. **Dada** una baja por vencimiento, **entonces** deja un movimiento `baja_vencimiento` con el acta de disposición final como documento.
4. **Dado** el tablero, **entonces** muestra lo que vence en los próximos 30 días ordenado por valor en riesgo (criterio de M04).
5. **Dado** el mostrador, **cuando** un producto tiene unidades pero ninguna vendible, **entonces** el mensaje dice «unidades vencidas o por vencer», no «no hay unidades».

---

### HU-04.8 · Stock mínimo

**Como** administrador, **quiero** fijar un mínimo por producto y ver cuáles están por debajo, **para** pedir antes de quedarme sin existencias.

**Traza:** RF04-09 · ADR-11 (`existencias`).

**Criterios de aceptación**

1. **Dado** un mínimo de 10 y 8 unidades **vendibles**, **entonces** el producto aparece en el listado de bajo mínimo. Cuenta lo vendible, no lo que está vencido o bloqueado.
2. **Dado** un producto sin mínimo, **entonces** no genera alerta.

**Notas:** con esta historia nace la tabla `existencias` (doc 03, ADR-11).

---

### HU-04.9 · Retirar un producto del catálogo

**Como** administrador, **quiero** borrar un producto que ya no vendo, **para** que no aparezca en la tienda ni en el mostrador.

**Traza:** doc 07 #6 · doc 03 §6.5 pendiente 17.

**Criterios de aceptación**

1. **Dado** un producto borrado, **entonces** sus lotes salen de la venta (`LotesVendibles` lo excluye), también en el mostrador.
2. **Dado** un producto borrado con unidades, **entonces** aparece en el listado de devolución o baja.
3. **Dado** un producto borrado, **entonces** su historia (movimientos, auditoría) sigue intacta.

---

## Lo que queda fuera del sprint 2

| Qué | Dónde va | Por qué |
|---|---|---|
| Importación desde Excel del proveedor, alta con la cámara del celular, foto de factura | M05, sprint 3 | Es carga masiva; se apoya en HU-03.3 y HU-03.4 |
| Fotos de producto | M06, sprint 4 | Exige subida de archivos (skill de seguridad antes) y solo la cara principal del empaque (R04); fotos propias, no de internet (riesgo S2-8) |
| Registro diario de temperatura y humedad del área y la nevera | Sprint 3, con el regente | Es Res. 1403 de 2007, pero no depende de M03 ni de M04 (doc 03 §6.5 pendiente 2) |
| Saber a quién se vendió un lote retirado | Sprint 5 | Necesita pedidos y ventas del mostrador |
| Qué estados del registro INVIMA permiten vender | Asesoría legal | Deuda bloqueada (doc 07) |

## Decisiones del propietario al aprobar (13 de noviembre de 2026)

1. **Condición de venta:** todo registro del maestro entra como `bajo_formula` y *por clasificar*; solo el regente lo pasa a `venta_libre`; control especial se cruza con el listado del FNE y lo confirma el regente.
2. **Cadena de frío:** entra como `true` (solo retiro en tienda) y *por clasificar*. Es el lado seguro de R10: lo peor que pasa es que algo que no necesita nevera no salga a domicilio hasta que el regente lo revise.
3. **Permiso nuevo `maestro.clasificar`**, solo para el regente con registro vigente. Igual que `formulas.validar`, el administrador no lo tiene aunque sea la misma persona: la clasificación queda firmada por el regente.
4. **Historias aprobadas en el orden propuesto**, empezando por HU-00.

Decisiones tomadas durante HU-03.1 (13 de noviembre de 2026), con el archivo real a la vista:

- Se importa solo lo activo, sin muestras médicas y sin lo de uso institucional o de venta prohibida.
- El laboratorio que se muestra es el titular sin la razón social.
- El archivo se descarga solo de datos.gov.co (o se pasa uno local).
- **Lo que está por clasificar no se vende ni se publica**: entre lo que llega hay medicamentos de control especial que el INVIMA no marca.

---

## Sprint 3 · M05 carga masiva

### Lo que cambió al abrir el sprint

Decisiones del propietario (22 de noviembre de 2026):
- **Alcance:** importar listas en Excel o CSV y dar de alta con la cámara del celular. Leer fotos con IA (la factura del proveedor, RF05-08, y la caja sin código, RF05-07) queda para M10, que necesita el mismo servicio, y se mide antes el costo.
- **Formato genérico:** todavía no hay listas reales de proveedores. El importador sirve para cualquier Excel o CSV con mapeo de columnas, y se prueba con listas reales cuando lleguen (riesgo S3-5).

Al leer el doc 04 con lo construido en el sprint 2 aparecen dos restricciones que atraviesan las historias:

1. **Ningún medicamento entra por una fila suelta.** Lo no farmacéutico se exhibe. Un medicamento que la importación creara como no farmacéutico llegaría a la portada (R03) con una ficha que no respeta R04 (riesgo S3-1). Un medicamento solo entra emparejado con el maestro, por CUM o por un código de barras ya aprendido. Lo que no empareja y se parece a un medicamento va a revisión, como en HU-04.2.
2. **La importación no crea inventario.** Las existencias entran por la recepción técnica, con acta (HU-04.3, Res. 1403 de 2007). RF05-06 pide «stock, lote y vencimiento» al dar de alta con el celular. Eso se resuelve con un **inventario inicial** con acta, para lo que ya está en los estantes el día que arranca el sistema (riesgo S3-3). Las compras siguientes entran por la recepción.

### Orden propuesto

| Orden | Historia | Tamaño |
|---|---|---|
| 0 | Deuda de arranque: monitoreo (#21) | S |
| 1 | HU-05.1 · Subir una lista y ver cómo quedaría | M |
| 2 | HU-05.2 · Qué hace cada fila: emparejar, crear, actualizar o revisar | L |
| 3 | HU-05.3 · Importar en segundo plano, con reporte de errores ✅ | M |
| 4 | HU-05.4 · Deshacer una importación en las 24 horas siguientes ✅ | M |
| 5 | HU-05.5 · Recordar el mapeo de cada proveedor ✅ | S |
| 6 | HU-05.6 · Dar de alta con la cámara del celular | L |
| 7 | HU-05.7 · Inventario inicial, lote por lote ✅ | L |
| 8 | Deuda: actualizaciones menores (#15) | S |

Si el sprint no alcanza, se corta desde abajo: **HU-05.7 puede pasar al sprint 4**, siempre que el inventario real se cargue antes de abrir la tienda. HU-05.5 es la más barata de aplazar.

---

### Deuda de arranque · Monitoreo (#21) ✅

*Hecha el 22 de noviembre de 2026: dos monitores en UptimeRobot (`/up` y `/login`, porque `/login` también prueba la base) y Healthchecks.io para la copia diaria (doc 11 §5.1). El aviso de falla del script se probó con una mutación.*

**Como** desarrollador, **quiero** enterarme cuando el sitio deja de responder o la copia diaria no llega, **para** no descubrirlo cuando un cliente se queje.

**Traza:** doc 07 #21 · doc 11 §7 #5. *Decisión del propietario (22 de noviembre de 2026): servicios externos gratuitos, sin instalar nada en el VPS.*

**Criterios de aceptación**

1. **Dado** que `/up` no responde dos veces seguidas, **entonces** llega un correo (UptimeRobot, cada 5 minutos).
2. **Dado** que la copia de la base no termina en `OK` antes de las 4:00 a. m., **entonces** llega un correo (Healthchecks.io). El script de copia avisa al empezar, al terminar y al fallar.
3. **Dado** el doc 11, **entonces** dice dónde están los monitores y quién recibe los avisos.

---

### HU-05.1 · Subir una lista y ver cómo quedaría ✅

*Hecha el 23 de noviembre de 2026 (doc 03 §6.4). La revisión con contexto limpio encontró nueve fallas, corregidas antes del commit. El criterio 3 queda a medias: la vista previa muestra los valores y los errores de cada fila, y «lo que haría» (crear, activar, actualizar o revisar) llega con HU-05.2.*

**Como** administrador, **quiero** subir un Excel o CSV, decir qué columna es qué y ver las primeras filas antes de confirmar, **para** cargar productos sin escribirlos uno por uno y sin sorpresas.

**Traza:** RF05-01, RF05-02 · riesgos S3-2, S3-4, S3-5. *Antes de construir: skill `seguridad-y-privacidad` sobre la subida.*

**Criterios de aceptación**

1. **Dado** un .xlsx o .csv de hasta 5 MB y 5 000 filas, **cuando** lo subo, **entonces** el sistema muestra los encabezados y me deja asignar cada columna a un campo: código de barras, CUM, nombre, marca, presentación, precio de venta, categoría. Lo que no se asigna se ignora.
2. **Dado** un archivo con varias hojas o con los encabezados más abajo de la primera fila, **entonces** elijo la hoja y la fila de encabezados.
3. **Dado** el mapeo, **cuando** pido la vista previa, **entonces** veo las primeras 20 filas con lo que haría cada una y sus errores marcados en la celda que falla.
4. **Dado** un precio escrito «$ 12.500» o «12.500,00», **entonces** se lee como 12500.00. Un código de barras en notación científica (`7,70212E+12`) es un error de la fila, nunca un código inventado.
5. **Dado** un archivo que no es lo que dice su extensión, que pasa del límite, o un .xlsx con entidades externas o que se infla al descomprimir, **entonces** se rechaza sin leerlo entero.
6. **Dado** el archivo subido, **entonces** queda en disco privado con nombre aleatorio y se borra al terminar o al cancelar la importación. Las fórmulas no se evalúan: se lee el valor guardado.
7. **Dado** un usuario sin `productos.crear` y `precios.editar`, **entonces** no ve la pantalla. Lo tiene el administrador.

*Decisión al construirla (23 de noviembre de 2026): el .xls de Excel 97-2003 no se lee; la pantalla le pide a la persona guardarlo como .xlsx. El lector por flujo (OpenSpout) no lo abre, y el que sí lo abre carga el libro entero y evalúa fórmulas (doc 03 §6.4).*

---

### HU-05.2 · Qué hace cada fila: emparejar, crear, actualizar o revisar ✅

*Hecha el 23 de noviembre de 2026 (doc 03 §6.4). La revisión con contexto limpio encontró nueve fallas, corregidas antes del commit. Desviaciones decididas al construirla: los duplicados tienen dos opciones (actualizar el precio o dejarlos), sin «actualizar todo» ni «fila por fila»; una fila en revisión se resuelve con uno de los parecidos o con el CUM de cualquier medicamento del maestro; y va a revisión no solo lo que comparte una palabra con un medicamento, también lo que abrevia su nombre, trae una dosis o una forma farmacéutica, o la lista llama medicamento.*

**Como** administrador, **quiero** que cada fila se empareje con lo que ya existe y decidir por lote qué hacer con los duplicados, **para** que la importación no duplique productos ni meta medicamentos por la puerta equivocada.

**Traza:** RF05-03 · R03, R04, R05 · riesgos S3-1, S3-2, S3-6 · HU-04.1, HU-04.2, HU-04.4, HU-03.4.

**Criterios de aceptación**

1. **Dada** una fila con un código de barras o un CUM de un producto que ya existe en mi droguería, **entonces** es un *duplicado*. Para todos los duplicados elijo una de cuatro acciones: actualizar solo el precio, actualizar todo lo editable, ignorar o, en la vista previa, decidir fila por fila.
2. **Dada** una fila cuyo CUM o código de barras aprendido corresponde a un medicamento del maestro que no he activado, **entonces** se activa como en HU-04.1: categoría oculta «Medicamentos», nombre y datos leídos del maestro (R04), y *por clasificar* si el regente no lo ha clasificado. El nombre de la fila no se usa.
3. **Dada** una fila sin CUM ni código que empareje, **cuando** su nombre se parece a medicamentos del maestro, **entonces** **no se crea**. Va a «Para revisar», con los medicamentos parecidos. El administrador decide en esa lista: la empareja con uno del maestro, o confirma que no es un medicamento, y esa confirmación queda en la bitácora (HU-04.2 criterio 4). La importación nunca confirma por su cuenta (S3-1).
4. **Dada** una fila que no se parece a ningún medicamento, **entonces** se crea como producto no farmacéutico en la categoría mapeada, que debe ser una de las iniciales, nunca «Medicamentos».
5. **Dado** un precio por encima del máximo regulado, **entonces** la fila falla con el mensaje de R05. Las demás siguen.
6. **Dado** un código de barras en la fila, **entonces** queda asociado al producto, con quién importó (HU-03.4). Si ya pertenece a otro producto, la fila falla y dice a cuál.
7. **Dada** la vista previa, **entonces** muestra el resumen antes de confirmar: cuántos se crean, cuántos se activan, cuántos cambian de precio (cuántos suben y cuántos bajan), cuántos van a revisión y cuántos fallan (S3-2).
8. **Dado** el mismo archivo importado dos veces, **entonces** la segunda vez no crea nada nuevo: todo sale como duplicado (criterio del doc 04).
9. **Dada** una columna de existencias, lote o vencimiento en el archivo, **entonces** no se ofrece en el mapeo: el inventario entra por la recepción o por el inventario inicial (S3-3).

---

### HU-05.3 · Importar en segundo plano, con reporte de errores ✅

*Hecha el 23 de noviembre de 2026 (doc 03 §6.4). La revisión con contexto limpio encontró 17 puntos; los de fondo quedaron corregidos antes del commit, y tres quedan como pendientes. Desviaciones decididas al construirla:*
- *El reporte es un Excel (.xlsx) con cada celda como texto, no un CSV: así el código de barras se ve completo y nada se ejecuta como fórmula, sin agregarle nada al dato.*
- *El reporte trae todas las filas, primero las que no se importaron.*
- *Las filas que siguen en revisión no se importan («sin resolver»).*
- *Un código de barras que ya es de otro producto no hace fallar la fila: el producto queda y la fila lo dice (cambia el criterio 6 de HU-05.2).*
- *Tras un reinicio del worker, la importación sigue sola a los 5 minutos (hasta tres intentos); después se reanuda con un botón.*
- *El proveedor se registra con HU-05.5.*

**Como** administrador, **quiero** que una lista grande se importe sin bloquear la pantalla y me diga exactamente qué filas fallaron y por qué, **para** corregir solo esas.

**Traza:** RF05-05, RF05-10 · riesgos S3-4, S3-6, S3-8 · CLAUDE.md (nada de más de 1 segundo en la petición).

**Criterios de aceptación**

1. **Dado** un archivo de 800 filas, **cuando** confirmo, **entonces** la importación corre en la cola y la pantalla muestra el avance, sin bloquear la interfaz.
2. **Dado** que el worker se reinicia a mitad (un despliegue), **entonces** la importación sigue desde el último tramo terminado, sin repetir filas.
3. **Dada** una importación terminada, **entonces** descargo un reporte en CSV con cada fila que falló o fue a revisión, su número en el archivo original y el motivo. Lo que empieza por `=`, `+`, `-` o `@` va escapado, para que Excel no lo ejecute.
4. **Dada** una importación, **entonces** queda registrada con quién, cuándo, el archivo (nombre y huella), el proveedor si lo hay, cuántas filas, cuántas creadas, actualizadas, en revisión y con error (RF05-10).
5. **Dado** un producto que alguien edita en el panel mientras la importación lo actualiza, **entonces** gana quien llegó primero y la otra fila sale en el reporte como conflicto (`version`). Los bloqueos van en el orden maestro → producto (doc 07 #22).
6. **Dada** una fila que falla, **entonces** las demás siguen; ninguna fila deja un producto a medias.

---

### HU-05.4 · Deshacer una importación en las 24 horas siguientes ✅

*Hecha el 23 de noviembre de 2026 (doc 03 §6.4). La revisión con contexto limpio encontró 14 puntos; los de fondo quedaron corregidos antes del commit. Desviaciones decididas al construirla:*
- *«Alguien lo cambió después» es cualquier cambio al producto (su `version`), no solo el precio: también publicarlo o abrirle una promoción. Es el lado seguro; si el propietario publica en seguida lo que importa, se conversa (doc 03, pendiente #1).*
- *«Lotes o movimientos» se cuenta desde la importación: un medicamento que la importación reactivó vuelve a quedar retirado aunque traiga lotes de antes.*
- *El plazo se cuenta desde que la importación terminó. Una reversión pedida a tiempo que se detiene se puede reanudar después del plazo.*
- *Una importación que no dejó nada que deshacer no lo ofrece, y las importadas antes de esta historia no se deshacen.*

**Como** administrador, **quiero** deshacer una importación entera si me equivoqué de archivo o de mapeo, **para** no corregir cientos de productos a mano.

**Traza:** RF05-11 · riesgo S3-2 · tablas inmutables (CLAUDE.md).

**Criterios de aceptación**

1. **Dada** una importación de hace menos de 24 horas, **cuando** la deshago, **entonces** los productos que creó se retiran (HU-04.9), los precios que cambió vuelven al anterior y los códigos que asoció se quitan. Todo queda en la bitácora con el `correlation_id` de la reversión.
2. **Dado** un producto creado por la importación que ya tiene lotes o movimientos, **o** un precio que alguien cambió otra vez después, **entonces** ese producto no se toca y la reversión lo lista como «no se pudo deshacer» con el motivo. Lo inmutable no se borra.
3. **Dada** una importación de hace más de 24 horas o ya deshecha, **entonces** no se ofrece deshacerla.
4. **Dada** una reversión, **entonces** se puede repetir sin efecto: deshacer dos veces es deshacer una.

---

### HU-05.5 · Recordar el mapeo de cada proveedor ✅

*Hecha el 23 de noviembre de 2026 (doc 03 §6.4). La revisión con contexto limpio encontró 14 puntos, corregidos antes del commit. Desviaciones decididas al construirla:*
- *La plantilla no se guarda aparte: es la última lista importada del proveedor en la que algo se importó. Así, deshacer una importación mal mapeada también se lleva su plantilla.*
- *«Los mismos encabezados» se cuenta con todos los de la lista anterior: uno que desaparece también se señala.*
- *Un dato cuya columna no tenía encabezado se pide asignarlo cada vez.*
- *El proveedor también se puede elegir después de subir el archivo.*

**Como** administrador, **quiero** que la próxima lista del mismo proveedor ya venga con las columnas asignadas, **para** importarla en dos clics.

**Traza:** RF05-04 · HU-04.3a (proveedores y `formato_lista`).

**Criterios de aceptación**

1. **Dada** una importación con proveedor, **cuando** termina, **entonces** su mapeo (hoja, fila de encabezados y columnas por nombre de encabezado) queda como plantilla de ese proveedor.
2. **Dado** un archivo nuevo del mismo proveedor con los mismos encabezados, **entonces** el mapeo viene puesto y voy directo a la vista previa.
3. **Dado** un archivo con un encabezado que la plantilla no conoce o que falta, **entonces** el sistema lo señala y me pide asignarlo; no adivina.

---

### HU-05.6 · Dar de alta con la cámara del celular

**Como** administrador, **quiero** escanear con el celular el código de barras de una caja y que el sistema me diga si ya la conoce, **para** armar el catálogo caminando por los estantes.

**Traza:** RF05-06, RF05-09 · riesgos S3-1, S3-7 · HU-03.3, HU-03.4, HU-04.1, HU-04.2.

**Criterios de aceptación**

1. **Dado** el panel abierto en el celular, **cuando** abro «Escanear», **entonces** la cámara lee EAN-13, EAN-8, UPC-A y GTIN-14. Si el navegador no tiene `BarcodeDetector`, lee con una biblioteca de respaldo. Siempre puedo escribir el código a mano.
2. **Dado** un código que ya es de un producto de mi droguería, **entonces** veo el producto y puedo cambiarle el precio (HU-04.4).
3. **Dado** un código que no conozco, **entonces** busco en el maestro por nombre (HU-03.3) para activar el medicamento con su precio y asociarle el código, o lo creo como no farmacéutico con la verificación de HU-04.2. «Crear como copia de…» precarga marca, categoría y presentación de un producto parecido (RF05-09).
4. **Dado** que el criterio del doc 04 pide 50 productos en menos de 10 minutos por alguien con 15 minutos de capacitación, **entonces** se mide con el celular real de quien va a cargar, y el resultado queda en el doc 03.
5. **Dado** que la cámara pide permiso, **entonces** el panel no guarda imágenes: solo lee el código.

---

### HU-05.7 · Inventario inicial, lote por lote ✅

*Hecha el 23 de noviembre de 2026 (doc 03 §6.5, ADR-16). La revisión con contexto limpio encontró 19 puntos, corregidos antes del commit salvo los pendientes del doc 03. Desviaciones decididas al construirla, para confirmar con el propietario:*
- *Criterio 5: en vez de «uno solo por producto», una ventana. Mientras el inventario inicial está abierto, se registran tantas actas como haga falta; el regente lo cierra cuando terminó de contar, y después todo entra por la recepción. «Uno solo» no dejaba corregir un lote olvidado ni un vencimiento mal escrito, y dejaba para siempre una puerta sin proveedor.*
- *Un medicamento con el registro INVIMA no vigente queda en el acta como no apto, pero no entra al inventario.*
- *Criterio 6: el lector de código de barras elige un producto ya conocido; la cámara llega con HU-05.6.*

**Como** regente, **quiero** registrar lo que ya hay en los estantes el día que arranca el sistema, con su lote y su vencimiento, **para** que el inventario sea real desde el principio sin saltarme la revisión que exige la norma.

**Traza:** RF05-06 (stock, lote y vencimiento) · R12 · riesgo S3-3 · HU-04.3 · Res. 1403 de 2007. *Nueva: la importación no crea inventario y la recepción exige un proveedor y una factura que el stock viejo no tiene.*

**Criterios de aceptación**

1. **Dado** un producto activo, **cuando** registro sus unidades en el estante, **entonces** entra lote por lote, con número de lote, vencimiento, cantidad y costo si lo sé, como un movimiento nuevo `inventario_inicial` (+1). La tabla de movimientos sigue siendo inmutable.
2. **Dado** un lote vencido o con menos vida útil de la que exige R12, **entonces** se registra en el acta como **no apto**: no entra a la venta y queda listo para baja (HU-04.7), en vez de desaparecer sin rastro.
3. **Dado** un medicamento por clasificar o de control especial, **entonces** se aplica lo mismo que en la recepción (HU-04.3 criterio 9).
4. **Dado** un inventario inicial, **entonces** queda un acta firmada por el regente, consultable como las de recepción, con lo que entró y lo no apto.
5. **Dado** que el inventario inicial es para arrancar, **entonces** cada producto tiene uno solo. Después, las diferencias se corrigen con un ajuste (HU-04.6), y lo que llega, con la recepción.
6. **Dado** el celular, **entonces** se puede hacer escaneando la caja (HU-05.6) y escribiendo lote, vencimiento y cantidad.

---

### Deuda · Actualizaciones menores (#15)

**Como** desarrollador, **quiero** subir las dependencias menores en un paso aparte, **para** no mezclar sus cambios con los de una historia.

**Traza:** doc 07 #15.

**Criterios de aceptación**

1. **Dado** `composer update` (Fortify 1.31 → 1.43, que trae `laravel/passkeys`; Symfony 7.4 → 8.1 en varios componentes; google2fa 8 → 9), **entonces** va en su propio commit, con la suite completa, el ingreso con los dos pasos probado a mano y `composer audit` limpio.
2. **Dado** algo que cambie el ingreso (passkeys), **entonces** no se activa sin decisión del propietario.

---

## Lo que queda fuera del sprint 3

| Qué | Dónde va | Por qué |
|---|---|---|
| Leer la foto de la factura del proveedor (RF05-08) y de la caja sin código (RF05-07) | Con M10 (fórmulas), sprint 7 | Necesitan el mismo servicio de IA que las fórmulas, de pago por uso. Primero se mide el costo, y va detrás de una interfaz (`LectorDeDocumentos`) |
| Importar el precio máximo regulado de las circulares de la Comisión Nacional de Precios | Pendiente de evaluar | Riesgo S2-5. Formato y frecuencia de la fuente sin revisar |
| Listas en PDF del proveedor | Con la lectura de documentos | El formato `pdf` de HU-04.3a necesita extracción de tablas |
| Registro diario de temperatura y humedad del área y la nevera | Sprint 3 si alcanza; si no, sprint 4 con el regente | Res. 1403 de 2007; no depende de M05 (doc 03 §6.5 pendiente 2) |
| Datos reales de la droguería y correo | Antes de la demo (sprint 4) | Decisión del propietario (doc 11 §7 #1 y #8) |
| HU-05.6 · dar de alta con la cámara del celular | Sprint 4, con el usuario presente | *Al cerrar el sprint (28 de noviembre de 2026):* se mide con el celular real de quien va a cargar (criterio 4) |
| Deuda: actualizaciones menores (#15, ahora doc 07 #29) | Sprint 4, con el usuario presente | *Al cerrar el sprint:* tocan el ingreso del personal; se prueba a mano antes del push, porque `main` despliega solo |
| Cómo convive la tienda con Magister, el programa que la droguería ya usa en el mostrador | Antes de abrir el sprint 4 | *Hallazgo del 28 de noviembre de 2026* (riesgo S3-10): decisión del propietario |

## Decisiones del propietario al aprobar (22 de noviembre de 2026)

1. **La importación nunca crea inventario:** solo productos y precios (S3-3).
2. **Lo que ya está en los estantes entra por un inventario inicial con acta firmada por el regente**, con su propio movimiento `inventario_inicial`, sin proveedor ni factura (HU-05.7).
3. **Una fila que se parece a un medicamento va siempre a revisión**, aunque sean muchas (S3-1).
4. **Importa el administrador; el inventario inicial lo firma el regente.** En Centrodrogas los dos son el propietario, con una sola cuenta que tiene los dos roles. El sistema los sigue tratando por separado: importar pide los permisos del administrador, y firmar el acta, el registro sanitario vigente del regente.
