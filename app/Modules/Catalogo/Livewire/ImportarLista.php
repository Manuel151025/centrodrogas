<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\CancelarImportacion;
use App\Modules\Catalogo\Actions\MapearLista;
use App\Modules\Catalogo\Actions\SubirLista;
use App\Modules\Catalogo\Consultas\CategoriasParaProductos;
use App\Modules\Catalogo\Consultas\ListasSubidas;
use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\ArchivoDeLista;
use App\Modules\Catalogo\Importacion\CampoDeLista;
use App\Modules\Catalogo\Importacion\ColumnaDeLista;
use App\Modules\Catalogo\Importacion\FilaDeLista;
use App\Modules\Catalogo\Importacion\VistaPreviaDeLista;
use App\Modules\Shared\Valores\Pesos;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Subir una lista de productos y ver cómo quedaría (HU-05.1). Delgado: la
 * revisión del archivo, el mapeo y la vista previa son de SubirLista,
 * MapearLista y ListasSubidas.
 */
final class ImportarLista extends Component
{
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $archivo = null;

    #[Locked]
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

    /** @var list<array{indice: int, nombre: string, ejemplo: string}> */
    #[Locked]
    public array $columnas = [];

    /** @var array{filas: list<array<string, mixed>>, hayMas: bool, conErrores: int}|null */
    #[Locked]
    public ?array $vista = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('productos.crear') && auth()->user()->can('precios.editar'), 403);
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
            $importacion = $subir->handle($this->archivo->getRealPath(), $this->archivo->getClientOriginalName(), (int) auth()->id());
        } catch (ListaRechazada $rechazo) {
            $this->addError('archivo', $rechazo->getMessage());

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('archivo', $negado->getMessage());

            return;
        } finally {
            $this->borrarTemporal();
        }

        $this->importacionId = $importacion->id;
        $this->nombreArchivo = $importacion->archivo_nombre;
        $this->hoja = (string) $importacion->hoja;
        $this->filaEncabezados = '1';
        $this->mapeo = [];
        $this->hojas = app(ListasSubidas::class)->hojas($importacion);
        $this->cargarColumnas(sugerir: true);
    }

    public function updatedHoja(): void
    {
        $this->cargarColumnas(sugerir: true);
    }

    public function updatedFilaEncabezados(): void
    {
        $this->cargarColumnas(sugerir: true);
    }

    public function updatedMapeo(): void
    {
        $this->vista = null;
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

    public function render(CategoriasParaProductos $categorias): View
    {
        // Lo que manda el navegador puede no ser texto: solo cuenta lo que es una columna.
        $asignados = array_keys(array_filter($this->mapeo, fn (mixed $columna): bool => is_string($columna) && $columna !== ''));

        return view('catalogo::livewire.importar-lista', [
            'campos' => CampoDeLista::cases(),
            'asignados' => array_values(array_filter(CampoDeLista::cases(), fn (CampoDeLista $campo): bool => in_array($campo->value, $asignados, true))),
            'categorias' => $categorias->todas(),
            'filasVistaPrevia' => VistaPreviaDeLista::FILAS,
        ])->layout('components.layouts.panel', ['titulo' => 'Importar una lista de productos']);
    }
}
