<?php

use App\Modules\Identidad\Actions\ObtenerDocumentoAceptado;
use App\Modules\Identidad\Actions\RegistrarConsentimiento;
use App\Modules\Identidad\Consultas\DocumentosLegales;
use App\Modules\Identidad\Enums\TipoConsentimiento;
use App\Modules\Identidad\Exceptions\ConsentimientoInmutable;
use App\Modules\Identidad\Exceptions\DocumentoLegalAlterado;
use App\Modules\Identidad\Exceptions\DocumentoLegalNoEncontrado;
use App\Modules\Identidad\Models\User;
use Illuminate\Support\Facades\File;

/*
 * RF01-06 y RF01-07: cada consentimiento guarda la versión y el hash del texto
 * aceptado, y con eso se reconstruye exactamente qué aceptó cada usuario.
 */

beforeEach(function () {
    $this->legales = sys_get_temp_dir().'/centrodrogas-legales-'.bin2hex(random_bytes(6));
    app()->instance(DocumentosLegales::class, new DocumentosLegales($this->legales));
    enDrogueria();
});

afterEach(fn () => File::deleteDirectory($this->legales));

function publicarDocumentoLegal(string $directorio, TipoConsentimiento $tipo, string $version, string $texto): void
{
    File::ensureDirectoryExists("{$directorio}/{$tipo->value}");
    File::put("{$directorio}/{$tipo->value}/{$version}.md", $texto);
}

it('reconstruye el texto exacto que aceptó cada usuario, aunque después se publique otra versión', function () {
    $version10 = "Términos 1.0: entregamos a domicilio en Florencia.\n";
    $version11 = "Términos 1.1: entregamos a domicilio en Florencia y en Morelia.\n";
    $ana = User::factory()->create();
    $beto = User::factory()->create();

    publicarDocumentoLegal($this->legales, TipoConsentimiento::Terminos, '1.0', $version10);
    app(RegistrarConsentimiento::class)->handle($ana, TipoConsentimiento::Terminos, '190.25.0.10', 'Mozilla/5.0 (Android)');

    publicarDocumentoLegal($this->legales, TipoConsentimiento::Terminos, '1.1', $version11);
    app(RegistrarConsentimiento::class)->handle($beto, TipoConsentimiento::Terminos, '190.25.0.11', 'Mozilla/5.0 (iPhone)');

    // Meses después, una auditoría pregunta qué aceptó cada uno.
    $deAna = $ana->consentimientos()->sole();
    $deBeto = $beto->consentimientos()->sole();

    expect($deAna->version_documento)->toBe('1.0')
        ->and($deAna->hash_texto)->toBe(hash('sha256', $version10))
        ->and($deAna->ip)->toBe('190.25.0.10')
        ->and(app(ObtenerDocumentoAceptado::class)->handle($deAna)->texto)->toBe($version10)
        ->and($deBeto->version_documento)->toBe('1.1')
        ->and(app(ObtenerDocumentoAceptado::class)->handle($deBeto)->texto)->toBe($version11);
});

it('la versión vigente es la más alta, comparada como versión: 1.10 va después de 1.9', function () {
    publicarDocumentoLegal($this->legales, TipoConsentimiento::DatosPersonales, '1.9', "Política 1.9\n");
    publicarDocumentoLegal($this->legales, TipoConsentimiento::DatosPersonales, '1.10', "Política 1.10\n");

    $consentimiento = app(RegistrarConsentimiento::class)->handle(User::factory()->create(), TipoConsentimiento::DatosPersonales);

    expect($consentimiento->version_documento)->toBe('1.10');
});

it('detecta si el texto de una versión ya aceptada se editó después', function () {
    publicarDocumentoLegal($this->legales, TipoConsentimiento::DatosSalud, '1.0', "Autorizo el tratamiento de mi fórmula.\n");
    $consentimiento = app(RegistrarConsentimiento::class)->handle(User::factory()->create(), TipoConsentimiento::DatosSalud);

    publicarDocumentoLegal($this->legales, TipoConsentimiento::DatosSalud, '1.0', "Autorizo el tratamiento de mi fórmula y su uso comercial.\n");

    expect(fn () => app(ObtenerDocumentoAceptado::class)->handle($consentimiento->fresh()))
        ->toThrow(DocumentoLegalAlterado::class);
});

it('el mismo texto da el mismo hash con fin de línea de Windows o de Linux', function () {
    publicarDocumentoLegal($this->legales, TipoConsentimiento::Terminos, '1.0', "Línea uno\r\nLínea dos\r\n");
    $consentimiento = app(RegistrarConsentimiento::class)->handle(User::factory()->create(), TipoConsentimiento::Terminos);

    // El mismo archivo, como queda en el servidor con fin de línea de Linux.
    publicarDocumentoLegal($this->legales, TipoConsentimiento::Terminos, '1.0', "Línea uno\nLínea dos\n");

    expect(app(ObtenerDocumentoAceptado::class)->handle($consentimiento->fresh())->texto)->toBe("Línea uno\nLínea dos\n");
});

it('la evidencia de un consentimiento no se modifica ni se borra; la revocación sí se registra', function () {
    publicarDocumentoLegal($this->legales, TipoConsentimiento::Marketing, '1.0', "Acepto recibir ofertas.\n");
    $consentimiento = app(RegistrarConsentimiento::class)->handle(User::factory()->create(), TipoConsentimiento::Marketing);

    expect(fn () => $consentimiento->fresh()->update(['version_documento' => '2.0']))->toThrow(ConsentimientoInmutable::class)
        ->and(fn () => $consentimiento->fresh()->update(['hash_texto' => str_repeat('0', 64)]))->toThrow(ConsentimientoInmutable::class)
        ->and(fn () => $consentimiento->fresh()->delete())->toThrow(ConsentimientoInmutable::class);

    $revocacion = $consentimiento->fresh();
    $revocacion->revocado_at = now();
    $revocacion->save();

    expect($consentimiento->fresh()->revocado_at)->not->toBeNull()
        ->and($consentimiento->fresh()->version_documento)->toBe('1.0');
});

it('sin documento publicado no se registra el consentimiento', function () {
    expect(fn () => app(RegistrarConsentimiento::class)->handle(User::factory()->create(), TipoConsentimiento::Terminos))
        ->toThrow(DocumentoLegalNoEncontrado::class);
});
