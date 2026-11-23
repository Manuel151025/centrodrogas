<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\AnalizarLista;
use App\Modules\Catalogo\Actions\CancelarImportacion;
use App\Modules\Catalogo\Actions\ConfirmarImportacion;
use App\Modules\Catalogo\Actions\DecidirDuplicados;
use App\Modules\Catalogo\Actions\DeshacerImportacion;
use App\Modules\Catalogo\Actions\ElegirProveedorDeLista;
use App\Modules\Catalogo\Actions\MapearLista;
use App\Modules\Catalogo\Actions\ResolverFilaEnRevision;
use App\Modules\Catalogo\Actions\SubirLista;
use App\Modules\Catalogo\Consultas\AnalisisDeLista;
use App\Modules\Catalogo\Consultas\CategoriasParaProductos;
use App\Modules\Catalogo\Consultas\ListasSubidas;
use App\Modules\Catalogo\Consultas\ReporteDeImportacion;
use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Enums\DecisionDuplicados;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\ArchivoDeLista;
use App\Modules\Catalogo\Importacion\CampoDeLista;
use App\Modules\Catalogo\Importacion\ColumnaDeLista;
use App\Modules\Catalogo\Importacion\FilaDeLista;
use App\Modules\Catalogo\Importacion\PlantillaAplicada;
use App\Modules\Catalogo\Importacion\VistaPreviaDeLista;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Inventario\Contracts\ConsultaProveedores;
use App\Modules\Shared\Valores\Pesos;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Subir una lista de productos, ver cómo quedaría (HU-05.1) y qué haría cada
 * fila (HU-05.2). Delgado: la revisión del archivo, el mapeo, el análisis y
 * las decisiones son de sus acciones; lo que se muestra, de ListasSubidas y
 * AnalisisDeLista.
 */
final class ImportarLista extends Component
{
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $archivo = null;

    /** En la URL (?lista=…): se puede recargar o volver a la lista. mount() la vuelve a buscar, acotada a la droguería. */
    #[Locked]
    #[Url(as: 'lista')]
    public ?int $importacionId = null;

    #[Locked]
    public string $nombreArchivo = '';

    /** @var list<string> */
    #[Locked]
    public array $hojas = [];

    public string $hoja = '';

    public string $filaEncabezados = '1';

    /** @var array<string, string> CampoDeLista::value => índice de columna, o vacío */
    public array $mapeo = [];

    public string $categoria = '';

    /** De qué proveedor es la lista, antes de subirla (HU-05.5): su plantilla pone las columnas. */
    public string $proveedor = '';

    #[Locked]
    public string $nombreProveedor = '';

    /** @var array{proveedor: string, hoja: ?string, fila: int, completa: bool, faltan: array<string, string>, nuevas: list<string>, desaparecidas: list<string>, hojaFalta: ?string, categoriaPerdida: ?string, aviso: ?string}|null lo que se señala al aplicar la plantilla */
    #[Locked]
    public ?array $plantilla = null;

    /** @var list<array{indice: int, nombre: string, ejemplo: string}> */
    #[Locked]
    public array $columnas = [];

    /** @var array{filas: list<array<string, mixed>>, hayMas: bool, conErrores: int}|null */
    #[Locked]
    public ?array $vista = null;

    /** Qué hacer con los productos que ya existen (HU-05.2). */
    public string $duplicados = 'actualizar_precio';

    /** @var array<int, string> fila en revisión => id del medicamento elegido */
    public array $eleccion = [];

