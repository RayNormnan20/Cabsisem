<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abonos', function (Blueprint $table) {
            $table->index(['id_ruta', 'fecha_pago'], 'idx_abonos_ruta_fecha_pago');
            $table->index(['id_cliente', 'fecha_pago'], 'idx_abonos_cliente_fecha_pago');
            $table->index(['id_usuario', 'fecha_pago'], 'idx_abonos_usuario_fecha_pago');
        });

        Schema::table('conceptos_abono', function (Blueprint $table) {
            $table->index(['id_abono', 'tipo_concepto'], 'idx_conceptos_abono_abono_tipo');
            $table->index(['id_abono', 'foto_comprobante'], 'idx_conceptos_abono_abono_foto');
        });
    }

    public function down(): void
    {
        Schema::table('abonos', function (Blueprint $table) {
            $table->dropIndex('idx_abonos_ruta_fecha_pago');
            $table->dropIndex('idx_abonos_cliente_fecha_pago');
            $table->dropIndex('idx_abonos_usuario_fecha_pago');
        });

        Schema::table('conceptos_abono', function (Blueprint $table) {
            $table->dropIndex('idx_conceptos_abono_abono_tipo');
            $table->dropIndex('idx_conceptos_abono_abono_foto');
        });
    }
};
