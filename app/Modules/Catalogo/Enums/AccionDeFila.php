<?php

namespace App\Modules\Catalogo\Enums;

/**
 * Lo que haría una fila de la lista al importarla (HU-05.2).
 */
enum AccionDeFila: string
{
    /** Un producto no farmacéutico nuevo. */
    case Crear = 'crear';

    /** Un medicamento del maestro que la droguería todavía no vende. */
    case Activar = 'activar';

    /** Un producto que ya existe, con otro precio: lo que diga la importación sobre los duplicados. */
    case Actualizar = 'actualizar';

    /** Un producto que ya existe, con el mismo precio: nada que hacer. */
    case SinCambios = 'sin_cambios';

    /** Se parece a un medicamento y no se sabe cuál: el administrador decide. */
    case Revisar = 'revisar';

    /** El administrador decidió no importarla. */
    case Omitida = 'omitida';

    /** No se puede importar: el motivo va en sus errores. */
    case Error = 'error';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Crear => 'Se crea',
            self::Activar => 'Se activa del maestro',
            self::Actualizar => 'Ya existe: cambia el precio',
            self::SinCambios => 'Ya existe, con el mismo precio',
            self::Revisar => 'Para revisar',
            self::Omitida => 'Omitida',
            self::Error => 'Con error',
        };
    }
}
