# Guía de entrevista con el propietario de Centrodrogas

**Documento:** 02 · **Versión:** 1.0 · **Fecha:** 29 de agosto de 2026
**Para:** Manuel Andrés Cárdenas Suárez
**Uso:** llevar impresa a la primera reunión. Marcar respuestas al margen.

---

## Cómo usar esta guía

- **Duración objetivo:** 45–60 minutos. No alcanzan todas las preguntas: los bloques están en orden de importancia.
- **Si solo tienes 15 minutos**, ve directo al Bloque A y a B1–B3. Están marcadas con ⭐.
- **No cotices en esta reunión.** El objetivo es entender el negocio, no vender. Si te pide precio, di: "déjeme entender bien la operación y en X días le traigo una propuesta seria".
- **Pide permiso para tomar notas o grabar.** Un droguista suelta datos que después no repite.
- **Habla en su idioma.** Nada de "arquitectura", "API" o "OCR". Di "el sistema lee la foto de la fórmula y le arma la cotización".
- **Escucha más de lo que hablas.** Las preguntas abiertas ("cuénteme cómo hace hoy para…") sacan más información que las cerradas.

---

## Bloque A — Las 6 preguntas que definen si el proyecto existe

Si alguna de estas se responde mal, el proyecto cambia de forma o no debería arrancar. **Hazlas todas.**

### ⭐ A1. ¿Qué quiere lograr con la página? Si en 6 meses le pregunto "valió la pena", ¿qué me tendría que estar mostrando?

**Por qué importa:** separa un cliente con problema real de uno que quiere una página "porque todos tienen".
**Qué cambia:** si dice "vender más" → foco en catálogo y domicilios. Si dice "que dejen de llamarme por WhatsApp a toda hora" → foco en automatizar pedidos. Si dice "no sé, para estar en internet" → **bandera roja**, no hay criterio de éxito y el proyecto nunca "termina".
**Lo que buscas:** un número. Pedidos al mes, ventas adicionales, horas ahorradas.

### ⭐ A2. ¿Quién es el director técnico de la droguería y en qué horario está disponible?

**Por qué importa:** por la Resolución 1403 de 2007 y la Resolución 1896 de 2023, **la venta de medicamentos bajo fórmula por internet solo la puede hacer un establecimiento con talento humano facultado que intervenga en la dispensación.** Sin regente disponible, el módulo de fórmulas —el diferenciador de todo el proyecto— no puede operar.
**Qué cambia:** si el regente está de tiempo completo → el módulo de fórmulas va en fase 2 como está planeado. Si solo va a firmar una vez a la semana → hay que replantear: o se contrata más horas, o el ecommerce arranca **solo con venta libre**.
**Pregunta de seguimiento incómoda pero necesaria:** "¿el regente trabaja aquí o solo presta la firma?" Si es lo segundo, el módulo de fórmulas es inviable y hay que decirlo.

### ⭐ A3. ¿Quién, con nombre y apellido, va a mantener el catálogo actualizado y a responder los pedidos todos los días?

**Por qué importa:** es la pregunta que más proyectos como este ha matado. Un catálogo desactualizado con precios viejos y productos agotados destruye la confianza del cliente en dos semanas.
**Qué cambia:** si la respuesta es "usted" (tú) → **no aceptes**, no es tu trabajo y no es sostenible. Si es "yo mismo" (el dueño) → verifica si tiene tiempo real. Si es un auxiliar → hay que diseñar la capacitación y que la carga sea trivial.
**Si no hay nadie:** el proyecto no es viable como está planteado. Redúcelo a una fase 1 muy pequeña.

### A4. ¿Cuánto puede invertir en esto, y quién asume los costos que se pagan todos los meses?

**Por qué importa:** hosting, dominio, pasarela de pago, procesamiento de fórmulas con IA, WhatsApp — todo eso se paga mensualmente **aunque no venda nada**.
**Qué cambia:** define el alcance completo. Con presupuesto bajo, la fase 1 se recorta y el módulo de fórmulas se pospone.
**Cómo plantearlo:** "más allá de lo que me pague a mí, el sistema tiene unos costos fijos mensuales de operación. ¿Los asume la droguería?"

