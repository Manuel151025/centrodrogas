# Centrodrogas — Diagramas

**Documento:** 08 · **Corte:** cierre del sprint 3 · **Fecha:** 28 de noviembre de 2026 · *(sprint 3: la carga masiva y el inventario inicial, §2b y §6; el despliegue en producción, detrás del nginx del VPS, §5. Sprint 2: el despliegue pasa de diseñado a preparado)*
**Depende de:** 03 — Arquitectura y Modelo de Datos
**Se actualiza:** al cerrar cada sprint. Cada diagrama dice si muestra **lo construido** o **lo diseñado** (doc 03), para que nadie confunda un plano con una casa.

Los diagramas están en [Mermaid](https://mermaid.js.org/): GitHub los dibuja solos y viven junto al código, así que se actualizan con el mismo commit que los cambia.

---

## 1. Arquitectura: módulos y dependencias — *construido*

Cada módulo es dueño de sus tablas. Entre módulos solo se usan contratos (`Contracts/`) y el motor; nadie importa el modelo de otro. Lo verifican las pruebas de arquitectura (`tests/Arquitectura/FronterasTest.php`).

```mermaid
flowchart TB
    subgraph puros["PHP puro, sin Laravel"]
        Shared["Shared<br/>enums · Pesos"]
        Motor["Dispensacion<br/>MotorReglasDispensacion<br/>R01–R06 · vida útil R12"]
    end

    subgraph datos["Dueños de datos"]
        Identidad["Identidad<br/>usuarios · personal sanitario<br/>consentimientos · roles"]
        Catalogo["Catalogo<br/>maestro INVIMA · categorías<br/>productos"]
        Inventario["Inventario<br/>proveedores · lotes<br/>movimientos · FEFO"]
    end

    Support["Support<br/>droguería actual (tenancy)<br/>ModuleServiceProvider"]

    subgraph futuro["Por construir"]
        Pedidos["Pedidos"] --- Formulas["Formulas"] --- Mostrador["Mostrador"]
        Pagos["Pagos"] --- Domicilios["Domicilios"] --- Facturacion["Facturacion"]
    end

    Motor --> Shared
    Catalogo --> Shared
    Inventario --> Shared
    Inventario -- "ConsultaCatalogo<br/>(qué no es medicamento)" --> Catalogo
    Inventario -- "días de vida útil" --> Motor
    Identidad --> Support
    Catalogo --> Support
    Inventario --> Support
    futuro -. "contratos y eventos" .-> datos
    futuro -. "veredictos" .-> Motor
```

## 2. Modelo de datos — *construido*

Las tablas que existen al cierre del sprint 1, con sus columnas clave. Las claves foráneas compuestas con `drogueria_id` hacen que la base impida mezclar datos de dos droguerías.

```mermaid
erDiagram
    droguerias ||--o{ users : "personal (cliente: null)"
    droguerias ||--o{ categorias : ""
    droguerias ||--o{ productos : ""
    droguerias ||--o{ proveedores : ""
    droguerias ||--o{ lotes : ""
    droguerias ||--o{ movimientos_inventario : ""

    users ||--o{ personal_sanitario : "registros"
    users ||--o{ direcciones : ""
    users ||--o{ consentimientos : "evidencia"
    users ||--o{ movimientos_inventario : "responsable"

    catalogo_maestro ||--o{ productos : "medicamento"
    categorias ||--o{ productos : "misma droguería"
    categorias ||--o{ categorias : "padre, misma droguería"

    productos ||--o{ lotes : "misma droguería"
    proveedores ||--o{ lotes : "misma droguería"
    lotes ||--o{ movimientos_inventario : "mismo producto"

    droguerias {
        bigint id PK
        string nombre
        string razon_social
        string nit UK
        bool activa
    }
    users {
        bigint id PK
        bigint drogueria_id FK "null = cliente"
        string tipo_documento "CC, CE, pasaporte, PPT"
        text numero_documento "cifrado"
        char numero_documento_hash UK "HMAC"
        string email UK
        string telefono UK
        timestamp mayoria_edad_declarada_at
        bool activo
    }
    personal_sanitario {
        bigint id PK
        bigint user_id FK
        string tipo "regente, químico farmacéutico"
        string numero_registro
        date vigencia_hasta
        bool activo
    }
    direcciones {
        bigint id PK
        bigint user_id FK
        string direccion
        bool es_principal
    }
    consentimientos {
        bigint id PK
        bigint user_id FK
        string tipo
        string version_documento
        string hash_texto "SHA-256 del texto aceptado"
        timestamp aceptado_at
        timestamp revocado_at
    }
    catalogo_maestro {
        bigint id PK
        string cum UK
        string registro_sanitario
        string principio_activo
        string condicion_venta "libre, fórmula, control especial"
        bool requiere_cadena_frio "sin valor por defecto"
        decimal precio_maximo_regulado
        string codigo_atc "interno, nunca público"
    }
    categorias {
        bigint id PK
        bigint drogueria_id FK
        bigint parent_id FK
        string slug
        bool navegable "vitrina, no cumplimiento"
    }
    productos {
        bigint id PK
        bigint drogueria_id FK
        bigint catalogo_maestro_id FK "null = no farmacéutico"
        bigint categoria_id FK
        decimal precio
        bool publicado "lo enciende una acción"
        bool destacable
    }
    proveedores {
        bigint id PK
        bigint drogueria_id FK
        string nit
        bool activo
    }
    lotes {
        bigint id PK
        bigint drogueria_id FK
        bigint producto_id FK
        bigint proveedor_id FK
        string numero_lote
        date fecha_vencimiento
        int cantidad_actual "CHECK >= 0"
        string estado "disponible, agotado, vencido, bloqueado"
        int version "bloqueo optimista"
    }
    movimientos_inventario {
        bigint id PK
        bigint drogueria_id FK
        bigint producto_id FK
        bigint lote_id FK
        string tipo
        int cantidad
        int saldo_anterior
        int saldo_nuevo
        string documento_id "idempotencia por documento"
    }
```

Las tablas de `spatie/laravel-permission` (roles, permisos y sus asignaciones) no se dibujan; los roles y sus permisos están en `RolesYPermisosSeeder`.

## 2b. Carga masiva e inventario inicial — *construido* (sprint 3)

Las tablas del sprint 3. Las de recepción y baja (sprint 2) están en el doc 03 §6.5.

```mermaid
erDiagram
    proveedores ||--o{ importaciones : "de quién es la lista"
    importaciones ||--o{ importacion_filas : "una por fila con datos"
    importacion_filas }o--o| productos : "creó, activó o cambió"
    importacion_filas }o--o| catalogo_maestro : "emparejada por CUM o código"
    inventarios_iniciales ||--o{ inventario_inicial_items : "un renglón por lote"
    inventario_inicial_items }o--o| lotes : "el apto, o el no apto que entra para la baja"
    lotes }o--o| proveedores : "solo los de compra"

    importaciones {
        bigint id PK
        bigint proveedor_id FK "si se dijo"
        string estado "borrador → analizando → analizada → importando → importada → deshaciendo → deshecha"
        json mapeo "dato → columna"
        json encabezados "la fila de encabezados: la plantilla del proveedor"
        string duplicados "actualizar_precio, ignorar"
        timestamp terminado_at "deshacer: 24 horas desde aquí"
    }
    importacion_filas {
        bigint id PK
        int numero "fila del archivo"
        string accion "crear, activar, actualizar, sin_cambios, revisar, omitida, error"
        string resultado "hecho, ignorada, fallo, sin_resolver"
        bool creo_producto
        decimal precio_antes
        int version_importada "deshacer pasa esta version"
        string deshecho "deshecha, no_se_pudo"
    }
    lotes {
        bigint id PK
        string origen "compra, inventario_inicial"
        bigint proveedor_id "CHECK: compra con proveedor"
        decimal costo_unitario "nulo si no se sabía"
    }
    inventarios_iniciales {
        bigint id PK
        bigint registrado_por FK "el regente"
        string registro_firmante
    }
    inventario_inicial_items {
        bigint id PK
        string resultado "apto, no_apto"
        string motivo
        bigint lote_id "único; nulo si el registro no estaba vigente"
    }
    cierres_inventario_inicial {
        bigint drogueria_id PK "una vez por droguería"
        bigint cerrado_por FK
    }
```

Las tres tablas del inventario inicial son inmutables (triggers), como las actas de recepción y de baja.

## 3. Una venta en el mostrador: el descuento FEFO — *construido*

Lo que pasa cuando una caja vende un ticket. Es el camino más delicado del sprint: tres cajas venden a la vez y la última unidad no se puede vender dos veces.

```mermaid
sequenceDiagram
    autonumber
    participant Caja
    participant FEFO as DescontarPorFefo
    participant Vendibles as LotesVendibles
    participant Catalogo as ConsultaCatalogo
    participant Motor as Motor (vida útil)
    participant BD as MySQL

    Caja->>FEFO: ticket [producto => unidades], hoy, documento
    FEFO->>BD: BEGIN
    FEFO->>BD: ¿este documento ya se descontó? (idempotencia)
    FEFO->>Vendibles: lotes vendibles de los productos
    Vendibles->>Catalogo: ¿cuáles NO son medicamento?
    Vendibles->>Motor: días mínimos (30 medicamento, 1 lo demás)
    FEFO->>BD: candidatos, sin bloquear
    FEFO->>BD: SELECT … FORCE INDEX (PRIMARY) FOR UPDATE<br/>(record locks en orden de id)
    Note over FEFO,BD: otra caja que venda lo mismo espera aquí
    alt a alguna línea no le alcanza
        FEFO->>BD: ROLLBACK
        FEFO-->>Caja: StockInsuficiente (no se descontó nada)
    else alcanza para todo
        FEFO->>BD: por producto, primero el lote que vence primero<br/>UPDATE lotes · INSERT movimiento (saldo anterior → nuevo)
        FEFO->>BD: COMMIT
        FEFO-->>Caja: [producto => [lote => unidades]]
    end
```

Por qué `FORCE INDEX (PRIMARY)`: sin él, MySQL recorre el índice FEFO con *gap locks* y las cajas se bloquean mutuamente (deadlock), o bloquea los lotes de toda la droguería. Lo explica el doc 03 §8.1, y lo prueba `tests/Concurrencia`.

## 4. Estados del pedido — *diseñado* (doc 03 §7)

Todavía no existe: llega con Pedidos (sprint 5). El estado solo lo cambia `MaquinaEstadosPedido`, y cada transición queda en `pedido_estados`, que es inmutable.

```mermaid
stateDiagram-v2
    [*] --> borrador
    borrador --> pendiente_validacion: tiene ítems bajo fórmula
    borrador --> pendiente_pago: solo venta libre
    pendiente_validacion --> confirmado: el director técnico aprueba
    pendiente_validacion --> rechazado: el director técnico rechaza
    pendiente_pago --> confirmado: pagado
    pendiente_pago --> cancelado: expira
    confirmado --> en_alistamiento: reserva → descuento FEFO
    en_alistamiento --> listo
    listo --> en_camino: domicilio
    listo --> entregado: retiro en tienda
    en_camino --> entregado
    confirmado --> cancelado: libera la reserva
    rechazado --> [*]
    cancelado --> [*]
    entregado --> [*]
```

## 5. Despliegue — *en producción* (doc 11)

En producción desde el sprint 2. Delante va el nginx del VPS con certbot, no el Traefik de Dokploy (doc 11 §2.3). Las copias diarias van cifradas a Backblaze B2, y UptimeRobot y Healthchecks.io avisan si algo se cae (doc 11 §5.1). Sin Redis: cola, caché y sesiones van en MySQL.

```mermaid
flowchart LR
    Push["push a main"] --> CI["CI: formato, suite en MySQL 8.4,<br/>auditoría, imagen"]
    CI -- "si todo pasa: el commit probado" --> Rama["rama produccion"]
    Rama -- "autodeploy" --> Dokploy

    Internet((Internet)) --> Traefik["nginx del VPS + certbot<br/>HTTPS · centrodrogas.manuelcardenas.online"]

    subgraph VPS["VPS · Docker (dokploy-network)"]
        Dokploy["Dokploy"]
        subgraph Compose["compose centrodrogas · una imagen"]
            Migrar["migrar<br/>una vez por despliegue<br/>(usuario migrador)"]
            App["app<br/>nginx + PHP-FPM 8.4"]
            Worker["worker<br/>queue:work"]
            Scheduler["scheduler<br/>schedule:work"]
        end
        Archivos[("storage/app<br/>archivo del INVIMA, listas subidas")]
        MySQL[("MySQL 8.4<br/>servicio aparte de Dokploy")]
        Traefik --> App
        Migrar -- "migra y siembra" --> MySQL
        Migrar -. "terminó bien" .-> App
        App --> MySQL
        Worker --> MySQL
        Scheduler --> MySQL
        Scheduler --> Archivos
        Worker --> Archivos
    end

    Respaldo[("Copia diaria en S3<br/>fuera del VPS")]
    MySQL -. "03:00, 30 días" .-> Respaldo
```

`migrar` es el único contenedor con el usuario que migra (puede crear triggers); la app, el worker y el programador usan otro que solo lee y escribe datos, y el compose les pasa vacías las credenciales de migración. php-fpm escucha solo dentro del contenedor y nginx solo ejecuta `index.php` (doc 11 §1).

## 6. Una lista importada: sus estados — *construido* (sprint 3, doc 03 §6.4)

```mermaid
stateDiagram-v2
    [*] --> borrador: SubirLista
    borrador --> analizando: AnalizarLista
    analizando --> analizada: el job terminó
    analizando --> fallida: no se pudo leer
    analizada --> borrador: MapearLista (otro mapeo)
    fallida --> borrador: MapearLista
    borrador --> cancelada: CancelarImportacion o la limpieza diaria
    analizada --> cancelada
    fallida --> cancelada
    analizada --> importando: ConfirmarImportacion
    importando --> importando: reanudar (detenida o con error)
    importando --> importada: el último tramo
    importada --> deshaciendo: DeshacerImportacion, en las 24 horas
    deshaciendo --> deshaciendo: reanudar
    deshaciendo --> deshecha: el último tramo
    cancelada --> [*]
    importada --> [*]
    deshecha --> [*]
```

Una lista importándose, importada o deshecha ya no tiene archivo, no se cancela ni la toca la limpieza diaria: es el registro de lo que pasó. La plantilla de un proveedor es su última lista `importada` en la que algo se importó (HU-05.5).
