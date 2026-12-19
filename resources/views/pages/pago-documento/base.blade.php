<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo') | {{ $empresa->razon_social ?: $empresa->nombre }}</title>
    <link rel="icon" type="image/png" href="/img/logo_contabilidad.png">
    <link rel="stylesheet" href="/assets/css/pago-documento.css?v={{ config('app.version') }}">
</head>
<body>
    <header class="pd-barra">
        @if ($empresa->logo)
            <img class="pd-logo" src="{{ str_starts_with($empresa->logo, 'http') ? $empresa->logo : 'https://porfaolioerpbucket.nyc3.digitaloceanspaces.com/' . $empresa->logo }}" alt="" onerror="this.remove()">
        @endif
        <div>
            <strong>{{ $empresa->razon_social ?: $empresa->nombre }}</strong>
            <span>NIT {{ $empresa->nit }}{{ $empresa->dv !== null && $empresa->dv !== '' ? '-' . $empresa->dv : '' }}</span>
        </div>
        <a class="pd-gestor" href="https://app.portafolioerp.com/" target="_blank" rel="noopener">
            <img src="/img/marcas/portafolio-erp.webp" alt="" width="32" height="32">
            <span>Gestionado por<b>Portafolio ERP</b></span>
        </a>
    </header>
    @yield('contenido')
    @include('pages.pago-documento.invitacion')
    @yield('script')
</body>
</html>