### A5. ¿La droguería está al día con concepto sanitario, RUT y registro ante la Secretaría de Salud del Caquetá?

**Por qué importa:** la Resolución 1896 de 2023 (art. 24) exige que el sitio web muestre los datos de contacto del establecimiento **y un enlace a la Entidad Territorial de Salud para que el cliente verifique que está autorizado.** Si no está registrada y vigente, no puede vender en línea. Punto.
**Qué cambia:** si algo está vencido, eso se resuelve **antes** de escribir código.

### ⭐ A6. ¿Está dispuesto a que el inventario del mostrador y el de la página sean el mismo?

**Por qué importa:** si son dos inventarios separados, se va a vender en línea lo que ya se vendió en el mostrador. Eso genera cancelaciones, clientes molestos y, en pocas semanas, abandono del sistema.
**Qué cambia:** si dice que sí → hay que incluir el módulo de mostrador (POS) y capacitar al personal para que registre **todas** las ventas ahí. Es más trabajo, pero es lo que hace que el sistema funcione. Si dice que no → el proyecto pierde la mitad de su valor y hay que advertírselo por escrito.

---

## Bloque B — Cobertura y entrega

*Este es el bloque que hoy no tienes claro. Léelo completo antes de la reunión.*

### El marco: son tres negocios distintos, no uno

| | Escenario 1 | Escenario 2 | Escenario 3 |
|---|---|---|---|
| **Cobertura** | Florencia urbana | Municipios por vía terrestre | Municipios remotos |
| **Ejemplos** | Comunas de Florencia | Morelia, Belén de los Andaquíes, La Montañita, El Paujil, El Doncello, Puerto Rico, San José del Fragua, Albania, Curillo, Valparaíso, Solita, Milán | Solano, Cartagena del Chairá, San Vicente del Caguán |
| **Medio** | Moto propia | Encomienda en empresa de transporte | Fluvial / aéreo / mixto |
| **Tiempo** | 30–90 minutos | 1–2 días | 2–5 días o más |
| **Control sobre el envío** | Total | Bajo | Muy bajo |
| **Complejidad técnica** | Baja | Media | Alta |
| **Recomendación** | **Fase 1** | Fase 2, bajo pedido | No comprometerse |

### El dato legal que cambia toda la conversación

> **Resolución 1896 de 2023, artículo 23:** la venta debe ser directa desde el establecimiento farmacéutico, y **el establecimiento es responsable del transporte del medicamento hasta el domicilio del paciente, aunque contrate a un tercero**, debiendo garantizar que llegue en las condiciones de almacenamiento que estableció el fabricante.

Traducido: si Centrodrogas manda una encomienda en bus a Cartagena del Chairá y el medicamento llega dañado por calor o demora, **la responsabilidad es de la droguería, no de la transportadora.** Esto no es un detalle técnico, es una decisión de riesgo que **el dueño tiene que tomar conscientemente**. Plantéaselo así, en esos términos.

### Preguntas

**⭐ B1. Hoy, ¿a dónde entrega? ¿Solo en Florencia o también manda a otros municipios?**
→ Es la pregunta madre. Todo lo demás depende de esta.

**⭐ B2. Si manda a municipios: ¿por qué medio? ¿Cada cuánto? ¿Quién paga el flete? ¿Ha tenido problemas con envíos que se dañaron o se perdieron?**
→ Si ya lo hace y le ha ido bien, hay operación real que digitalizar. Si nunca lo ha hecho, no inventemos un negocio nuevo dentro del proyecto.

**⭐ B3. ¿Cuántas personas hacen domicilios, con qué vehículo y en qué horario?**
→ Define la capacidad máxima de pedidos diarios. Si hay un solo mensajero medio tiempo, el sistema no puede prometer entregas en 40 minutos.

