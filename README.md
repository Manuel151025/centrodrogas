# Centrodrogas

Plataforma de comercio electrónico para la droguería Centrodrogas, en Florencia (Caquetá, Colombia): tienda en línea, inventario unificado con el mostrador, fórmulas médicas validadas por el regente y domicilios.

No es una tienda común. La ley colombiana decide buena parte del diseño: un medicamento bajo fórmula no se exhibe, un medicamento de control especial nunca se vende por la web, ninguna ficha dice para qué sirve un medicamento, y una fórmula es un dato de salud protegido por la Ley 1581 de 2012. Por eso la tienda se construye como una tienda de cuidado personal y bebé, con la droguería detrás: lo no farmacéutico va en la vitrina y los medicamentos viven en el buscador.

**Estado:** sprint 3 cerrado, en producción en `centrodrogas.manuelcardenas.online`. Ya existe el panel interno:
- el maestro del INVIMA y su clasificación;
- productos, precios y publicación;
- recepción técnica, ajustes, vencimientos y bajas;
- la carga masiva de listas en Excel o CSV;
- el inventario inicial.

La tienda pública (sprint 4) espera una decisión del propietario: la droguería ya usa otro programa, Magister, para el mostrador y el inventario (doc 07). El avance detallado está en la tabla "Dónde vamos" de [CLAUDE.md](CLAUDE.md).

---

## Arranque en local

### Requisitos

- **PHP 8.4** con `pdo_mysql`, `intl` y `gd`, y Composer 2
- **MySQL 8.4** escuchando en el puerto **3307**. Si tienes XAMPP, su MariaDB sigue en el 3306 y no se usa: las pruebas verifican que corren en MySQL 8.4 y fallan en otro motor.

### Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
```

En el `.env` completa:

| Variable | Qué es |
|---|---|
| `DB_PASSWORD` y, si cambian, `DB_HOST` / `DB_PORT` / `DB_USERNAME` | La conexión a MySQL 8.4 |
| `DROGUERIA_NOMBRE`, `DROGUERIA_RAZON_SOCIAL`, `DROGUERIA_NIT` | Datos reales del establecimiento. Son obligatorios: sin ellos el seeder se niega a correr, porque no se inventan |
| `IDENTIDAD_CLAVE_HUELLA` | Clave de la huella con la que se busca un documento de identidad sin descifrarlo. Generarla con `php -r "echo bin2hex(random_bytes(32));"` y no cambiarla después: invalidaría todas las huellas |

Crea las dos bases, una vez por máquina:

```sql
CREATE DATABASE centrodrogas         CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE centrodrogas_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Y arma la base de desarrollo:

```bash
php artisan migrate --seed                  # tablas, droguería inicial, roles y permisos
php artisan identidad:crear-administrador   # la cuenta del administrador, en una terminal interactiva
```

El administrador no lo crea el seeder a propósito: la contraseña se escribe sin eco y no pasa por el código, el entorno ni los logs.

## Pruebas

```bash
php artisan test                     # suite completa (~6 min)
php artisan test tests/Arquitectura  # fronteras entre módulos (~1 s)
php artisan test tests/Concurrencia  # cajas vendiendo a la vez, con procesos reales (~15 s)
./vendor/bin/pint --test             # formato
composer audit                       # avisos de seguridad en dependencias
```

- **Corren en MySQL 8.4, no en SQLite**, sobre la base `centrodrogas_testing`. SQLite compara fechas como texto y ya dejó pasar una vez un error de vigencia con 31 pruebas en verde.
- **La suite se niega a arrancar contra una base cuyo nombre no contenga `_testing`.** `RefreshDatabase` borra la base entera, y una variable del shell (`DB_DATABASE`, `DB_URL`) gana sobre `phpunit.xml`.
- **Cada prueba se ha visto fallar.** El método es mutar el código (cambiar un operador, quitar una guarda) y comprobar que la suite lo detecta.

## Cómo está organizado

Un monolito modular, organizado por contexto de negocio y no por tipo técnico. Cada módulo es dueño de sus tablas y le expone a los demás solo contratos (`Contracts/`) y eventos; las pruebas de arquitectura fallan si alguien se salta una frontera.

