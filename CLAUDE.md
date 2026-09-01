# Centrodrogas — Contexto del proyecto

Plataforma de e-commerce para la droguería Centrodrogas (Florencia, Caquetá). El propietario, administrador y regente farmacéutico son la misma persona.

**La documentación completa está en `docs/`. Léela antes de proponer cambios de arquitectura.**

- `docs/01-documento-maestro.md` — visión, alcance, roles, restricciones legales
- `docs/02-guia-entrevista-propietario.md` — levantamiento de requisitos
- `docs/03-arquitectura-y-modelo-de-datos.md` — capas, ADRs, modelo de datos, motor de reglas
- `docs/04-especificacion-modulos.md` — los 18 módulos con requisitos y criterios de aceptación

---

## Stack

- **Laravel 11** sobre PHP 8.3 · **MySQL 8** · Redis (cache, sesiones, colas)
- **Blade + Livewire 3 + Alpine.js + Bootstrap 5** (no SPA, no build complejo)
- `spatie/laravel-permission` para RBAC
- Despliegue: Docker + Dokploy + Traefik en VPS Hostinger
- Idioma del código y de la base de datos: **español**

---

## Reglas normativas — lo más importante del proyecto

Este no es un ecommerce normal. La ley colombiana condiciona el diseño. **Ninguna de estas reglas se implementa suelta en un controlador: todas viven en `app/Domain/Dispensacion/MotorReglasDispensacion.php` y cada una tiene su prueba unitaria.**

| Regla | Qué obliga |
|---|---|
| R01 | Los medicamentos de **control especial nunca** se publican ni entran al carrito web. Bloqueo en el dominio, no en la vista |
| R02 | Un producto **bajo fórmula** solo queda en un pedido si hay fórmula **validada** que lo respalde |
| R03 | Los medicamentos bajo fórmula **no se exhiben**: ni portada, ni categorías navegables, ni destacados, ni promociones. Solo aparecen si el usuario los busca escribiendo |
| R04 | La ficha pública de un medicamento solo puede mostrar: foto de la cara principal, principio activo, concentración, forma farmacéutica, marca, presentación, registro sanitario y precio. **Prohibido decir para qué sirve** |
| R05 | El precio no puede superar `precio_maximo_regulado` |
| R06 | No se vende por encima de `stock - stock_reservado` |
| R07 | La cantidad dispensada no puede exceder la prescrita |
| R08 | Una fórmula vencida no sustenta pedidos |
| R09 | Solo un usuario con registro sanitario vigente puede aprobar fórmulas |
| R10 | Los productos con cadena de frío no salen a domicilio (solo retiro en tienda) |
| R11 | El sitio muestra datos del establecimiento y enlace a la Entidad Territorial de Salud |
| R12 | FEFO: se despacha primero el lote que vence primero. Lote vencido no se despacha |

Normas de origen: Resolución 1896 de 2023, Resolución 1403 de 2007, Resolución 1478 de 2006, Ley 1581 de 2012.

### Prohibiciones absolutas del producto

- El sistema **nunca** interpreta diagnósticos, sugiere tratamientos ni recomienda medicamentos para un síntoma. Eso sería ejercicio ilegal de la medicina.
- Ningún ítem extraído por OCR/IA de una fórmula llega al cliente sin aprobación humana.
- El buscador busca productos, **no síntomas**.

---

## Estrategia del catálogo público

La droguería también vende pañales, aseo, cosméticos, dispositivos médicos y bebidas, y **sobre eso no pesa ninguna restricción de exhibición**.

La tienda se construye como una **tienda de cuidado personal y bebé con la droguería detrás**: portada, categorías navegables, promociones y SEO se apoyan en el surtido no farmacéutico; los medicamentos viven en la capa del buscador. Así se cumple la norma sin dejar el sitio sin cara comercial.

---

## Estructura: monolito modular por contexto

El código se organiza **por contexto de negocio, no por tipo técnico**. Cada módulo es dueño de sus datos y su lógica; al resto solo le expone contratos y eventos.

```
app/
├── Modules/
│   ├── Shared/          · enums, value objects, excepciones
│   ├── Identidad/       · usuarios, roles, personal sanitario, consentimientos
│   ├── Catalogo/        · maestro INVIMA, productos, categorías
│   ├── Inventario/      · lotes, movimientos, FEFO, vencimientos
│   ├── Dispensacion/    · MOTOR DE REGLAS (puro, sin dependencias)
│   ├── Formulas/        · carga, OCR, validación, cotización
│   ├── Pedidos/         · carrito, checkout, máquina de estados
│   ├── Pagos/  Domicilios/  Facturacion/  Mostrador/
│   ├── Notificaciones/  ControlEspecial/  Analitica/
└── Support/             · tenancy, auditoría, logging
```

Cada módulo: `Contracts/ Actions/ Models/ Data/ Events/ Listeners/ Livewire/ Http/ Policies/ Database/ Providers/ Tests/`.

### Las 4 reglas de dependencia — esto ES la arquitectura

1. **`Shared` no depende de nadie.**
2. **Ningún módulo importa el `Model` de otro módulo.** Si Pedidos necesita un precio, pide `ConsultaCatalogo`, no `Producto::find()`.
3. **Ningún módulo llama a otro para que haga algo después.** Emite un evento. Pedidos no llama a Notificaciones: publica `PedidoConfirmado`.
4. **`Dispensacion` es puro:** recibe DTOs, devuelve un veredicto. No toca base de datos ni HTTP.

