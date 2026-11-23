<?php

namespace App\Modules\Catalogo\Importacion;

/**
 * Los formatos de lista que se leen (HU-05.1). El .xls de Excel 97-2003 no:
 * es un formato binario viejo que el lector por flujo no abre, y se guarda
 * como .xlsx en un paso desde el mismo Excel.
 */
enum FormatoLista: string
{
    case Xlsx = 'xlsx';
    case Csv = 'csv';
}
