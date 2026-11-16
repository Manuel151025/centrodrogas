<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Inventario\Data\DatosProveedor;
use App\Modules\Inventario\Data\Nit;
use App\Modules\Inventario\Enums\FormatoListaProveedor;
use App\Modules\Inventario\Exceptions\ProveedorRechazado;
use App\Modules\Inventario\Models\Proveedor;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * El administrador crea o edita un proveedor (HU-04.3a).
 *
 * - Solo con `proveedores.gestionar`, exigido a quien firma.
 * - El NIT se valida con su dígito de verificación y no se repite en la
 *   droguería (lo garantiza la base).
 * - Si a un proveedor autorizado le cambian el nombre o el NIT, o lo
 *   reactivan, la autorización se cae: lo que el regente verificó era otro
 *   proveedor u otro momento.
 * - Guardar sin cambios no hace nada: ni versión nueva ni bitácora.
 * - Al editar, `versionVista` es la que vio quien edita: si cambió, otro
 *   guardó antes y no se pisa (regla 9).
 * - Contacto, teléfono y correo son de una persona (Ley 1581): opcionales, se
 *   pueden borrar, y la bitácora solo dice que cambiaron, nunca su valor.
 */
final class GuardarProveedor
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(DatosProveedor $datos, int $userId, ?int $proveedorId = null, ?int $versionVista = null): Proveedor
    {
        $this->firmante->exigir($userId, 'Solo el administrador crea y edita proveedores.', 'proveedores.gestionar');

        $limpios = $this->validar($datos);

        try {
            return DB::transaction(fn (): Proveedor => $proveedorId === null
                ? $this->crear($limpios, $userId)
                : $this->editar($proveedorId, $versionVista, $limpios, $userId));
        } catch (UniqueConstraintViolationException) {
            throw ProveedorRechazado::nitRepetido();
        } catch (QueryException $error) {
            // El mensaje de QueryException trae los valores del INSERT, con el
            // teléfono y el correo de una persona: al log no llega. Sin
            // encadenarla, porque el log también escribe la anterior.
            throw new RuntimeException("No se pudo guardar el proveedor: error de la base de datos {$error->getCode()}.");
        }
    }

    /** @param array<string, mixed> $limpios */
    private function crear(array $limpios, int $userId): Proveedor
    {
        $proveedor = (new Proveedor)->forceFill($limpios);
        $proveedor->save();

        $this->bitacora->registrar('proveedor.creado', $userId, 'proveedor', $proveedor->id, despues: $this->paraLaBitacora($limpios));

        return $proveedor->refresh();
    }

    /** @param array<string, mixed> $limpios */
    private function editar(int $proveedorId, ?int $versionVista, array $limpios, int $userId): Proveedor
    {
        $proveedor = Proveedor::query()->lockForUpdate()->findOrFail($proveedorId);

        if ($proveedor->version !== $versionVista) {
            throw ProveedorRechazado::desactualizado();
        }

        $antes = $this->paraLaBitacora($proveedor->only(array_keys($limpios)));
        $contactoCambio = $proveedor->only(['contacto', 'telefono', 'email']) != array_intersect_key($limpios, array_flip(['contacto', 'telefono', 'email']));
        // Lo guardado se compara normalizado, como lo nuevo: un doble espacio
        // escrito por fuera de esta acción no cuenta como cambio de nombre.
        $otroProveedor = self::normalizado($proveedor->nombre) !== $limpios['nombre'] || self::nitNormalizado($proveedor->nit) !== $limpios['nit'];
        // Reactivarlo también: lo que el regente verificó era de otro momento
        // (decisión del propietario, 16 de noviembre de 2026).
        $reactivado = ! $proveedor->activo && $limpios['activo'];
        $caeAutorizacion = ($otroProveedor || $reactivado) && $proveedor->autorizado_at !== null;

        $proveedor->forceFill([
            ...$limpios,
            ...($caeAutorizacion ? ['autorizado_at' => null, 'autorizado_por' => null, 'autorizacion_soporte' => null, 'autorizacion_vence' => null] : []),
        ]);

        // Guardar sin cambios no es un cambio: ni versión nueva (que le daría
        // un conflicto falso al regente con la ficha abierta) ni bitácora.
        if (! $proveedor->isDirty()) {
            return $proveedor;
        }

        $proveedor->forceFill(['version' => $proveedor->version + 1])->save();

        $despues = $this->paraLaBitacora($limpios);
        if ($contactoCambio) {
            $despues['contacto_cambio'] = true;
        }
        if ($caeAutorizacion) {
            $despues['autorizacion'] = $otroProveedor ? 'se cayó: cambió el nombre o el NIT' : 'se cayó: se reactivó';
        }

        $this->bitacora->registrar('proveedor.editado', $userId, 'proveedor', $proveedor->id, antes: $antes, despues: $despues);

        return $proveedor->refresh();
    }

    /**
     * Lo que se guarda, limpio.
     *
     * @return array<string, mixed>
     */
    private function validar(DatosProveedor $datos): array
    {
        $nombre = $this->texto($datos->nombre, 'nombre', 'El nombre', 150);
        if ($nombre === null || mb_strlen($nombre) < 2) {
            throw ProveedorRechazado::dato('nombre', 'Escribe el nombre del proveedor.');
        }

        try {
            $nit = Nit::desde($datos->nit)->enTexto();
        } catch (InvalidArgumentException $error) {
            throw ProveedorRechazado::dato('nit', $error->getMessage());
        }

        $telefono = $this->texto($datos->telefono, 'telefono', 'El teléfono', 20);
        if ($telefono !== null && preg_match('/^\+?[\d\s()-]{7,20}$/', $telefono) !== 1) {
            throw ProveedorRechazado::dato('telefono', 'Escribe el teléfono solo con números (puede llevar +, espacios o guiones).');
        }

        $email = $this->texto($datos->email, 'email', 'El correo', 255);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ProveedorRechazado::dato('email', 'Ese correo no parece válido.');
        }

        $formato = FormatoListaProveedor::tryFrom($datos->formatoLista)
            ?? throw ProveedorRechazado::dato('formatoLista', 'Elige el formato de la lista de precios.');

        $dias = trim((string) $datos->diasEntrega);
        if ($dias !== '' && (! ctype_digit($dias) || (int) $dias > 365)) {
            throw ProveedorRechazado::dato('diasEntrega', 'Los días de entrega son un número entre 0 y 365.');
        }

        return [
            'nombre' => $nombre,
            'nit' => $nit,
            'contacto' => $this->texto($datos->contacto, 'contacto', 'El contacto', 150),
            'telefono' => $telefono,
            'email' => $email === null ? null : mb_strtolower($email),
            'formato_lista' => $formato,
            'dias_entrega' => $dias === '' ? null : (int) $dias,
            'activo' => $datos->activo,
        ];
    }

    private static function normalizado(?string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $texto));
    }

    private static function nitNormalizado(string $nit): string
    {
        try {
            return Nit::desde($nit)->enTexto();
        } catch (InvalidArgumentException) {
            return $nit;
        }
    }

    /** Sin espacios de más; null si quedó vacío. */
    private function texto(?string $valor, string $campo, string $etiqueta, int $largo): ?string
    {
        $valor = trim((string) preg_replace('/\s+/u', ' ', (string) $valor));
        if ($valor === '') {
            return null;
        }
        if (mb_strlen($valor) > $largo) {
            throw ProveedorRechazado::dato($campo, "{$etiqueta} puede tener hasta {$largo} caracteres.");
        }

        return $valor;
    }

    /**
     * Lo que entra a la bitácora: nunca los datos de contacto de la persona.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function paraLaBitacora(array $datos): array
    {
        $sinContacto = array_diff_key($datos, array_flip(['contacto', 'telefono', 'email']));

        return array_map(fn ($valor) => $valor instanceof FormatoListaProveedor ? $valor->value : $valor, $sinContacto);
    }
}
