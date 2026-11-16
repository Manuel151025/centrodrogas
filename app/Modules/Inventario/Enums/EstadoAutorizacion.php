<?php

namespace App\Modules\Inventario\Enums;

/**
 * En qué está la autorización de un proveedor un día dado (HU-04.3a). Solo
 * `Vigente` recibe mercancía. Lo calcula Proveedor::estadoAutorizacionEn().
 */
enum EstadoAutorizacion: string
{
    case Vigente = 'vigente';
    case Vencida = 'vencida';
    case Inactivo = 'inactivo';
    case SinAutorizar = 'sin_autorizar';
}
