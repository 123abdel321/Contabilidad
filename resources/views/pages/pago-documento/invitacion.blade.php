{{-- Los otros productos de la casa. Se abren aparte para no sacar a nadie del pago --}}
<aside class="pd-invitacion" aria-label="Más de Portafolio ERP">
    @foreach ([
        ['https://portafolioshop.com/crear', 'portafolio-erp', '¿Quieres crear tu página web gratis?', 'Hazla con Portafolio Shop'],
        ['https://maximoph.co/', 'maximo-ph', '¿Administras un conjunto o edificio?', 'Conoce Máximo PH'],
    ] as [$url, $logo, $pregunta, $accion])
        <a href="{{ $url }}" target="_blank" rel="noopener">
            <img src="/img/marcas/{{ $logo }}.webp" alt="" width="32" height="32">
            <span><b>{{ $pregunta }}</b>{{ $accion }}</span>
        </a>
    @endforeach
</aside>
