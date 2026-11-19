{{-- Si la última importación del maestro salió mal o lleva mucho sin correr (HU-03.5). $importacion: AvisosDelPanel::ultimaImportacion(). --}}
@php
    $haceDias = $importacion === null ? null : (int) $importacion['cuando']->diff(now()->toDateTimeImmutable())->days;
@endphp
@if ($importacion === null)
    <div class="cd-aviso cd-aviso--atencion mb-3"><p>El maestro del INVIMA todavía no se ha importado: hasta entonces no hay medicamentos que clasificar ni avisos.</p></div>
@elseif ($importacion['cortado'])
    <div class="cd-aviso cd-aviso--atencion mb-3"><p>La última importación del INVIMA ({{ $importacion['cuando']->format('d/m/Y') }}) trajo un archivo que parece cortado: no se marcó nada como ausente. Pídale al administrador que revise la descarga y la vuelva a importar.</p></div>
@elseif ($haceDias > 40)
    <div class="cd-aviso cd-aviso--atencion mb-3"><p>El maestro del INVIMA no se actualiza desde el {{ $importacion['cuando']->format('d/m/Y') }} (hace {{ $haceDias }} días): la importación de cada mes no está corriendo. Pídale al administrador que la revise.</p></div>
@endif
