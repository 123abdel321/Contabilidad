@extends('pages.pago-documento.base')

@section('titulo', 'Pagar factura ' . $venta->documento_referencia)

@php
    $pesos = fn ($v) => '$ ' . number_format($v, floor($v) == $v ? 0 : 2, ',', '.');
@endphp

@section('contenido')
<main class="pd-columnas">
    <div class="pd-documento">
        <iframe src="{{ $pdf }}" title="Factura {{ $venta->documento_referencia }}"></iframe>
    </div>

    <form class="pd-panel" id="pd-form" novalidate>
        <div class="pd-cuerpo">
            <h1>{{ $pendientes->count() > 1 ? 'Documentos pendientes' : 'Factura pendiente' }}</h1>
            @if ($cliente)<p class="pd-cliente">{{ $cliente }}</p>@endif
            <a class="pd-ver" href="{{ $pdf }}" target="_blank" rel="noopener">Ver la factura</a>

            @if ($prueba)
                <p class="pd-aviso">Modo de prueba: usa las tarjetas de prueba de la pasarela. Nadie paga de verdad.</p>
            @endif
            @if ($enProceso > 0)
                <p class="pd-aviso">Ya hay un pago de <b>{{ $pesos($enProceso) }}</b> en proceso. Espera a que se confirme antes de volver a pagar.</p>
            @endif

            @if ($pendientes->count() > 1)
                <div class="pd-todos">
                    <span>{{ $pendientes->count() }} documentos · {{ $pesos($pendientes->sum('saldo')) }}</span>
                    <button type="button" id="pd-todos">Elegir todos</button>
                </div>
            @endif

            <ul class="pd-lista">
                @foreach ($pendientes as $p)
                    <li>
                        <label>
                            <input type="checkbox" name="documentos" value="{{ $p['clave'] }}" data-saldo="{{ $p['saldo'] }}" data-orden="{{ $p['orden'] }}" @checked($p['actual'] || $pendientes->count() === 1)>
                            <span>
                                <b>{{ $p['documento_referencia'] ?: $p['cuenta'] }}</b>
                                <small>{{ \Carbon\Carbon::parse($p['fecha'])->format('d/m/Y') }} · {{ $p['dias'] <= 0 ? 'hoy' : ($p['dias'] === 1 ? 'hace 1 día' : "hace {$p['dias']} días") }}{{ $p['actual'] && $pendientes->count() > 1 ? ' · esta factura' : '' }}</small>
                            </span>
                            <span class="pd-saldo">{{ $pesos($p['saldo']) }}<small class="pd-abono" hidden></small></span>
                        </label>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="pd-pie">
            <div class="pd-valor">
                <label for="pd-valor">Valor a pagar<small id="pd-ayuda">Puedes escribir un valor menor</small></label>
                <span class="pd-monto">$<input id="pd-valor" inputmode="numeric" autocomplete="off" aria-describedby="pd-ayuda"></span>
            </div>

            <fieldset class="pd-medios" @if ($pasarelas->count() === 1) hidden @endif>
                <legend>Pagar con</legend>
                @foreach ($pasarelas as $p)
                    <label><input type="radio" name="pasarela" value="{{ $p->pasarela }}" @checked($loop->first)> {{ $p->nombre }}</label>
                @endforeach
            </fieldset>

            <p class="pd-aviso pd-error" id="pd-error" role="alert" hidden></p>
            <button class="pd-boton" id="pd-pagar">Pagar</button>
            <p class="pd-nota">Continúas en {{ $pasarelas->pluck('nombre')->join(', ', ' o ') }}, donde haces el pago.</p>
        </div>
    </form>
</main>
@endsection

@section('script')
<script>
(() => {
    const $ = (id) => document.getElementById(id);
    const casillas = [...document.querySelectorAll('[name=documentos]')];
    const pesos = (v) => '$ ' + v.toLocaleString('es-CO', { maximumFractionDigits: 2 });
    const boton = $('pd-pagar'), campo = $('pd-valor'), todos = $('pd-todos');
    let escrito = null; // null: paga completos los elegidos

    const error = (texto) => { $('pd-error').textContent = texto || ''; $('pd-error').hidden = !texto; };
    const elegidos = () => casillas.filter((c) => c.checked);

    function pintar() {
        const total = Math.floor(Math.round(elegidos().reduce((s, c) => s + Number(c.dataset.saldo), 0) * 100) / 100);
        const valor = escrito ?? total;
        const pasa = valor > total;
        if (escrito === null) campo.value = total ? total.toLocaleString('es-CO') : '';

        // Se abona del más antiguo al más nuevo
        let resta = valor;
        [...casillas].sort((a, b) => a.dataset.orden - b.dataset.orden).forEach((c) => {
            const nota = c.closest('label').querySelector('.pd-abono');
            const abono = c.checked && !pasa ? Math.min(resta, Number(c.dataset.saldo)) : 0;
            if (c.checked) resta -= abono;
            nota.hidden = !c.checked || pasa || escrito === null || escrito === total;
            nota.textContent = abono > 0 ? 'Abonas ' + pesos(abono) : 'Sin abono';
        });

        $('pd-ayuda').textContent = !total ? 'Elige al menos un documento' : pasa ? 'Máximo ' + pesos(total) + ' por lo elegido' : 'Puedes escribir un valor menor';
        boton.textContent = valor && !pasa ? 'Pagar ' + pesos(valor) : 'Pagar';
        boton.disabled = !total || !valor || pasa;
        if (todos) todos.textContent = elegidos().length === casillas.length ? 'Quitar todos' : 'Elegir todos';
        return { valor, total };
    }

    casillas.forEach((c) => c.addEventListener('change', () => { escrito = null; error(); pintar(); }));
    todos?.addEventListener('click', () => {
        const marcar = elegidos().length !== casillas.length;
        casillas.forEach((c) => { c.checked = marcar; });
        escrito = null;
        error();
        pintar();
    });
    campo.addEventListener('input', () => {
        escrito = Number(campo.value.replace(/\D/g, '').slice(0, 12));
        campo.value = escrito ? escrito.toLocaleString('es-CO') : '';
        error();
        pintar();
    });

    $('pd-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const { valor, total } = pintar();
        if (boton.disabled) return;
        boton.disabled = true;
        boton.textContent = 'Abriendo el pago…';
        error();
        try {
            const r = await fetch('/pago-documento', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('[name=csrf-token]').content },
                body: JSON.stringify({
                    code: @json($code),
                    prueba: @json($prueba),
                    pasarela: document.querySelector('[name=pasarela]:checked').value,
                    documentos: elegidos().map((c) => c.value),
                    valor: valor === total ? null : valor,
                }),
            });
            const d = await r.json().catch(() => ({}));
            if (r.ok && d.url) { location.href = d.url; return; }
            pintar();
            error(r.status === 419 ? 'La página estuvo mucho tiempo abierta. Vuelve a cargarla.'
                : r.status === 429 ? 'Demasiados intentos. Espera un minuto.'
                : Object.values(d.errors || {})[0]?.[0] || d.message || 'No se pudo abrir el pago. Intenta de nuevo.');
        } catch {
            pintar();
            error('No hay conexión. Intenta de nuevo.');
        }
    });

    // Al volver con «atrás» desde la pasarela los saldos pueden haber cambiado
    window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
    pintar();
})();
</script>
@endsection
