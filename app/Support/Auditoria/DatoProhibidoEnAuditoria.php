<?php

namespace App\Support\Auditoria;

use LogicException;

/**
 * Alguien intentó escribir en la bitácora algo que no debe quedar ahí. Es un
 * error de programación, no del usuario: por eso falla en vez de limpiarlo en
 * silencio, para que quien escribió la llamada lo vea. Los mensajes nombran
 * claves y tipos, nunca valores: también terminan en los logs.
 */
final class DatoProhibidoEnAuditoria extends LogicException
{
    public static function clave(string $clave): self
    {
        return new self("La clave «{$clave}» no puede quedar en la auditoría: es un secreto, un documento de identidad o un dato de contacto. La bitácora guarda ids.");
    }

    public static function objeto(string $clave, object $valor): self
    {
        return new self('La clave «'.$clave.'» trae un objeto ('.$valor::class.'): la auditoría recibe escalares o arreglos, elegidos campo por campo.');
    }

    public static function accion(string $accion): self
    {
        return new self('La acción «'.mb_substr($accion, 0, 60).'» no tiene la forma entidad.evento, en minúsculas y hasta 60 caracteres (por ejemplo, lote.bloqueado).');
    }

    public static function modelo(string $modelo): self
    {
        return new self('El modelo «'.mb_substr($modelo, 0, 40).'» debe ser un nombre corto en minúsculas, hasta 40 caracteres (por ejemplo, lote).');
    }

    public static function modeloId(string $modeloId): self
    {
        return new self('El id del modelo pasa de 40 caracteres.');
    }
}
