# Centrodrogas — Sistema de diseño

**Documento:** 10 · **Versión:** 1.0 · **Fecha:** 13 de noviembre de 2026
**Depende de:** 01 (visión), 04 (M06, M07, R03, R04, R11), el logo B aprobado por el propietario
**Código:** `resources/css/tokens.css` (los valores) · `resources/css/app.css` (Bootstrap apuntado a los tokens y los componentes) · `resources/views/components/marca/`
**Se actualiza:** cuando una pantalla necesita algo que no está aquí. Primero se agrega aquí, después se usa.

---

## 1. Dirección

**La droguería de la esquina, renovada.** El sitio sale del letrero que el barrio ya conoce: el mismo verde, la misma figura con los brazos abiertos y el amarillo de DROGAS. Tiene que sentirse **cercano, confiable y sanitario**, cálido sin ser infantil, y legible para un adulto mayor que compra desde el celular.

**Elemento memorable:** el sello redondo. Está en el emblema y en el sello del regente que acompaña el aviso de fórmula. Y el amarillo aparece solo para lo que hay que ver: el foco del teclado, la cuenta del carrito y el enlace a la Secretaría de Salud.

**Lo que no se hace** (señales de plantilla): Bootstrap con su azul y sus botones por defecto; Inter o Roboto en todo; degradados; sombras grandes; emojis como íconos; héroe centrado con tres tarjetas iguales.

## 2. Color

Medido con la fórmula de WCAG 2.1. Se exige **≥ 4,5:1** para texto normal y **≥ 3:1** para texto grande y bordes de controles.

| Token | Valor | Uso | Contraste |
|---|---|---|---|
| `--cd-verde` | `#0E7C3A` | Marca: botones, enlaces, texto de acento | 5,3:1 sobre blanco |
| `--cd-verde-oscuro` | `#0A5E2C` | Hover y presionado | 7,9:1 |
| `--cd-verde-tinte` | `#E7F4EA` | Fondos suaves, botón de ícono | verde encima 4,7:1 |
| `--cd-lima` | `#8CC63F` | **Solo logo e ilustración** | 2,1:1: no sirve para texto |
| `--cd-amarillo` | `#F7B500` | Foco, contador, enlaces sobre fondo oscuro | tinta encima 7,7:1; **sobre verde 2,9:1: solo en el logo** |
| `--cd-naranja` | `#EE8A00` | **Solo «DROGAS» en el logo** | 2,5:1 |
| `--cd-tinta` | `#17312B` | Texto principal, pie | 13,9:1 |
| `--cd-tinta-suave` | `#4A615B` | Texto secundario | 6,7:1 (6,1:1 sobre el fondo) |
| `--cd-borde-control` | `#6B8A7F` | Borde de campos y botones secundarios | 3,8:1 |
| `--cd-borde` | `#D6E6E0` | Divisores y tarjetas (decorativo) | — |
| `--cd-fondo` | `#F4F6F3` | Fondo del panel y de secciones | — |
| `--cd-peligro` / `-tinte` | `#B42318` / `#FDECEA` | Errores, acciones destructivas | 6,6:1 · 5,8:1 sobre su tinte |
| `--cd-frio` / `-tinte` | `#1D4A7A` / `#E6EEF8` | Cadena de frío (R10) | 7,8:1 |
| `--cd-atencion` / `-tinte` | `#7A5300` / `#FDF1D2` | Por clasificar, pendientes | 6,1:1 |

**Corrección al prototipo:** el borde de los campos (`#9DB8AF`) daba 2,1:1 contra el blanco, por debajo del 3:1 que exige un control. Ahora es `#6B8A7F`.

**El estado nunca va solo en el color.** Una etiqueta dice «Requiere fórmula», no es solo verde.

## 3. Tipografía

| Rol | Letra | Por qué |
|---|---|---|
| Títulos | **Archivo** 700–800 | La letra del logo, sin itálica fuera de él: une la tienda con el letrero |
| Texto | **Atkinson Hyperlegible** 400–700 | Diseñada por el Braille Institute para baja visión: distingue `Il1` y `0O`, que importa en un nombre de medicamento y en una concentración |
| Logo | Archivo 900 itálica | Solo en `<x-marca.nombre />` |

Las dos se sirven **desde el propio sitio** (`@fontsource`). Pedirlas a Google le mandaría la IP de cada cliente a un tercero (Ley 1581 de 2012). Solo se cargan los pesos que se usan.

La escala es 1,25 y parte de **17 px**; nada baja de 16 px:

| Token | Tamaño | Uso |
|---|---|---|
| `--cd-texto-sm` | 16 px | Texto secundario, etiquetas, pie |
| `--cd-texto-base` | 17 px | Texto, campos y botones |
| `--cd-texto-lg` | 21 px | h3, botón principal |
| `--cd-texto-xl` | 26 px | h2 |
| `--cd-texto-2xl` | 33 px | h1 |
| `--cd-texto-3xl` | 41 px | Portada |