**B4. ¿Cuánto cobra hoy por el domicilio? ¿Desde qué monto lo hace gratis?**
→ Alimenta la tabla de tarifas por zona. Y revela si el domicilio hoy le da pérdida.

**B5. ¿Hay barrios o zonas de Florencia a las que no entra, por distancia, seguridad u horario?**
→ Se convierte en zonas bloqueadas en el sistema. Mejor que el cliente sepa antes de pagar.

**B6. ¿Qué tiempo de entrega promete hoy? ¿Cuál puede sostener en hora pico o un sábado?**
→ El sistema no debe prometer lo que la operación no puede cumplir. Es preferible decir "en 2 horas" y llegar en 1.

**B7. ¿Vende medicamentos que necesitan nevera (insulina, algunos inyectables)? ¿Cómo los transporta hoy?**
→ Si no tiene cadena de frío, esos productos **se excluyen del envío a otros municipios** y quizá también del domicilio. Es una regla en el sistema, no una recomendación.

**B8. ¿Qué pasa cuando el cliente no está, no contesta o rechaza el pedido? ¿El medicamento puede volver al inventario?**
→ Por trazabilidad sanitaria, un medicamento que salió del establecimiento normalmente **no puede reingresarse a la venta**. Eso convierte cada entrega fallida en pérdida directa, y obliga a definir política de cancelaciones y pago anticipado para pedidos grandes.

**B9. ¿Está dispuesto a asumir la responsabilidad si un envío a otro municipio llega en mal estado?**
→ Hazla explícita. Su respuesta define si el escenario 2 y 3 entran al alcance o no.

**B10. Si los pedidos se duplican, ¿puede conseguir otro domiciliario? ¿En cuánto tiempo y a qué costo?**
→ Prueba si el negocio aguanta el éxito del proyecto.

### Mi recomendación para que la lleves en la cabeza

**Fase 1: solo Florencia urbana, con zonas y tarifa por zona.** Los demás municipios entran como "pedido especial": el cliente cotiza, se acuerda el flete aparte y el envío queda fuera de la promesa de tiempo. Lanzar prometiendo "cobertura en todo Caquetá" es la forma más rápida de quemar la reputación de la droguería en el primer mes.

---

## Bloque C — Inventario y catálogo

**⭐ C1. ¿Cuántas referencias distintas maneja? De esas, ¿cuántas se venden de verdad en un mes?**
→ Suele haber 3.000 referencias y 400 que rotan. El catálogo en línea arranca con las que rotan, no con todo.

**⭐ C2. ¿Qué programa usa hoy para inventario y facturación? ¿Puede exportar a Excel? ¿Me deja ver una exportación?**
→ **Pide el archivo en la reunión misma.** Ese archivo define el 60% del módulo de carga masiva. Si no puede exportar, la carga inicial se vuelve un proyecto en sí mismo.

**C3. ¿El inventario del sistema coincide con lo que hay físicamente? ¿Cuándo fue el último conteo?**
→ Si no coinciden, hay que presupuestar un inventario físico inicial. No se puede vender en línea sobre datos falsos.

**C4. ¿Lleva control de lotes y fechas de vencimiento? ¿Cuánto pierde al año en medicamentos vencidos?**
→ Si te da una cifra en pesos, tienes el argumento de venta más fuerte del proyecto: el módulo de alertas de vencimiento se paga solo.

**C5. ¿A qué proveedores les compra? ¿En qué formato le mandan las listas de precios y cada cuánto cambian?**
→ Define las plantillas de importación. Si son 3 proveedores con Excel estable, es fácil. Si son PDFs distintos cada vez, es otro cuento.

**C6. ¿Quién pone los precios y con qué margen? ¿Los precios de la página serían los mismos del mostrador?**
→ Si quiere precios distintos en línea, el modelo de datos cambia.

**C7. ¿Tiene fotos de los productos o hay que tomarlas?**
→ Ojo: por la Resolución 1896 solo se puede mostrar **la foto de la cara principal del producto**. Nada de fotos de estilo de vida ni imágenes promocionales.

