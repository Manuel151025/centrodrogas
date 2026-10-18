<?php

use App\Modules\Analitica\Providers\AnaliticaServiceProvider;
use App\Modules\Catalogo\Providers\CatalogoServiceProvider;
use App\Modules\ControlEspecial\Providers\ControlEspecialServiceProvider;
use App\Modules\Domicilios\Providers\DomiciliosServiceProvider;
use App\Modules\Facturacion\Providers\FacturacionServiceProvider;
use App\Modules\Formulas\Providers\FormulasServiceProvider;
use App\Modules\Identidad\Providers\IdentidadServiceProvider;
use App\Modules\Inventario\Providers\InventarioServiceProvider;
use App\Modules\Mostrador\Providers\MostradorServiceProvider;
use App\Modules\Notificaciones\Providers\NotificacionesServiceProvider;
use App\Modules\Pagos\Providers\PagosServiceProvider;
use App\Modules\Pedidos\Providers\PedidosServiceProvider;
use App\Providers\AppServiceProvider;
use App\Support\Providers\SupportServiceProvider;

return [
    AppServiceProvider::class,

    // Infraestructura transversal: tenancy.
    SupportServiceProvider::class,

    // Módulos de negocio (doc 03 §3.2). El orden es el de la tabla del
    // documento, no una dependencia: los módulos no se llaman entre sí.
    //
    // Shared y Dispensacion no tienen provider: son PHP puro, sin nada que
    // cablear en el framework, y las pruebas de arquitectura lo exigen así.
    IdentidadServiceProvider::class,
    CatalogoServiceProvider::class,
    InventarioServiceProvider::class,
    FormulasServiceProvider::class,
    PedidosServiceProvider::class,
    PagosServiceProvider::class,
    DomiciliosServiceProvider::class,
    FacturacionServiceProvider::class,
    MostradorServiceProvider::class,
    NotificacionesServiceProvider::class,
    ControlEspecialServiceProvider::class,
    AnaliticaServiceProvider::class,
];
