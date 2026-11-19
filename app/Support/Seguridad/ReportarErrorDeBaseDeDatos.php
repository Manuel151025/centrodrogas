<?php

namespace App\Support\Seguridad;

use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cómo queda en el log un error de base de datos (doc 03 §6.2, pendiente 5:
 * «antes del primer despliegue»).
 *
 * El mensaje de una `QueryException` lleva el SQL con sus valores y el texto
 * de MySQL, que también puede llevarlos («Duplicate entry 'ana@correo.com'
 * for key…»). Un INSERT que falla con datos personales los dejaría en el log.
 * Aquí se registra solo lo necesario para depurarlo sin ellos: la consulta
 * con sus `?`, el código SQLSTATE y el número de error de MySQL, la conexión,
 * la clase de lo que la envolvía y el `correlation_id` para encontrar la
 * petición. El reporte por defecto, que escribiría el mensaje completo, no
 * corre.
 *
 * También cuando viene envuelta: una consulta que falla dentro de una vista
 * llega como `ViewException`, cuyo mensaje repite el SQL con los valores (lo
 * encontró la revisión). Se busca en toda la cadena de `getPrevious()`.
 */
final class ReportarErrorDeBaseDeDatos
{
    public function __invoke(Throwable $error): ?false
    {
        $consulta = $this->buscarConsulta($error);
        if ($consulta === null) {
            return null;
        }

        Log::error('Error de base de datos', [
            'sql' => $consulta->getSql(),
            'sqlstate' => $consulta->errorInfo[0] ?? null,
            'codigo_mysql' => $consulta->errorInfo[1] ?? null,
            'conexion' => $consulta->getConnectionName(),
            'envuelta_en' => $error === $consulta ? null : $error::class,
            'correlation_id' => CorrelationId::actual(),
        ]);

        return false;
    }

    private function buscarConsulta(Throwable $error): ?QueryException
    {
        for ($actual = $error; $actual !== null; $actual = $actual->getPrevious()) {
            if ($actual instanceof QueryException) {
                return $actual;
            }
        }

        return null;
    }
}
