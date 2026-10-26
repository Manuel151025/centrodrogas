<?php

namespace App\Modules\Identidad\Seguridad;

use App\Modules\Identidad\Enums\TipoDocumento;
use RuntimeException;

/**
 * La huella de un documento de identidad: lo que permite buscar por documento
 * y detectar duplicados sin descifrar `numero_documento`.
 *
 * HMAC-SHA256 con una clave propia (config/identidad.php), sobre el tipo y el
 * número normalizado: "1.117.500.123" y "1117500123" dan la misma huella, y la
 * misma cifra con otro tipo de documento da otra.
 */
final class HuellaDocumento
{
    private readonly string $clave;

    public function __construct(?string $clave)
    {
        // Falla cerrado: sin clave no hay huella, y sin huella no se guarda.
        if ($clave === null || strlen($clave) < 32) {
            throw new RuntimeException(
                'Falta IDENTIDAD_CLAVE_HUELLA (32 caracteres o más): sin ella no se puede guardar ni buscar un documento. '
                .'Ver config/identidad.php.'
            );
        }

        $this->clave = $clave;
    }

    public static function normalizar(string $numero): string
    {
        return mb_strtoupper((string) preg_replace('/[\s.\-]/u', '', $numero));
    }

    public function de(TipoDocumento $tipo, string $numero): string
    {
        return hash_hmac('sha256', $tipo->value.':'.self::normalizar($numero), $this->clave);
    }
}
