<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\CrearReferenciaLocal as Crear;
use App\Modules\Catalogo\Data\DatosReferenciaLocal;
use App\Modules\Catalogo\Exceptions\ReferenciaLocalRechazada;
use App\Modules\Shared\Enums\CondicionVenta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * El formulario de una referencia local del maestro (HU-03.6). El regente
 * copia del empaque y del registro sanitario lo que diría el INVIMA, y la
 * clasifica de una vez: no pasa por la cola.
 */
final class CrearReferenciaLocal extends Component
{
    public string $nombreComercial = '';

    public string $principioActivo = '';

    public string $concentracion = '';

    public string $formaFarmaceutica = '';

    public string $viaAdministracion = '';

    public string $presentacionComercial = '';

    public string $titular = '';

    public string $registroSanitario = '';

    public string $venceRegistro = '';

    public string $cumInvima = '';

    public string $condicion = '';

    /** «si» o «no»; vacío obliga a decidirlo. */
    public string $cadenaFrio = '';

    public string $precioMaximo = '';

    public string $motivo = '';

    /** El regente confirma que es otra presentación de un registro que ya está en el maestro. */
    public bool $otraPresentacion = false;

    /** La casilla aparece solo cuando la acción pidió confirmarlo. */
    #[Locked]
    public bool $pideConfirmar = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('maestro.clasificar'), 403);
    }

    public function crear(Crear $crear): void
    {
        $this->resetErrorBag();

        $condicion = CondicionVenta::tryFrom($this->condicion);
        if ($condicion === null) {
            $this->addError('condicion', 'Elija cómo se vende.');
        }
        if (! in_array($this->cadenaFrio, ['si', 'no'], true)) {
            $this->addError('cadenaFrio', 'Diga si necesita cadena de frío.');
        }
        if ($condicion === null || ! in_array($this->cadenaFrio, ['si', 'no'], true)) {
            return;
        }

        try {
            $local = $crear->handle(new DatosReferenciaLocal(
                nombreComercial: $this->nombreComercial,
                principioActivo: $this->principioActivo,
                concentracion: $this->concentracion,
                formaFarmaceutica: $this->formaFarmaceutica,
                viaAdministracion: $this->viaAdministracion,
                presentacionComercial: $this->presentacionComercial,
                titular: $this->titular,
                registroSanitario: $this->registroSanitario,
                venceRegistro: $this->venceRegistro,
                cumInvima: $this->cumInvima,
                condicion: $condicion,
                requiereCadenaFrio: $this->cadenaFrio === 'si',
                precioMaximo: $this->precioMaximo,
                motivo: $this->motivo,
                otraPresentacionDelMismoRegistro: $this->pideConfirmar && $this->otraPresentacion,
            ), (int) auth()->id(), now()->toDateTimeImmutable());
        } catch (ReferenciaLocalRechazada $rechazo) {
            $this->addError(self::CAMPOS[$rechazo->campo] ?? 'nombreComercial', $rechazo->getMessage());
            $this->pideConfirmar = $this->pideConfirmar || $rechazo->pideConfirmacion;

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('nombreComercial', $negado->getMessage());

            return;
        }

        session()->flash('aviso', "«{$local->nombre_comercial}» quedó en el maestro de esta droguería: ya se puede activar como producto y recibir.");
        $this->redirectRoute('panel.maestro.locales');
    }

    /** Del nombre del dato en la acción al campo del formulario. */
    private const CAMPOS = [
        'nombre_comercial' => 'nombreComercial',
        'principio_activo' => 'principioActivo',
        'concentracion' => 'concentracion',
        'forma_farmaceutica' => 'formaFarmaceutica',
        'via_administracion' => 'viaAdministracion',
        'presentacion_comercial' => 'presentacionComercial',
        'titular_registro' => 'titular',
        'registro_sanitario' => 'registroSanitario',
        'vence_registro' => 'venceRegistro',
        'cum_invima' => 'cumInvima',
        'precio_maximo' => 'precioMaximo',
        'motivo' => 'motivo',
    ];

    public function render(): View
    {
        return view('catalogo::livewire.crear-referencia-local', ['condiciones' => CondicionVenta::cases()])
            ->layout('components.layouts.panel', ['titulo' => 'Crear una referencia local']);
    }
}