Los campos usan 17 px: por debajo de 16 px, el iPhone amplía la página al escribir.

## 4. Espacio, forma y tamaños

- **Espaciado** con base 4: `--cd-esp-1` (4 px) a `--cd-esp-12` (48 px). El margen lateral en el celular es `--cd-esp-5` (20 px).
- **Radios:** 8 px en etiquetas, 14 px en botones y campos, 20 px en tarjetas y avisos.
- **Bordes de controles de 2 px:** con 1 px, una persona mayor no ve dónde está el campo.
- **Tamaño de toque:** botones y campos de **48 px** de alto como mínimo (la norma pide 44). La acción principal de una pantalla mide **56 px**.
- **Elevación:** casi plana, con dos sombras suaves. Las tarjetas se separan con borde, no con sombra.
- **Movimiento:** 180 ms; nada se mueve con `prefers-reduced-motion`.
- **Foco:** anillo amarillo de 3 px separado por 3 px de blanco, en todo lo que se usa con teclado.

## 5. Componentes

Bootstrap pone la grilla y las utilidades. Lo visible se reescribe: los botones y el foco de los campos traen colores fijos que no salen de las variables.

| Componente | Clases | Notas |
|---|---|---|
| Botón principal | `.btn .btn-primary` (`.btn-lg` para la acción de la pantalla) | Verde, blanco encima; deshabilitado en gris verdoso, sin transparencia |
| Botón secundario | `.btn .btn-outline-primary` | Borde verde de 2 px |
| Botón destructivo | `.btn .btn-danger` | Solo con confirmación que nombra la acción |
| Botón de ícono | `.btn .cd-boton-icono` + `aria-label` | 48 × 48, fondo verde tinte |
| Campo | `.form-control`, `.form-select` con `.form-label` | Borde de 2 px; error con `.is-invalid` + `.invalid-feedback` (texto, no solo color) |
| Etiqueta de estado | `.cd-etiqueta--formula`, `--frio`, `--atencion`, `--peligro` | «Requiere fórmula médica», «Necesita refrigeración», «Por clasificar» |
| Aviso | `.cd-aviso--formula` (borde punteado del sello), `--frio`, `--atencion`, `--peligro`, `--exito` (algo salió bien; antes se usaba `--atencion`) | Título en negrita + qué hacer |
| Tarjeta | `.cd-tarjeta` | Borde de 2 px, radio 20 px |
| Tabla del panel | `.table .table-hover` | Encabezado en tinta suave; fila con hover verde tinte |
| Panel | `.cd-panel`, `__barra`, `__contenido` | Fondo `--cd-fondo`; contenido hasta 1.280 px |
| Marca | `<x-marca.emblema />`, `<x-marca.nombre />` | El emblema es decorativo junto al nombre |
| Pie de la tienda | `.cd-pie` | Datos del establecimiento y enlace a la Secretaría de Salud en amarillo (R11) |

## 6. Patrones que la norma condiciona

| Patrón | Cómo se ve | Regla |
|---|---|---|
| **Medicamentos** | Nunca en portada, categorías ni destacados: solo en la búsqueda | R03 (el motor decide; la vista no) |
| **Ficha de medicamento** | Solo foto de la cara principal, principio activo, concentración, forma, marca, presentación, registro sanitario y precio. Sin descripción ni «para qué sirve» | R04 (`camposPublicosPermitidos` del motor) |
| **Requiere fórmula** | Etiqueta en la lista; en la ficha y el carrito, `.cd-aviso--formula` con el sello del regente: «Este medicamento requiere fórmula médica. Deberá cargarla para completar la compra» | R02, RF06-05 |
| **Cadena de frío** | Etiqueta azul y, en el carrito, aviso «solo puedes retirarlo en la droguería» con el domicilio deshabilitado | R10 |
| **Búsqueda de un síntoma** | Estado vacío que orienta a buscar por nombre o principio activo y a consultar al médico; nunca sugiere un producto | Prohibición absoluta (CLAUDE.md) |
| **Pie de la tienda** | Datos del establecimiento, regente y enlace a la Secretaría de Salud del Caquetá | R11 |
| **Por clasificar** (panel) | Etiqueta ámbar «Por clasificar»; el producto no se publica ni se vende | Decisión del propietario, HU-03.1 |

## 7. Pendientes

| # | Pendiente | Cuándo |
|---|---|---|
| 1 | Íconos: un solo juego de trazo (Lucide o Tabler), como SVG en línea; hoy los dibuja el prototipo a mano | Con la primera pantalla que los necesite |
| 2 | Revisión de accesibilidad de cada pantalla pública antes de cerrarla (`design:accessibility-review`) | Cada pantalla de M06 y M07 |
| 3 | Modo oscuro: no se hace por ahora; la clientela y el panel se usan de día y el costo de mantener dos paletas no se justifica | Si alguien lo pide |
| 4 | El prototipo del lienzo usa Bricolage Grotesque en los títulos; el sistema usa Archivo, la letra del logo | Se ajusta al pasar cada pantalla al código |
