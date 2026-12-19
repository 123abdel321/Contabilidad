@extends('pages.pago-documento.base')

@php
    $abierto = $cobro->estado === 'pendiente';
    [$clase, $titulo, $texto] = match ($cobro->estado) {
        'aprobado' => ['aprobado', 'Pago aprobado', match ($cobro->contable) {
            'listo' => 'Tu pago ya está aplicado.',
            'prueba' => 'Fue un pago de prueba: no cambia tus saldos.',
            default => 'Recibimos tu pago. El recibo estará listo más tarde; no necesitas pagar de nuevo.',
        }],
        'pendiente' => ['pendiente', 'Estamos confirmando tu pago', 'Puede tardar unos minutos. Si ya pagaste, no vuelvas a hacerlo: esta página se actualiza sola.'],
        'anulado' => ['rechazado', 'Pago anulado', 'El dinero de este pago fue devuelto.'],
        'vencido' => ['rechazado', 'El pago no se completó', 'No se recibió ningún pago. Puedes intentarlo de nuevo.'],
        default => ['rechazado', 'El pago no fue aprobado', 'No se hizo ningún cobro. Puedes intentarlo de nuevo con otro medio de pago.'],
    };
@endphp

@section('titulo', $titulo)

@section('contenido')
<main class="pd-resultado">
    <span class="pd-icono pd-{{ $clase }}" aria-hidden="true">
        <svg viewBox="0 0 24 24">
            @if ($clase === 'aprobado') <path d="M5 13l4 4L19 7"/>
            @elseif ($clase === 'pendiente') <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
            @else <path d="M6 6l12 12M18 6L6 18"/> @endif
        </svg>
    </span>
    <h1>{{ $titulo }}</h1>
    <p role="status">{{ $texto }}</p>

    <dl class="pd-datos">
        <div><dt>Valor</dt><dd>$ {{ number_format($cobro->valor, 0, ',', '.') }}</dd></div>
        @if (count($cobro->detalle) <= 6)
            <div><dt>{{ count($cobro->detalle) > 1 ? 'Documentos' : 'Documento' }}</dt><dd>{{ collect($cobro->detalle)->pluck('documento_referencia')->join(', ') }}</dd></div>
        @else
            <div><dt>Documentos</dt><dd>{{ count($cobro->detalle) }}</dd></div>
        @endif
        <div><dt>Medio</dt><dd>{{ $pasarela }}</dd></div>
        @if ($cobro->transaccion_id)<div><dt>Transacción</dt><dd>{{ $cobro->transaccion_id }}</dd></div>@endif
    </dl>

    @if ($recibo)<a class="pd-boton" href="{{ $recibo }}" target="_blank" rel="noopener">Ver el recibo</a>@endif
    @unless ($abierto && $cobro->transaccion_id)
        <a class="pd-boton {{ $recibo ? 'pd-boton-sec' : '' }}" href="{{ $volver }}">{{ $cobro->estado === 'aprobado' ? 'Volver a la factura' : ($abierto ? 'No pagué, volver a la factura' : 'Intentar de nuevo') }}</a>
    @endunless
</main>
@endsection

@section('script')
@if ($abierto || ($cobro->estado === 'aprobado' && $cobro->contable === 'pendiente'))
<script>
(() => {
    const antes = @json([$cobro->estado, $cobro->contable]).join();
    let veces = 0;
    const revisar = async () => {
        if (++veces > 60) return; // unos 10 minutos
        try {
            const r = await fetch(location.pathname, { headers: { Accept: 'application/json' } });
            const d = await r.json();
            if (r.ok && [d.estado, d.contable].join() !== antes) return location.reload();
        } catch { /* sin conexión: se intenta otra vez */ }
        setTimeout(revisar, veces < 15 ? 5000 : 12000);
    };
    setTimeout(revisar, 4000);
})();
</script>
@endif
@endsection
