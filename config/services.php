<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
    ],
    'eco' => [
        'email_token' => env('ECO_EMAIL_TOKEN'),
        'registro_clave' => env('ECO_REGISTRO_CLAVE'), // = REGISTRO_CLAVE de Eco
    ],
    // API de facturación electrónica Fe2 (habilitación de empresas)
    'fe2' => [
        'url' => env('FE2_URL'),                 // ej: https://fe.midominio.com/api/ubl2.1
        'admin_token' => env('FE2_ADMIN_TOKEN'), // = APIDIAN_ADMIN_TOKEN de Fe2
    ],
    'wompi' => [
        'public_key'       => env('WOMPI_PUBLIC_KEY'),
        'private_key'      => env('WOMPI_PRIVATE_KEY'),
        'events_secret'    => env('WOMPI_EVENTS_SECRET'),
        'integrity_secret' => env('WOMPI_INTEGRITY_SECRET'),
        'sandbox'          => env('WOMPI_SANDBOX', true),
        'endpoint' => env('WOMPI_SANDBOX', true)
                ? 'https://sandbox.wompi.co/v1'
                : 'https://production.wompi.co/v1',
    ],
    // Pagos en línea de las empresas (Entorno → Aplicaciones)
    'pagos' => [
        // Con llaves de prueba nadie paga de verdad: solo en local se hace el recibo
        'contabilizar_pruebas' => env('PAGOS_CONTABILIZAR_PRUEBAS', env('APP_ENV') === 'local'),
        // Los enlaces enviados antes de la firma solo dejan pagar su factura. true: muestran toda la deuda del cliente
        'enlaces_viejos_completos' => env('PAGOS_ENLACES_VIEJOS_COMPLETOS', false),
    ],
    'suscripcion_venta' => [
        'token_db'      => env('SUSCRIPCION_VENTA_TOKEN_DB'),
        'id_bodega'     => env('SUSCRIPCION_VENTA_ID_BODEGA'),
        'id_forma_pago' => env('SUSCRIPCION_VENTA_ID_FORMA_PAGO'),
        'id_resolucion' => env('SUSCRIPCION_VENTA_ID_RESOLUCION'),
        'id_vendedor'   => env('SUSCRIPCION_VENTA_ID_VENDEDOR'),
        'id_familia'    => env('SUSCRIPCION_VENTA_ID_FAMILIA'),
        'id_usuario'    => env('SUSCRIPCION_VENTA_ID_USUARIO'),
    ],
    'recaptcha' => [
        'site_key'    => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY')
    ]

];
