<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('sam')->create('presupuestos', function (Blueprint $table) {
            $table->id();
            $table->string('periodo', 60)->nullable();
            $table->integer('tipo')->default(0)->comment('1:Ingresos, 2:Gastos');
            $table->decimal('presupuesto', 18, 2)->default(0);
            $table->integer('created_by')->nullable();
            $table->integer('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['periodo', 'tipo'], 'presupuestos_periodo_tipo_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('sam')->dropIfExists('presupuestos');
    }
};