<?php

namespace App\Modules\Inventario\Enums;

/** En qué formato manda el proveedor su lista de precios (doc 03 §6.5); lo usará la carga masiva (M05). */
enum FormatoListaProveedor: string
{
    case Excel = 'excel';
    case Csv = 'csv';
    case Pdf = 'pdf';
    case Ninguno = 'ninguno';
}
