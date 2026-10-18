<?php

namespace App\Modules\Identidad\Consultas;

use App\Modules\Identidad\Data\DocumentoLegal;
use App\Modules\Identidad\Enums\TipoConsentimiento;
use App\Modules\Identidad\Exceptions\DocumentoLegalNoEncontrado;

/**
 * Los textos legales publicados, versionados como archivos dentro del repo:
 * `<directorio>/<tipo>/<version>.md`. Git guarda su historia, y cada
 * consentimiento guarda la versión y el hash del texto que se aceptó.
 *
 * Publicar una versión es agregar un archivo. Una versión publicada no se
 * edita: si cambia, su hash deja de coincidir con el de quienes la aceptaron,
 * y ObtenerDocumentoAceptado lo detecta.
 */
final class DocumentosLegales
{
    private const VERSION = '/^\d+(\.\d+)*$/';

    public function __construct(private readonly string $directorio) {}

    /** La versión más alta publicada, comparada como versión y no como texto: 1.10 va después de 1.9. */
    public function vigente(TipoConsentimiento $tipo): DocumentoLegal
    {
        $versiones = array_values(array_filter(
            array_map(fn (string $archivo): string => basename($archivo, '.md'), glob("{$this->directorio}/{$tipo->value}/*.md") ?: []),
            fn (string $version): bool => preg_match(self::VERSION, $version) === 1,
        ));

        if ($versiones === []) {
            throw DocumentoLegalNoEncontrado::sinVersiones($tipo);
        }

        usort($versiones, version_compare(...));

        return $this->version($tipo, end($versiones));
    }

    public function version(TipoConsentimiento $tipo, string $version): DocumentoLegal
    {
        $archivo = "{$this->directorio}/{$tipo->value}/{$version}.md";

        if (preg_match(self::VERSION, $version) !== 1 || ! is_file($archivo)) {
            throw DocumentoLegalNoEncontrado::version($tipo, $version);
        }

        // Fin de línea canónico: el mismo texto da el mismo hash en Windows y en Linux.
        return new DocumentoLegal($tipo, $version, str_replace("\r\n", "\n", (string) file_get_contents($archivo)));
    }
}
