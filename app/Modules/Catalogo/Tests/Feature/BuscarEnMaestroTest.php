<?php

use App\Modules\Catalogo\Actions\ImportarMaestroInvima;
use App\Modules\Catalogo\Consultas\BuscarEnMaestro;
use App\Modules\Catalogo\Consultas\IndiceDePalabras;
use App\Modules\Catalogo\Consultas\TextoDeBusqueda;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use Illuminate\Support\Facades\DB;

/*
 * Buscar en el maestro tolerando errores (HU-03.3, RF03-05), sobre el índice
 * de palabras que mantienen el modelo y la importación.
 */

beforeEach(function () {
    $crear = fn (string $nombre, string $principio, string $concentracion, string $laboratorio = 'Genfar', array $mas = []) => CatalogoMaestro::factory()->create([
        'nombre_comercial' => $nombre, 'principio_activo' => $principio, 'concentracion' => $concentracion, 'laboratorio' => $laboratorio, ...$mas,
    ]);

    $this->acetaminofen500 = $crear('ACETAMINOFEN 500 MG TABLETAS', 'ACETAMINOFEN', '500 mg', 'Genfar', ['codigo_atc' => 'N02BE01']);
    $this->conCafeina = $crear('ACETAMINOFEN500MG+CAFEINA 65MG FORTE', 'ACETAMINOFEN + CAFEINA', '500 mg + 65 mg', 'Tecnoquimicas');
    $this->jarabe = $crear('ACETAMINOFEN JARABE 150 MG/5 ML', 'ACETAMINOFEN', '150 mg / 5 ML', 'La Santé');
    $this->losartan50 = $crear('LOSARTAN 50 MG', 'LOSARTAN POTASICO', '50 mg', 'Genfar');
    $this->losartan100 = $crear('LOSARTAN 100 MG', 'LOSARTAN POTASICO', '100 mg', 'Mk');
    $this->ibuprofeno = $crear('IBUPROFENO 400 MG', 'IBUPROFENO', '400 mg', 'Mk');

    $this->buscar = fn (string $texto) => app(BuscarEnMaestro::class)->buscar($texto)->pluck('id')->all();
});

it('«acetaminofen 500», sin tilde, trae las presentaciones de 500 y no la de 150', function () {
    $encontrados = ($this->buscar)('acetaminofen 500');

    expect($encontrados)->toContain($this->acetaminofen500->id, $this->conCafeina->id)
        ->not->toContain($this->jarabe->id, $this->losartan50->id);
});

it('con tilde, en minúsculas o con espacios de más es lo mismo', function () {
    expect(($this->buscar)('  Acetaminofén   500 '))->toEqual(($this->buscar)('ACETAMINOFEN 500'));
});

it('un error de una letra («losartn») encuentra el losartán, entre los primeros cinco', function () {
    $encontrados = ($this->buscar)('losartn');

    expect(array_slice($encontrados, 0, 5))->toContain($this->losartan50->id, $this->losartan100->id);
});

it('a igual parecido, primero lo que tiene las palabras en el nombre comercial', function () {
    $marca = CatalogoMaestro::factory()->create(['nombre_comercial' => 'AAA DOLOFEN', 'principio_activo' => 'IBUPROFENO', 'concentracion' => '400 mg', 'laboratorio' => 'Mk']);

    expect(($this->buscar)('ibuprofeno 400'))->toBe([$this->ibuprofeno->id, $marca->id]);
});

it('lo que se está escribiendo todavía («acetam») ya encuentra', function () {
    expect(($this->buscar)('acetam'))->toContain($this->acetaminofen500->id, $this->jarabe->id);
});

it('el laboratorio afina: «losartan genfar» no trae el de MK', function () {
    expect(($this->buscar)('losartan genfar'))->toBe([$this->losartan50->id]);
});

it('un CUM exacto trae solo esa referencia', function () {
    expect(($this->buscar)($this->ibuprofeno->cum))->toBe([$this->ibuprofeno->id]);
});

it('los números no se aproximan: 50 mg no es 500 mg', function () {
    expect(($this->buscar)('losartan 50'))->toBe([$this->losartan50->id])
        ->and(($this->buscar)('acetaminofen 50'))->toBe([]);
});