    /** @var array<int, string> fila en revisión => CUM escrito, si es otro medicamento */
    public array $cumOtro = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('productos.crear') && auth()->user()->can('precios.editar'), 403);
    }

    /** Si la URL trae una lista, se retoma donde iba; si ya no está (cancelada, de otra droguería), se empieza de cero. */
    public function mount(ListasSubidas $listas): void
    {
        if ($this->importacionId === null) {
            return;
        }
        $importacion = $listas->paraContinuar($this->importacionId);
        if ($importacion === null) {
            $this->importacionId = null;

            return;
        }

        $this->nombreArchivo = $importacion->archivo_nombre;
        $this->nombreProveedor = $importacion->proveedor_id === null ? '' : (string) app(ConsultaProveedores::class)->nombre($importacion->proveedor_id);
        // Importándose, importada o deshecha: solo se muestra el resultado; el archivo ya no está.
        if ($importacion->estado->conResultado()) {
            return;
        }
        $this->hojas = $listas->hojas($importacion);
        $this->hoja = (string) $importacion->hoja;
        $this->filaEncabezados = (string) $importacion->fila_encabezados;
        $this->categoria = $importacion->categoria_id === null ? '' : (string) $importacion->categoria_id;
        $this->duplicados = (string) $importacion->duplicados;
        $this->proveedor = $importacion->proveedor_id === null ? '' : (string) $importacion->proveedor_id;
        $mapeo = array_map('strval', $importacion->mapeo ?? []);
        if ($mapeo === [] && $importacion->proveedor_id !== null
            && ($aplicada = $listas->segunPlantilla($importacion, $importacion->proveedor_id)) !== null) {
            $this->aplicarPlantilla($aplicada, directo: false);

            return;
        }
        $this->cargarColumnas(sugerir: $mapeo === []);
        if ($mapeo !== []) {
            $this->mapeo = $mapeo;
        }
    }

    public function updatedArchivo(SubirLista $subir): void
    {
        $this->resetErrorBag();
        $this->validate(['archivo' => ['required', 'file', 'max:'.intdiv(ArchivoDeLista::BYTES_MAXIMOS, 1024)]], [
            'archivo.max' => 'El archivo pasa de 5 MB.',
            'archivo.required' => 'Elija un archivo.',
            'archivo.file' => 'Elija un archivo.',
        ]);

        try {
            $importacion = $subir->handle(
                $this->archivo->getRealPath(),
                $this->archivo->getClientOriginalName(),
                (int) auth()->id(),
                $this->proveedor === '' ? null : (int) $this->proveedor,
            );
        } catch (ListaRechazada $rechazo) {
            $this->addError($rechazo->campo === 'proveedor' ? 'proveedor' : 'archivo', $rechazo->getMessage());

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('archivo', $negado->getMessage());

            return;
        } finally {
            $this->borrarTemporal();
        }

        $listas = app(ListasSubidas::class);
        $this->importacionId = $importacion->id;
        $this->nombreArchivo = $importacion->archivo_nombre;
        $this->nombreProveedor = $importacion->proveedor_id === null ? '' : (string) app(ConsultaProveedores::class)->nombre($importacion->proveedor_id);
        $this->hoja = (string) $importacion->hoja;
        $this->filaEncabezados = '1';
        $this->mapeo = [];
        $this->hojas = $listas->hojas($importacion);

        $aplicada = $importacion->proveedor_id === null ? null : $listas->segunPlantilla($importacion, $importacion->proveedor_id);
        if ($aplicada === null) {
            $this->cargarColumnas(sugerir: true);

            return;
        }
        $this->aplicarPlantilla($aplicada, directo: true);
    }

    /** El proveedor de una lista que ya se subió (HU-05.5): su plantilla, si tiene, sin ir sola a la vista previa. */
    public function updatedProveedor(ElegirProveedorDeLista $elegir, ListasSubidas $listas): void
    {
        if ($this->importacionId === null) {
            return;
        }
        $this->resetErrorBag();
        $proveedorId = $this->proveedor === '' ? null : (int) $this->proveedor;
        try {
            $elegir->handle($this->importacionId, $proveedorId, (int) auth()->id());
            $importacion = $listas->borrador($this->importacionId);
        } catch (ListaRechazada $rechazo) {
            $this->addError('proveedor', $rechazo->getMessage());

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('proveedor', $negado->getMessage());

            return;
        }
        $this->nombreProveedor = $proveedorId === null ? '' : (string) app(ConsultaProveedores::class)->nombre($proveedorId);
        $aplicada = $proveedorId === null ? null : $listas->segunPlantilla($importacion, $proveedorId);
        if ($aplicada === null) {
            $this->plantilla = null;

            return;
        }
        $this->aplicarPlantilla($aplicada, directo: false);
    }

    public function updatedHoja(): void
    {
        $this->volverAColumnas();
    }

    public function updatedFilaEncabezados(): void
    {
        $this->volverAColumnas();
    }

    public function updatedMapeo(): void
    {
        $this->vista = null;
        // Cambiado a mano, ya no es «como en la última lista»; lo que falta se sigue señalando.
        if ($this->plantilla !== null && $this->plantilla['completa']) {
            $this->plantilla = null;
        }
    }

    public function updatedCategoria(): void
    {
        $this->vista = null;
    }

    public function verVistaPrevia(MapearLista $mapear): void
    {
        $this->resetErrorBag();
        if ($this->importacionId === null) {
            return;
        }

        try {
            $vista = $mapear->handle(
                $this->importacionId,
                $this->hoja,
                (int) $this->filaEncabezados,
                $this->mapeo,
                $this->categoria === '' ? null : (int) $this->categoria,
                (int) auth()->id(),
            );
        } catch (ListaRechazada $rechazo) {
            $this->vista = null;
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('archivo', $negado->getMessage());

            return;
        }

        $this->vista = [
            'filas' => array_map(self::paraMostrar(...), $vista->filas),
            'hayMas' => $vista->hayMas,
            'conErrores' => $vista->conErrores(),
        ];
    }

    /** Analiza la lista completa en la cola (HU-05.2). */
    public function analizar(AnalizarLista $analizar): void
    {
        $this->resetErrorBag();
        if ($this->importacionId === null) {
            return;
        }
        try {
            $analizar->handle($this->importacionId, (int) auth()->id());
        } catch (ListaRechazada $rechazo) {
            $this->addError($rechazo->campo, $rechazo->getMessage());
        } catch (AuthorizationException $negado) {
            $this->addError('archivo', $negado->getMessage());
        }
    }

    public function updatedDuplicados(DecidirDuplicados $decidir): void
    {
        $this->resetErrorBag();
        $decision = DecisionDuplicados::tryFrom($this->duplicados);
        if ($decision === null || $this->importacionId === null) {
            return;
        }
        try {
            $decidir->handle($this->importacionId, $decision, (int) auth()->id());
        } catch (ListaRechazada $rechazo) {
            $this->addError('duplicados', $rechazo->getMessage());
        }
    }

    /** Una fila en revisión: es uno de los parecidos, no es ninguno, o no se importa. */
    public function resolver(int $filaId, string $decision, ResolverFilaEnRevision $resolver): void
    {
        $this->resetErrorBag();
        if ($this->importacionId === null) {
            return;
        }
        $cual = match ($decision) {
            ResolverFilaEnRevision::ES_EL_MAESTRO => $this->eleccion[$filaId] ?? null,
            ResolverFilaEnRevision::ES_OTRO_MEDICAMENTO => $this->cumOtro[$filaId] ?? null,
            default => null,
        };
        try {
            $resolver->handle($this->importacionId, $filaId, $decision, is_string($cual) && $cual !== '' ? $cual : null, (int) auth()->id());
            unset($this->eleccion[$filaId], $this->cumOtro[$filaId]);
        } catch (ListaRechazada $rechazo) {
            $this->addError("revision.{$filaId}", $rechazo->getMessage());
        } catch (AuthorizationException $negado) {
            $this->addError("revision.{$filaId}", $negado->getMessage());
        }
    }

    /** Confirma la lista analizada, o reanuda una importación detenida (HU-05.3). */
    public function importar(ConfirmarImportacion $confirmar): void
    {
        $this->resetErrorBag();
        if ($this->importacionId === null) {
            return;
        }
        try {
            $confirmar->handle($this->importacionId, (int) auth()->id());
        } catch (ListaRechazada $rechazo) {
            $this->addError('importar', $rechazo->getMessage());
        } catch (AuthorizationException $negado) {
            $this->addError('importar', $negado->getMessage());
        }
    }

    /** Deshace la importación en las 24 horas siguientes, o reanuda una reversión detenida (HU-05.4). */
    public function deshacer(DeshacerImportacion $deshacer): void
    {
        $this->resetErrorBag();
        if ($this->importacionId === null) {
            return;
        }
        try {
            $deshacer->handle($this->importacionId, (int) auth()->id());
        } catch (ListaRechazada $rechazo) {
            $this->addError('deshacer', $rechazo->getMessage());
        } catch (AuthorizationException $negado) {
            $this->addError('deshacer', $negado->getMessage());
        }
    }

    /** El reporte de la importación, fila por fila (HU-05.3, RF05-05). */
    public function descargarReporte(ReporteDeImportacion $reporte, AnalisisDeLista $analisis): ?StreamedResponse
    {
        $importacion = $this->importacionId === null ? null : $analisis->importacion($this->importacionId);
        if ($importacion === null || ! $importacion->estado->conResultado() || $importacion->estado === EstadoImportacion::Importando) {
            return null;
        }
        $nombre = 'reporte-'.pathinfo($importacion->archivo_nombre, PATHINFO_FILENAME).'.xlsx';

        return response()->streamDownload(function () use ($reporte, $importacion): void {
            $temporal = (string) tempnam(sys_get_temp_dir(), 'reporte');
            try {
                $reporte->xlsx($importacion->id, $temporal);
                readfile($temporal);
            } finally {
                if (is_file($temporal)) {
                    unlink($temporal);
                }
            }
        }, $nombre, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function cancelar(CancelarImportacion $cancelar): void
    {
        if ($this->importacionId !== null) {
            $cancelar->handle($this->importacionId, (int) auth()->id());
        }
        $this->reset();
    }

    /**
     * La subida temporal de Livewire ya se copió (o se rechazó): no se queda
     * en el servidor. Livewire deja además un .json con el nombre original;
     * también se borra.
     */
    private function borrarTemporal(): void
    {
        if ($this->archivo instanceof TemporaryUploadedFile) {
            $this->archivo->delete();
            Storage::disk(FileUploadConfiguration::disk())->delete(FileUploadConfiguration::path($this->archivo->getFilename().'.json'));
        }
        $this->archivo = null;
    }

    /**
     * Otra hoja u otra fila de encabezados: con proveedor, su plantilla otra
     * vez sobre lo elegido (sin ir sola a la vista previa); sin él, la
     * sugerencia por los nombres de siempre.
     */
    private function volverAColumnas(): void
    {
        $listas = app(ListasSubidas::class);
        $proveedorId = $this->proveedor === '' ? null : (int) $this->proveedor;
        try {
            $importacion = $listas->borrador((int) $this->importacionId);
        } catch (ListaRechazada $rechazo) {
            $this->addError('archivo', $rechazo->getMessage());

            return;
        }
        $aplicada = $proveedorId === null || ! in_array($this->hoja, $this->hojas, true) || ! ctype_digit($this->filaEncabezados)
            ? null
            : $listas->segunPlantilla($importacion, $proveedorId, $this->hoja, (int) $this->filaEncabezados);
        if ($aplicada === null) {
            $this->plantilla = null;
            $this->cargarColumnas(sugerir: true);

            return;
        }
        $this->aplicarPlantilla($aplicada, directo: false);
    }

    /**
     * Las columnas que dice la plantilla del proveedor (HU-05.5). Si todo
     * calza y `directo`, a la vista previa; si no, se señala qué falta, qué
     * es nuevo o ya no está, y la persona lo asigna: no se adivina, tampoco
     * con los sinónimos. Las columnas ya vienen leídas.
     */
    private function aplicarPlantilla(PlantillaAplicada $aplicada, bool $directo): void
    {
        $this->resetErrorBag();
        $this->vista = null;
        $this->hoja = $aplicada->hoja;
        $this->filaEncabezados = (string) $aplicada->filaEncabezados;
        $this->columnas = array_map(fn (ColumnaDeLista $columna): array => [
            'indice' => $columna->indice,
            'nombre' => $columna->nombre(),
            'ejemplo' => $columna->ejemplo,
        ], $aplicada->columnas);
        $this->mapeo = array_map('strval', $aplicada->mapeo);
        $this->categoria = $aplicada->categoriaId === null ? '' : (string) $aplicada->categoriaId;

        $faltan = [];
        foreach ($aplicada->faltan as $campo => ['encabezado' => $encabezado, 'motivo' => $motivo]) {
            $etiqueta = CampoDeLista::from($campo)->etiqueta();
            $mensaje = match ($motivo) {
                PlantillaAplicada::REPETIDA => "Hay más de una columna «{$encabezado}»: elija cuál es.",
                PlantillaAplicada::SIN_ENCABEZADO => 'En la lista anterior su columna no tenía encabezado: elíjala.',
                default => "Ya no está la columna «{$encabezado}»: elija cuál es.",
            };
            $faltan[$etiqueta] = $mensaje;
            $this->addError("mapeo.{$campo}", $mensaje);
        }
        $this->plantilla = [
            'proveedor' => $aplicada->proveedor,
            'hoja' => count($this->hojas) > 1 ? $aplicada->hoja : null,
            'fila' => $aplicada->filaEncabezados,
            'completa' => $aplicada->completa(),
            'faltan' => $faltan,
            'nuevas' => $aplicada->nuevas,
            'desaparecidas' => $aplicada->desaparecidas,
            'hojaFalta' => $aplicada->hojaFalta,
            'categoriaPerdida' => $aplicada->categoriaPerdida,
            'aviso' => $aplicada->aviso,
        ];

        if ($directo && $aplicada->completa()) {
            $this->verVistaPrevia(app(MapearLista::class));
        }
    }

    /** @return array<int, string> los proveedores de las listas recientes, activos o no */
    private function nombresDeProveedores(ListasSubidas $listas): array
    {
        $proveedores = app(ConsultaProveedores::class);
        $nombres = [];
        foreach ($listas->recientes()->pluck('proveedor_id')->filter()->unique() as $id) {
            $nombres[(int) $id] = (string) $proveedores->nombre((int) $id);
        }

        return $nombres;
    }

    private function cargarColumnas(bool $sugerir): void
    {
        $this->resetErrorBag();
        $this->vista = null;
        $this->columnas = [];
        if ($this->importacionId === null) {
            return;
        }

        $listas = app(ListasSubidas::class);
        try {
            $importacion = $listas->borrador($this->importacionId);
            if (! in_array($this->hoja, $this->hojas, true)) {
                throw ListaRechazada::dato('hoja', 'Elija una de las hojas del archivo.');
            }
            $columnas = $listas->columnas($importacion, $this->hoja, (int) $this->filaEncabezados);
        } catch (ListaRechazada $rechazo) {
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return;
        }

        $this->columnas = array_map(fn (ColumnaDeLista $columna): array => [
            'indice' => $columna->indice,
            'nombre' => $columna->nombre(),
            'ejemplo' => $columna->ejemplo,
        ], $columnas);

        if ($sugerir) {
            $this->mapeo = array_map('strval', ListasSubidas::sugerencia($columnas));
        }
    }

    /** @return array<string, mixed> */
    private static function paraMostrar(FilaDeLista $fila): array
    {
        $celdas = [];
        foreach (CampoDeLista::cases() as $campo) {
            $valor = $fila->valor($campo);
            $celdas[$campo->value] = match (true) {
                $valor === null => $fila->originales[$campo->value] ?? '',
                $campo === CampoDeLista::CodigoBarras => Gtin::legible($valor),
                $campo === CampoDeLista::Precio => Pesos::desde($valor)->paraLeer(),
                default => $valor,
            };
        }

        return ['numero' => $fila->numero, 'celdas' => $celdas, 'errores' => $fila->errores];
    }

    public function render(CategoriasParaProductos $categorias, AnalisisDeLista $analisis, ReporteDeImportacion $reporte, ListasSubidas $listas): View
    {
        $importacion = $this->importacionId === null ? null : $analisis->importacion($this->importacionId);
        $estado = $importacion?->estado;
        $analizada = $estado === EstadoImportacion::Analizada;
        if ($importacion !== null) {
            $this->duplicados = (string) $importacion->duplicados;
        }

        // Lo que manda el navegador puede no ser texto: solo cuenta lo que es una columna.
        $asignados = array_keys(array_filter($this->mapeo, fn (mixed $columna): bool => is_string($columna) && $columna !== ''));

        return view('catalogo::livewire.importar-lista', [
            'campos' => CampoDeLista::cases(),
            'asignados' => array_values(array_filter(CampoDeLista::cases(), fn (CampoDeLista $campo): bool => in_array($campo->value, $asignados, true))),
            'categorias' => $categorias->todas(),
            'filasVistaPrevia' => VistaPreviaDeLista::FILAS,
            'estado' => $estado,
            'filasAnalizadas' => (int) ($importacion?->filas_analizadas ?? 0),
            'errorAnalisis' => $importacion?->error_analisis,
            'resumen' => $analizada ? $analisis->resumen($importacion->id) : null,
            'enRevision' => $analizada ? $analisis->filas($importacion->id, AccionDeFila::Revisar) : collect(),
            'conError' => $analizada ? $analisis->filas($importacion->id, AccionDeFila::Error) : collect(),
            'acciones' => AccionDeFila::cases(),
            'decisiones' => DecisionDuplicados::cases(),
            'filasPorLista' => AnalisisDeLista::FILAS_POR_LISTA,
            // Detenida sin error (el worker no vuelve): también se ofrece reanudarla.
            'errorImportacion' => $importacion?->error_importacion
                ?? ($estado === EstadoImportacion::Importando && $importacion->importacionDetenida() ? 'La importación no avanza hace más de diez minutos. Puede reanudarla: sigue donde iba, sin repetir filas. Si vuelve a pasar, avise al desarrollador.' : null),
            'enImportacion' => $estado?->conResultado() ?? false,
            // El resumen, solo al terminar: mientras importa, la pantalla se refresca cada dos segundos.
            'importacion' => in_array($estado, [EstadoImportacion::Importada, EstadoImportacion::Deshecha], true) ? $reporte->resumen($importacion->id) : null,
            'filasConResultado' => $estado === EstadoImportacion::Importando ? $analisis->conResultado($importacion->id) : 0,
            // Solo si dejó algo que deshacer: la acción también lo exige.
            'puedeDeshacer' => $importacion !== null && $importacion->sePuedeDeshacer() && $reporte->resumenDeshacer($importacion->id)['total'] > 0,
            'plazoParaDeshacer' => $importacion?->terminado_at?->addHours(Importacion::PLAZO_PARA_DESHACER),
            'errorDeshacer' => $importacion?->error_deshacer
                ?? ($estado === EstadoImportacion::Deshaciendo && $importacion->importacionDetenida() ? 'Deshacer la importación no avanza hace más de diez minutos. Puede reanudarlo: sigue donde iba, sin repetir filas. Si vuelve a pasar, avise al desarrollador.' : null),
            'deshacer' => in_array($estado, [EstadoImportacion::Deshaciendo, EstadoImportacion::Deshecha], true) ? $reporte->resumenDeshacer($importacion->id) : null,
            'recientes' => $importacion === null ? $listas->recientes() : collect(),
            'proveedores' => $importacion === null || $estado?->editable() ? app(ConsultaProveedores::class)->activos() : [],
            'nombresDeProveedores' => $importacion === null ? $this->nombresDeProveedores($listas) : [],
            'totalFilas' => $importacion === null ? 0 : (int) $importacion->filas_analizadas,
        ])->layout('components.layouts.panel', ['titulo' => 'Importar una lista de productos']);
    }
}
