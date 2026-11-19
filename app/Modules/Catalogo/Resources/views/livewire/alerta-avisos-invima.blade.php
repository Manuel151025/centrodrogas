<div>
    @include('catalogo::partials.estado-importacion', ['importacion' => $importacion])
    @if ($pendientes > 0)
        <div class="cd-tarjeta mb-3">
            <h2 class="h3">Avisos del INVIMA</h2>
            <p>{{ $pendientes === 1 ? 'Tiene un aviso' : "Tiene {$pendientes} avisos" }} sobre productos suyos que cambiaron en el listado del INVIMA (registro vencido o cancelado, o que dejaron de figurar).</p>
            <a href="{{ route('panel.maestro.avisos') }}" class="btn btn-primary">Ver los avisos</a>
        </div>
    @endif
</div>