it('un parecido a medias no basta: «ibuproxam» no es ibuprofeno', function () {
    expect(($this->buscar)('ibuproxam'))->toBe([]);
});

it('en una palabra corta no se toleran errores: «ureo» no es urea', function () {
    CatalogoMaestro::factory()->create(['nombre_comercial' => 'CREMA HIDRATANTE', 'principio_activo' => 'UREA', 'concentracion' => '10 %']);

    expect(app(BuscarEnMaestro::class)->buscar('urea'))->toHaveCount(1)
        ->and(($this->buscar)('ureo'))->toBe([]);
});

it('normaliza como escribe el INVIMA: sin tildes y con los números separados de las letras', function () {
    expect(TextoDeBusqueda::palabras('Acetaminofén Niño'))->toBe(['ACETAMINOFEN', 'NINO'])
        ->and(TextoDeBusqueda::palabras('ACETAMINOFEN500MG+CAFEINA'))->toBe(['ACETAMINOFEN', '500', 'MG', 'CAFEINA']);
});

it('encuentra un número que solo está pegado al nombre', function () {
    $pegado = CatalogoMaestro::factory()->create(['nombre_comercial' => 'DOLEX500 TABLETAS', 'principio_activo' => 'PARACETAMOL', 'concentracion' => null]);

    expect(($this->buscar)('dolex 500'))->toBe([$pegado->id]);
});

it('busca en lo que nombra el producto: un nombre registrado que dice la indicación se encuentra por su nombre', function () {
    // Así registra el INVIMA algunas marcas. En el panel es encontrar un producto
    // por su nombre; en la tienda pública este buscador no se usa (doc 03, M06).
    $conIndicacion = CatalogoMaestro::factory()->create(['nombre_comercial' => 'ANTIGRIPAL FORTE GRIPA', 'principio_activo' => 'ACETAMINOFEN + FENILEFRINA']);

    expect(($this->buscar)('gripa'))->toBe([$conIndicacion->id]);
});

it('una palabra que no está en ningún producto no trae nada por sí sola: «:dataset»', function (string $sintoma) {
    expect(($this->buscar)($sintoma))->toBe([]);
})->with(['dolor de cabeza', 'para la fiebre', 'presión alta']);

it('cada palabra escrita tiene que estar: una que no está en ningún producto deja la búsqueda en cero', function () {
    // Ignorarla haría que «dolor de cabeza» trajera una marca DOLOR… por «dolor».
    CatalogoMaestro::factory()->create(['nombre_comercial' => 'DOLORAN POMADA', 'principio_activo' => 'DICLOFENACO']);

    expect(($this->buscar)('acetaminofen 500 caja'))->toBe([])
        ->and(($this->buscar)('dolor de cabeza'))->toBe([]);
});

it('tolera un error en la segunda letra («lsoartan»), no en la primera', function () {
    expect(($this->buscar)('lsoartan'))->toContain($this->losartan50->id)
        ->and(($this->buscar)('kosartan'))->toBe([]);
});

it('«vitamina b12» busca B12 entero, no cualquier cosa con 12', function () {
    $b12 = CatalogoMaestro::factory()->create(['nombre_comercial' => 'VITAMINA B12 AMPOLLAS', 'principio_activo' => 'CIANOCOBALAMINA', 'concentracion' => '1 mg']);
    CatalogoMaestro::factory()->create(['nombre_comercial' => 'VITAMINA C 12 TABLETAS', 'principio_activo' => 'ACIDO ASCORBICO', 'concentracion' => '500 mg']);

    expect(($this->buscar)('vitamina b12'))->toBe([$b12->id]);
});

it('la forma farmacéutica afina, aunque no esté en el nombre: «acetaminofen suspension»', function () {
    $this->jarabe->fresh()->update(['forma_farmaceutica' => 'SUSPENSION ORAL']);

    expect(($this->buscar)('acetaminofen suspension'))->toBe([$this->jarabe->id]);
});

it('el CUM con espacios, o el comienzo del expediente, también encuentra', function () {
    [$expediente, $consecutivo] = explode('-', $this->ibuprofeno->cum);

    expect(($this->buscar)("{$expediente} - {$consecutivo}"))->toBe([$this->ibuprofeno->id])
        ->and(($this->buscar)($expediente))->toContain($this->ibuprofeno->id);
});

