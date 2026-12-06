<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('sam')->create('presupuesto_detalles', function (Blueprint $table) {
            $table->id();
            $table->integer('id_presupuesto')->nullable();
            $table->integer('id_padre')->nullable();
            $table->boolean('es_grupo')->default(false);
            $table->string('cuenta', 60)->nullable();
            $table->string('nombre', 200)->nullable();

            $table->decimal('presupuesto', 18, 2)->default(0);
            $table->decimal('diferencia', 18, 2)->default(0);
            $table->decimal('enero', 18, 2)->default(0);
            $table->decimal('febrero', 18, 2)->default(0);
            $table->decimal('marzo', 18, 2)->default(0);
            $table->decimal('abril', 18, 2)->default(0);
            $table->decimal('mayo', 18, 2)->default(0);
            $table->decimal('junio', 18, 2)->default(0);
            $table->decimal('julio', 18, 2)->default(0);
            $table->decimal('agosto', 18, 2)->default(0);
            $table->decimal('septiembre', 18, 2)->default(0);
            $table->decimal('octubre', 18, 2)->default(0);
            $table->decimal('noviembre', 18, 2)->default(0);
            $table->decimal('diciembre', 18, 2)->default(0);

            $table->integer('auxiliar')->default(0)
                ->comment('0=padre, 1=hoja, 2=totales');

            $table->integer('created_by')->nullable();
            $table->integer('updated_by')->nullable();
            $table->timestamps();

            $table->index(['id_presupuesto', 'cuenta'], 'presupuesto_detalles_id_presupuesto_cuenta_index');
        });
    }

    public function down(): void
    {
        Schema::connection('sam')->dropIfExists('presupuesto_detalles');
    }
};