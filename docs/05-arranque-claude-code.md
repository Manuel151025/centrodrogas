# Centrodrogas — Arranque del proyecto en Claude Code

**Documento:** 05 · **Fecha:** 29 de agosto de 2026
**Para:** montar el repositorio y empezar a codificar en VS Code con Claude Code.

---

## 1. Reparto de trabajo entre las dos herramientas

| Aquí (Cowork) | En Claude Code / VS Code |
|---|---|
| Decisiones de producto y alcance | Escribir el código |
| Documentación y especificación | Migraciones, modelos, pruebas |
| Consultas normativas | Depuración y refactor |
| Revisión de avance | Git, despliegue a Dokploy |

Los documentos viven en el proyecto de Claude; el código, en el repo. `CLAUDE.md` es el puente: es lo que Claude Code lee automáticamente al abrir el repo.

---

## 2. Crear el proyecto

```bash
composer create-project laravel/laravel centrodrogas
cd centrodrogas
git init && git add . && git commit -m "Laravel 11 inicial"
```

Paquetes base:

```bash
composer require livewire/livewire spatie/laravel-permission
composer require --dev laravel/pint pestphp/pest pestphp/pest-plugin-laravel

php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
```

---

## 3. Montar el contexto

```bash
mkdir docs
```

Copia a `docs/` los cuatro documentos del proyecto de Claude (01, 02, 03 y 04) y pon `CLAUDE.md` en la raíz del repo.

```
centrodrogas/
├── CLAUDE.md            ← Claude Code lo lee solo al abrir el repo
├── docs/
│   ├── 01-documento-maestro.md
│   ├── 02-guia-entrevista-propietario.md
│   ├── 03-arquitectura-y-modelo-de-datos.md
│   └── 04-especificacion-modulos.md
└── app/ ...
```

```bash
git add . && git commit -m "Documentación y contexto del proyecto"
```

---

## 4. Primer prompt en Claude Code

> Lee `CLAUDE.md` y `docs/03-arquitectura-y-modelo-de-datos.md`.
>
> Vamos a construir la base del proyecto en este orden, **deteniéndote después de cada paso para que yo revise**:
>
> 1. La estructura modular de `app/Modules/` según §3 del documento 03, con el `ModuleServiceProvider` base y el provider de cada módulo. Empieza por `Shared` con los enums de dominio: `CondicionVenta`, `EstadoPedido`, `EstadoFormula`, `TipoMovimiento`, `EstadoMatch`.
> 2. **Las pruebas de arquitectura** en `tests/Arquitectura/FronterasTest.php` según §3.5 del documento. Quiero las fronteras verificadas antes de escribir el primer módulo real, no después.
> 3. Módulo `Identidad`: migraciones de `users` (ajustada), `personal_sanitario`, `direcciones`, `consentimientos`, más spatie/permission. Respeta exactamente los nombres de tabla y columna del documento.
> 4. Módulo `Catalogo`: migraciones de `catalogo_maestro`, `codigos_barras`, `categorias`, `productos`, `busquedas`; modelos con el global scope de `drogueria_id`; y el contrato `ConsultaCatalogo` que expone al resto.
> 5. Módulo `Inventario`: `proveedores`, `lotes`, `movimientos_inventario`, con el descuento FEFO en transacción y `lockForUpdate()` (§8.1), más su prueba de concurrencia.
> 6. Módulo `Dispensacion`: `MotorReglasDispensacion` con las reglas R01 a R06, recibiendo DTOs (no modelos), **y sus pruebas unitarias** con caso positivo y negativo por regla.
> 7. Seeder de roles y permisos, más un usuario administrador de prueba.
>
> Empieza por el paso 1 y espera mi visto bueno antes de seguir.

---

## 5. Orden de construcción sugerido

| Sprint | Qué se construye | Cómo se sabe que terminó |
|---|---|---|
| **1** | Base: estructura modular, pruebas de arquitectura, módulos Shared/Identidad/Catalogo/Inventario, motor de reglas R01–R06 con pruebas, roles y permisos | `php artisan test` en verde (incluidas arquitectura y concurrencia) y `migrate:fresh --seed` funcionando |
| **2** | M03 + M04: catálogo maestro con datos de prueba, CRUD de productos, lotes, movimientos de inventario, alertas de vencimiento | Se puede activar un producto desde el maestro y vender descontando por FEFO |
| **3** | M05: importación de Excel con mapeo y previsualización, alta por código de barras en PWA | 50 productos cargados con el celular en menos de 10 minutos |
| **4** | M06 + M07: tienda pública con las reglas R03 y R04 aplicadas, carrito y checkout | Navegar todas las categorías nunca muestra un medicamento bajo fórmula |
| **5** | M08 + M09: contraentrega, Wompi, pedidos con máquina de estados, bandeja del vendedor | Un pedido completo de venta libre, de punta a punta |
| **6** | M13: mostrador con concurrencia real sobre el stock | Vender en el mostrador baja el stock de la tienda en menos de 5 segundos |
| **7** | M10: fórmulas con OCR, validación y cotización | 20 fórmulas reales validadas más rápido que transcribiéndolas a mano |

**Al terminar el sprint 4 ya hay demo mostrable.** Esa es la meta intermedia: algo que se pueda abrir en el celular con productos reales de la droguería.

---

## 6. Antes de escribir la primera línea

Dos cosas que conviene tener listas y no dependen del código:

1. **Datos de prueba reales.** Unas 50–100 referencias de la droguería (nombre, presentación, laboratorio, precio) en un Excel. Sin datos reales, la demo no convence a nadie.
2. **Fotos de 5 fórmulas típicas**, tapando los datos del paciente, para probar el OCR antes de comprometerse con lo que promete el módulo M10.