---

## Bloque D — Fórmulas médicas y operación diaria

**⭐ D1. ¿Cuántas fórmulas atiende al día? ¿Son impresas de EPS o manuscritas de médico particular?**
→ Determina la viabilidad del OCR. Las impresas de EPS se leen bien; las manuscritas son el caso difícil. Si el 90% son manuscritas, hay que bajar la expectativa desde ya.

**D2. ¿Cuánto tarda hoy en cotizar una fórmula que le llega por WhatsApp?**
→ Este número es tu métrica de valor. Si hoy tarda 10 minutos y el sistema lo baja a 2, eso es lo que le vendes.

**D3. ¿Qué hace cuando no tiene alguno de los medicamentos de la fórmula? ¿Ofrece el genérico? ¿Lo consigue?**
→ Define la lógica de cotización parcial y de sugerencia de equivalentes.

**D4. ¿Guarda copia de las fórmulas? ¿Cómo y por cuánto tiempo?**
→ Necesario para definir la política de retención y purga de datos sensibles de salud (Ley 1581 de 2012).

**D5. ¿Maneja medicamentos de control especial? ¿Cómo lleva los libros del Fondo Nacional de Estupefacientes?**
→ Confirmación de que esos productos quedan **fuera** de la tienda en línea. Solo mostrador.

**D6. ¿Tiene convenios con EPS, IPS, colegios o empresas?**
→ Puede cambiar el modelo de negocio completo (facturación a tercero, precios pactados, entrega institucional).

**D7. ¿En qué horario abre? ¿Quién atiende los pedidos que entren de noche o en domingo?**
→ El sistema debe mostrar horario de atención y encolar lo que entre fuera de él. Nada peor que un pedido pagado a las 11 p.m. que nadie ve hasta el lunes.

---

## Bloque E — Ventas, pagos y facturación

**⭐ E1. ¿Ya vende por WhatsApp? ¿Cuántos pedidos así al día?**
→ **El mejor predictor de si la página va a funcionar.** Si ya tiene 20 pedidos diarios por WhatsApp, hay demanda comprobada. Si tiene cero, primero hay que crear el hábito.

**E2. ¿Cuántas ventas hace al día y de cuánto es la compra promedio?**
→ Dimensiona el sistema y permite calcular si las comisiones de la pasarela tienen sentido.

**E3. ¿Cómo le pagan hoy? ¿Efectivo, Nequi, Daviplata, datáfono?**
→ Si el 80% paga en efectivo, la contraentrega es obligatoria en fase 1 y la pasarela pasa a segundo plano.

**E4. ¿Tiene cuenta bancaria a nombre de la droguería? ¿En qué banco?**
→ Define la pasarela. Con Bancolombia, Wompi es la opción natural (mejor tarifa en Nequi y PSE).

**E5. Si acepta pago contra entrega, ¿cómo maneja el cambio y cómo cuadra la plata con el domiciliario?**
→ Diseña el cierre de caja por domiciliario. Es donde se pierde dinero en las operaciones informales.

**E6. ¿Ya factura electrónicamente? ¿Con qué proveedor? ¿Tiene los accesos?**
→ Si ya tiene proveedor, se integra por API y ahorras semanas. Si no, es un trámite previo que no depende de ti.

**E7. ¿Tiene publicada una política de tratamiento de datos personales?**
→ Va a necesitarla obligatoriamente para recibir fórmulas médicas, que son datos sensibles de salud.

---

## Bloque F — Lo comercial (esto es para protegerte a ti)