### Las fronteras se verifican solas

Hay pruebas de arquitectura (Pest arch) en `tests/Arquitectura/`. **Si rompes una frontera, la suite falla.** No las desactives: si una prueba de arquitectura estorba, la conversación es sobre el diseño, no sobre la prueba.

---

## Disciplina de código

1. **Controladores y componentes Livewire delgados.** Reciben, delegan a un Action, responden. Si un método pasa de ~40 líneas, hay lógica mal ubicada.
2. **Sin repositorios sobre Eloquent.** Los modelos son la capa de persistencia. Un repositorio solo si hay una razón concreta (consulta compleja reutilizada, fuente externa).
3. **Toda integración externa detrás de una interfaz**: `PasarelaDePago`, `LectorDeFormulas`, `ProveedorFacturacion`, `CanalNotificacion`.
4. **Nada que tarde más de 1 segundo** ocurre en el ciclo petición–respuesta. Va a una cola.
5. **Los eventos se despachan después del commit** (`DB::afterCommit()`). Nunca anunciar algo que puede revertirse.
6. **Ninguna llamada HTTP externa dentro de una transacción.**
7. `drogueria_id` en toda tabla de negocio, con *global scope*.
8. **Tablas inmutables** (solo INSERT): `movimientos_inventario`, `pedido_estados`, `formula_auditoria`, `auditoria`.
9. **Concurrencia:** 3 cajas venden simultáneamente. El descuento de stock va en transacción con `lockForUpdate()` sobre el lote (FEFO). Las ediciones desde el panel usan bloqueo optimista con la columna `version`.
10. **Idempotencia:** webhooks (`eventos_pasarela.evento_id` único), jobs (comprobar el efecto antes de aplicarlo) y notificaciones (`clave_idempotencia`).
11. **El estado del pedido solo lo cambia `MaquinaEstadosPedido`.** Nunca asignar `$pedido->estado` directamente.
12. Dinero en `decimal(12,2)`. Nunca float.
13. `softDeletes` en catálogo, productos, usuarios y pedidos. **Nunca** en las tablas inmutables.
14. Cada petición lleva un `correlation_id` que viaja por logs, jobs, movimientos y auditoría.

---

## Convenciones

- Tablas en plural y en español (`productos`, `formula_items`, `movimientos_inventario`).
- Columnas en `snake_case`, en español.
- Enums de dominio como PHP enums respaldados por `string` en la base de datos.
- Nombres de Actions en imperativo: `ActivarProductoDesdeMaestro`, `ValidarFormula`, `ConfirmarPedido`.
- Los mensajes de error y la interfaz, en español.

---

## Seguridad y datos sensibles

Una fórmula médica es un **dato sensible de salud** bajo la Ley 1581 de 2012.

- Imágenes de fórmulas: disco privado, nombre aleatorio, **cifradas en reposo**, servidas solo por URL firmada de 5 minutos.
- Solo director técnico y administrador acceden a esas imágenes.
- **El contenido de una fórmula jamás aparece en logs**, ni en notificaciones de WhatsApp o correo (esas solo enlazan a la plataforma).
- Consentimiento explícito y registrado antes de la primera carga de fórmula, revocable.
- Purga automática de fórmulas al cumplirse `purgar_at`, conservando la traza de auditoría sin datos clínicos.

---

## Pruebas

- **Pruebas de arquitectura** (`tests/Arquitectura/`): fronteras entre módulos, pureza del dominio, forma de las clases. Corren en cada push.
- **Las 12 reglas del motor de dispensación tienen prueba unitaria con caso positivo y negativo. Sin excepción.** Si una regla no se puede probar, está mal formulada.
- **Prueba de concurrencia:** dos procesos comprando la última unidad; nunca stock negativo.
- Actions críticos con prueba de integración: crear pedido, validar fórmula, importar catálogo, descontar inventario.
- Toda ruta con permiso asociado tiene prueba de autorización.

Antes de dar por terminado cualquier trabajo: `php artisan test`.

---

## Comandos frecuentes

```bash
php artisan migrate:fresh --seed     # reconstruir BD de desarrollo
php artisan test                     # suite completa
php artisan test --filter=Motor      # solo reglas de dispensación
php artisan test tests/Arquitectura  # fronteras entre módulos
php artisan queue:work               # worker de colas (OCR, importaciones)
php artisan pail                     # logs en vivo
./vendor/bin/pint                    # formateo
```

---

## Cómo trabajar en este repo

- Ejecución **paso a paso con checkpoints explícitos**: terminar una cosa, verificarla, y luego seguir. No avanzar tres módulos de una.
- Cuando muestres un cambio, entrega el **archivo completo**, no un diff parcial.
- Antes de crear una tabla o un módulo nuevo, revisa si ya está especificado en `docs/03` o `docs/04` y respeta esos nombres.
- Si una decisión contradice la documentación, dilo explícitamente y propón actualizar el documento — no la contradigas en silencio.
- **No abstraigas "por si acaso".** Cada abstracción sin un usuario real es deuda. Se abstrae cuando aparece el segundo caso, no antes. El doc. 03 §13 lista lo que deliberadamente NO se hace en este proyecto (microservicios, event sourcing, CQRS, SPA): si vas a proponer algo de esa lista, argumenta contra ese apartado primero.
