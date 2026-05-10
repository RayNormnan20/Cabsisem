<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ruta', function (Blueprint $table) {
            if (!Schema::hasColumn('ruta', 'editar_interes_credito')) {
                $table->boolean('editar_interes_credito')->default(false);
            }
            if (!Schema::hasColumn('ruta', 'considerar_domingos_pago')) {
                $table->boolean('considerar_domingos_pago')->default(false);
            }
            if (!Schema::hasColumn('ruta', 'enrutamiento_automatico')) {
                $table->boolean('enrutamiento_automatico')->default(false);
            }
            if (!Schema::hasColumn('ruta', 'cobradores_agregan_gastos')) {
                $table->boolean('cobradores_agregan_gastos')->default(true);
            }

            if (!Schema::hasColumn('ruta', 'cierre_horario_activo')) {
                $table->boolean('cierre_horario_activo')->default(false);
            }
            if (!Schema::hasColumn('ruta', 'cierre_hora_desde')) {
                $table->unsignedTinyInteger('cierre_hora_desde')->nullable();
            }
            if (!Schema::hasColumn('ruta', 'cierre_hora_hasta')) {
                $table->unsignedTinyInteger('cierre_hora_hasta')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ruta', function (Blueprint $table) {
            $columns = [
                'editar_interes_credito',
                'considerar_domingos_pago',
                'enrutamiento_automatico',
                'cobradores_agregan_gastos',
                'cierre_horario_activo',
                'cierre_hora_desde',
                'cierre_hora_hasta',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('ruta', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