**F1. ¿Cuál es el presupuesto y cómo prefiere pagarlo?** (pago único, cuotas por entrega, mensualidad)
**F2. ¿Quién paga hosting, dominio, pasarela y demás costos mensuales?**
**F3. ¿De quién es el software cuando esté terminado?** Licencia de uso vs. venta de la propiedad. Si más adelante quieres vendérselo a otras droguerías de Caquetá, esto **tiene que quedar por escrito ahora**.
**F4. ¿A nombre de quién quedan el dominio, el hosting y las cuentas de la pasarela?** Recomendación: a nombre de la droguería, tú con acceso de administrador. Nunca al revés.
**F5. ¿Hay alguien más que tenga que aprobar esta decisión?** (socio, esposa, contador, hijo). Descubrir en la reunión 3 que hay un socio que no estaba enterado es fatal.
**F6. ¿Para cuándo lo quiere?** Si dice "para el mes entrante", hay que aterrizar expectativas de inmediato.
**F7. Si a los 6 meses no está dando resultados, ¿qué hacemos?** Definir el criterio de cierre desde el principio evita un conflicto después.

---

## Señales de alarma

Si aparecen varias de estas, piénsalo dos veces antes de comprometerte:

- 🚩 "Hágamela y después vemos cómo la manejamos."
- 🚩 "Yo no tengo tiempo para estar metido en eso."
- 🚩 "Quiero que funcione como Rappi." — expectativa desalineada con el presupuesto.
- 🚩 "Eso me lo hace un muchacho por trescientos mil."
- 🚩 No quiere mostrar cifras de ventas ni la exportación del inventario.
- 🚩 El regente "solo presta la firma".
- 🚩 No hay nadie encargado de mantener el catálogo.
- 🚩 Quiere prometer entrega en todo Caquetá desde el primer día.

Ninguna es descalificatoria por sí sola, pero todas se resuelven **hablando**, no programando.

---

## Cómo cerrar la reunión

**No des precio.** Cierra pidiendo tres cosas concretas:

1. **La exportación del inventario en Excel** — sin eso no puedes dimensionar nada.
2. **Fotos de 5 fórmulas típicas** (tapando los datos del paciente) — para probar el OCR con casos reales antes de prometer nada.
3. **Media hora para ver cómo despachan un pedido de WhatsApp de principio a fin** — vas a descubrir cosas que nadie te va a contar en una entrevista.

Y comprométete a una fecha para entregar la propuesta. Cumplirla es la primera demostración de que eres confiable.

---

## Hoja de captura rápida

| Dato | Respuesta |
|---|---|
| Objetivo del dueño (en sus palabras) | |
| Criterio de éxito medible | |
| Director técnico / horario | |
| Encargado del catálogo | |
| Presupuesto / quién paga lo recurrente | |
| Cobertura hoy (Florencia / municipios) | |
| N° de domiciliarios y vehículo | |
| Tarifa y tiempo de domicilio actual | |
| N° de referencias / referencias que rotan | |
| Software actual / ¿exporta? | |
| Proveedores y formato de listas | |
| Fórmulas al día (impresas / manuscritas) | |
| Tiempo actual de cotización | |
| Pedidos por WhatsApp al día | |
| Ventas/día y ticket promedio | |
| Banco de la droguería | |
| ¿Factura electrónicamente? proveedor | |
| ¿Control especial? | |
| Banderas rojas detectadas | |
| Compromisos y fecha de propuesta | |

---

## Fuentes

- [Resolución 1896 de 2023 — MinSalud (venta de medicamentos por canales digitales)](https://www.minsalud.gov.co/Normatividad_Nuevo/Resoluci%C3%B3n%20No%201896%20de%202023.pdf)
- [Comercialización de medicamentos en canales digitales: normativa actualizada](https://consultorsalud.com/comercializacion-medicamentos-canales-digitales/)
- [Resolución 1403 de 2007 — Modelo de Gestión del Servicio Farmacéutico](https://www.invima.gov.co/biblioteca/resolucion-1403-2007-modelo-gestion-servicio-farmaceutico)
- [Ley 1581 de 2012 — Protección de Datos Personales](https://www.funcionpublica.gov.co/eva/gestornormativo/norma.php?i=49981)
- [Municipios del Caquetá — división política](https://www.todacolombia.com/departamentos-de-colombia/caqueta/municipios-division-politica.html)