it('el índice sigue al texto: si cambia el nombre, se encuentra por el nuevo y no por el viejo', function () {
    // fresh(): el modelo recién creado sigue marcado como nuevo y se reindexaría por eso.
    $this->ibuprofeno->fresh()->update(['nombre_comercial' => 'ADVIL MAX 400 MG']);

    expect(($this->buscar)('advil'))->toBe([$this->ibuprofeno->id])
        ->and(($this->buscar)('ibuprofeno 400'))->toBe([$this->ibuprofeno->id]);

    $this->ibuprofeno->fresh()->update(['principio_activo' => 'NAPROXENO']);

    expect(($this->buscar)('ibuprofeno'))->toBe([]);
});

it('la importación del INVIMA también deja indexado lo que escribe', function () {
    $columnas = 'expediente,producto,titular,registrosanitario,fechaexpedicion,fechavencimiento,estadoregistro,expedientecum,consecutivocum,cantidadcum,descripcioncomercial,estadocum,fechaactivo,fechainactivo,muestramedica,unidad,atc,descripcionatc,viaadministracion,concentracion,principioactivo,unidadmedida,cantidad,unidadreferencia,formafarmaceutica,nombrerol,tiporol,modalidad,IUM';
    $ruta = tempnam(sys_get_temp_dir(), 'cum');
    file_put_contents($ruta, $columnas."\n".implode(',', ['1', 'METFORMINA 850 MG', 'GENFAR S.A', 'INVIMA 1', '', '', 'Vigente', '99999', '1', '30', 'CAJA', 'Activo', '', '', 'No', 'U', 'A10BA02', '', 'ORAL', 'A', 'METFORMINA CLORHIDRATO', 'mg', '850', 'TABLETA', 'TABLETA', 'X', 'FABRICANTE', 'F', ''])."\n");
    enDrogueria();

    app(ImportarMaestroInvima::class)->handle($ruta, null);

    expect(app(BuscarEnMaestro::class)->buscar('metformna 850')->pluck('cum')->all())->toBe(['99999-1'])
        ->and(($this->buscar)('A10BA02'))->toBe([]);
});

it('reimportar repara un índice vacío: un maestro cargado antes de que existiera el buscador', function () {
    $columnas = 'expediente,producto,titular,registrosanitario,fechaexpedicion,fechavencimiento,estadoregistro,expedientecum,consecutivocum,cantidadcum,descripcioncomercial,estadocum,fechaactivo,fechainactivo,muestramedica,unidad,atc,descripcionatc,viaadministracion,concentracion,principioactivo,unidadmedida,cantidad,unidadreferencia,formafarmaceutica,nombrerol,tiporol,modalidad,IUM';
    $ruta = tempnam(sys_get_temp_dir(), 'cum');
    file_put_contents($ruta, $columnas."\n".implode(',', ['1', 'METFORMINA 850 MG', 'GENFAR S.A', 'INVIMA 1', '', '', 'Vigente', '99999', '1', '30', 'CAJA', 'Activo', '', '', 'No', 'U', '', '', 'ORAL', 'A', 'METFORMINA', 'mg', '850', 'TABLETA', 'TABLETA', 'X', 'FABRICANTE', 'F', ''])."\n");
    enDrogueria();
    app(ImportarMaestroInvima::class)->handle($ruta, null);
    DB::table('maestro_palabras')->delete();
    expect(($this->buscar)('metformina'))->toBe([]);

    // Mismo archivo, nada cambió: igual repara.
    app(ImportarMaestroInvima::class)->handle($ruta, null);

    expect(app(BuscarEnMaestro::class)->buscar('metformina')->pluck('cum')->all())->toBe(['99999-1']);
});

