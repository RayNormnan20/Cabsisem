<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abonos', function (Blueprint $table) {
            $table->index(['id_credito', 'fecha_pago', 'id_abono'], 'idx_abonos_credito_fecha_id');
        });

        Schema::table('creditos', function (Blueprint $table) {
            $table->index(['id_ruta', 'es_adicional', 'saldo_actual'], 'idx_creditos_planilla_ruta_estado');
            $table->index(['fecha_vencimiento', 'saldo_actual'], 'idx_creditos_planilla_vencimiento');
            $table->index('fecha_proximo_pago', 'idx_creditos_planilla_proximo_pago');
        });
    }

    public function down(): void
    {
        Schema::table('abonos', function (Blueprint $table) {
            $table->dropIndex('idx_abonos_credito_fecha_id');
        });

        Schema::table('creditos', function (Blueprint $table) {
            $table->dropIndex('idx_creditos_planilla_ruta_estado');
            $table->dropIndex('idx_creditos_planilla_vencimiento');
            $table->dropIndex('idx_creditos_planilla_proximo_pago');
        });
    }
};
