<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pagos en línea de cada empresa (Entorno → Aplicaciones).
 * Van en la base central: el aviso de la pasarela llega sin sesión y la revisión periódica las recorre todas.
 */
return new class extends Migration
{
    protected $connection = 'clientes';

    public function up(): void
    {
        Schema::connection('clientes')->create('pasarelas_empresas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_empresa');
            $table->string('pasarela', 20)->comment('wompi, mercadopago');
            $table->boolean('activo')->default(true);
            $table->string('modo', 12)->comment('pruebas, produccion');
            $table->string('comercio', 190)->nullable();
            $table->text('credenciales')->comment('Cifradas con APP_KEY');
            // Ids de la base de la empresa
            $table->unsignedBigInteger('id_comprobante')->nullable();
            $table->unsignedBigInteger('id_forma_pago')->nullable();
            $table->unsignedBigInteger('id_cuenta_anticipo')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['id_empresa', 'pasarela']);
        });

        Schema::connection('clientes')->create('cobros_en_linea', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique()->comment('Va en la dirección de la página de resultado');
            $table->string('referencia', 60)->unique()->comment('La que conoce la pasarela');
            $table->unsignedBigInteger('id_empresa');
            $table->string('pasarela', 20);
            $table->string('modo', 12);
            $table->unsignedBigInteger('id_nit');
            $table->string('nombre_nit', 190)->nullable();
            $table->decimal('valor', 15, 2);
            $table->json('detalle')->comment('Documentos elegidos: id_cuenta, documento_referencia, valor');
            $table->text('enlace')->nullable()->comment('code del documento desde el que se pagó');
            $table->string('estado', 12)->default('pendiente')->comment('pendiente, aprobado, rechazado, anulado, vencido');
            $table->string('transaccion_id', 80)->nullable();
            $table->string('metodo', 40)->nullable();
            $table->dateTime('pagado_en')->nullable();
            $table->dateTime('vence');
            $table->string('contable', 12)->nullable()->comment('pendiente, listo, prueba');
            $table->string('contable_error', 500)->nullable();
            $table->unsignedSmallInteger('contable_intentos')->default(0);
            $table->unsignedBigInteger('id_recibo')->nullable();
            $table->timestamps();
            $table->index(['id_empresa', 'id_nit']);
            $table->index(['estado', 'created_at']);
            $table->index('contable');
        });
    }

    public function down(): void
    {
        Schema::connection('clientes')->dropIfExists('cobros_en_linea');
        Schema::connection('clientes')->dropIfExists('pasarelas_empresas');
    }
};