it('reimportar con un nombre cambiado reindexa por el nuevo', function () {
    $columnas = 'expediente,producto,titular,registrosanitario,fechaexpedicion,fechavencimiento,estadoregistro,expedientecum,consecutivocum,cantidadcum,descripcioncomercial,estadocum,fechaactivo,fechainactivo,muestramedica,unidad,atc,descripcionatc,viaadministracion,concentracion,principioactivo,unidadmedida,cantidad,unidadreferencia,formafarmaceutica,nombrerol,tiporol,modalidad,IUM';
    $fila = fn (string $nombre) => $columnas."\n".implode(',', ['1', $nombre, 'GENFAR S.A', 'INVIMA 1', '', '', 'Vigente', '99999', '1', '30', 'CAJA', 'Activo', '', '', 'No', 'U', '', '', 'ORAL', 'A', 'METFORMINA', 'mg', '850', 'TABLETA', 'TABLETA', 'X', 'FABRICANTE', 'F', ''])."\n";
    $ruta = tempnam(sys_get_temp_dir(), 'cum');
    enDrogueria();
    file_put_contents($ruta, $fila('GLUCOFAGE 850'));
    app(ImportarMaestroInvima::class)->handle($ruta, null);

    file_put_contents($ruta, $fila('DIABEX 850'));
    app(ImportarMaestroInvima::class)->handle($ruta, null);

    expect(app(BuscarEnMaestro::class)->buscar('diabex')->pluck('cum')->all())->toBe(['99999-1'])
        ->and(($this->buscar)('glucofage'))->toBe([]);
});

it('catalogo:reindexar llena el índice de todo el maestro', function () {
    DB::table('maestro_palabras')->delete();

    $this->artisan('catalogo:reindexar')->assertSuccessful();

    expect(($this->buscar)('losartan'))->toContain($this->losartan50->id, $this->losartan100->id);
});

it('reconstruir es todo o nada: si falla al escribir, la presentación conserva sus palabras', function () {
    // Antes de ejecutarse: con DB::listen el INSERT ya habría escrito, y la prueba pasaría sin transacción.
    DB::beforeExecuting(function (string $sql) {
        if (str_starts_with($sql, 'insert into `maestro_palabras`')) {
            throw new RuntimeException('falla al escribir el índice');
        }
    });

    expect(fn () => app(IndiceDePalabras::class)->reconstruir([$this->ibuprofeno->id]))->toThrow(RuntimeException::class);

    expect(DB::table('maestro_palabras')->where('catalogo_maestro_id', $this->ibuprofeno->id)->count())->toBeGreaterThan(0);
});

it('nunca busca por el código ATC, que dice para qué sirve', function () {
    expect(($this->buscar)('N02BE01'))->toBe([])
        ->and(($this->buscar)('N02BE'))->toBe([]);
});

it('con el maestro real del INVIMA responde en menos de 300 ms, si se indica CUM_INVIMA_REAL', function () {
    CatalogoMaestro::query()->delete();
    enDrogueria(); // la bitácora de la importación es de una droguería
    app(ImportarMaestroInvima::class)->handle((string) getenv('CUM_INVIMA_REAL'), null);

    $medir = function (string $texto): array {
        $inicio = microtime(true);
        $resultado = app(BuscarEnMaestro::class)->buscar($texto);

        return [$resultado, (microtime(true) - $inicio) * 1000];
    };

    foreach (['acetaminofen 500', 'losartn', 'acetam', 'dolor de cabeza'] as $texto) {
        [$resultado, $ms] = $medir($texto);
        fwrite(STDERR, sprintf("  «%s»: %d resultados en %.0f ms · %s\n", $texto, $resultado->count(), $ms, $resultado->take(3)->pluck('nombre_comercial')->implode(' | ')));

        expect($ms)->toBeLessThan(300);
    }

    $palabras = fn ($m) => IndiceDePalabras::palabrasDe($m);

    expect($medir('acetaminofen 500')[0]->every(fn ($m) => in_array('ACETAMINOFEN', $palabras($m), true) && in_array('500', $palabras($m), true)))->toBeTrue()
        ->and($medir('acetaminofen 500')[0]->first()->nombre_comercial)->toContain('ACETAMINOFEN')
        ->and($medir('losartn')[0]->take(5)->every(fn ($m) => str_contains($m->principio_activo, 'LOSARTAN')))->toBeTrue()
        ->and($medir('dolor de cabeza')[0])->toBeEmpty();
})->skip(fn () => ! is_readable((string) getenv('CUM_INVIMA_REAL')), 'Sin CUM_INVIMA_REAL: es una medición manual con el archivo de datos.gov.co');