```
app/Modules/
├── Shared/          enums y valores (PHP puro)
├── Identidad/       usuarios, personal sanitario, consentimientos, roles   ✓
├── Catalogo/        maestro INVIMA, categorías, productos                  ✓
├── Inventario/      lotes, movimientos inmutables, FEFO, vida útil         ✓
├── Dispensacion/    motor de reglas R01–R12 (PHP puro, sin reloj)         ✓ R01–R06
└── Formulas/ Pedidos/ Pagos/ Domicilios/ Facturacion/ Mostrador/
    Notificaciones/ ControlEspecial/ Analitica/                             por construir
app/Support/         tenancy por droguería y el proveedor base de los módulos
tests/Arquitectura/  las fronteras, verificadas
tests/Concurrencia/  la última unidad, disputada por procesos reales
```

Los diagramas (modelo de datos, estados del pedido, arquitectura y despliegue) están en [docs/08-diagramas.md](docs/08-diagramas.md).

## Lo que no se negocia

Son las reglas que, si se rompen, no producen un bug sino una sanción sanitaria o una fuga de datos de salud. Viven en un solo lugar y cada una tiene prueba:

- **Las reglas normativas (R01–R12)** están en `app/Modules/Dispensacion/MotorReglasDispensacion.php`, que es puro: recibe datos y devuelve un veredicto, sin base de datos y sin leer el reloj.
- **La tenancy falla cerrada**: sin droguería actual, consultar lanza excepción en vez de mostrarlo todo.
- **El sistema nunca sugiere un medicamento para un síntoma.** El buscador busca productos, no síntomas.
- **Inventario:**
  - el stock nunca es negativo;
  - los movimientos de inventario no se editan ni se borran (la base lo impide con triggers);
  - una venta se descuenta entera o no se descuenta.

El detalle, con el porqué de cada regla, está en [CLAUDE.md](CLAUDE.md) y en el doc 03.

## Documentación

| Documento | Qué contiene |
|---|---|
| [CLAUDE.md](CLAUDE.md) | Reglas del proyecto, método de trabajo, avance y comandos. Lo primero que se lee al retomar |
| [01 · Documento maestro](docs/01-documento-maestro.md) | Visión, alcance, actores, restricciones legales y hoja de ruta |
| [02 · Guía de entrevista](docs/02-guia-entrevista-propietario.md) | Levantamiento de requisitos con el propietario (histórico) |
| [03 · Arquitectura y modelo de datos](docs/03-arquitectura-y-modelo-de-datos.md) | Decisiones (ADR), módulos y fronteras, modelo de datos, motor de reglas, concurrencia, pendientes por módulo |
| [04 · Especificación de módulos](docs/04-especificacion-modulos.md) | Los 18 módulos, con requisitos y criterios de aceptación |
| [05 · Arranque con Claude Code](docs/05-arranque-claude-code.md) | Cómo se arrancó el proyecto (histórico) |
| [07 · Deuda técnica](docs/07-deuda-tecnica.md) | Qué quedó a medias, priorizado; se actualiza al cerrar cada sprint |
| [08 · Diagramas](docs/08-diagramas.md) | Modelo de datos, estados del pedido y de una lista importada, arquitectura y despliegue |
| [09 · Historias de usuario](docs/09-historias-de-usuario.md) | Las historias de cada sprint, con criterios Dado/Cuando/Entonces y trazabilidad |
| [10 · Sistema de diseño](docs/10-sistema-de-diseno.md) | Tokens, componentes y los patrones que la norma condiciona |
| [11 · Despliegue](docs/11-despliegue.md) | Runbook del despliegue en Dokploy, las copias y el monitoreo |

## Stack

Laravel 12 sobre PHP 8.4 · MySQL 8.4 · Blade, Livewire 4 y Alpine.js · `spatie/laravel-permission` · Pest con `pest-plugin-arch` · Pint. En producción: Docker con Dokploy en un VPS, detrás del nginx del sistema, con `mysql:8.4`. La caché, las sesiones y las colas van en la base de datos.
