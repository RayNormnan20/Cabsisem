<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "ALTER TABLE pagos_alquiler MODIFY COLUMN tipo_pago ENUM('alquiler', 'garantia', 'impuesto') NOT NULL DEFAULT 'alquiler'"
        );
    }

    public function down(): void
    {
        DB::table('pagos_alquiler')
            ->where('tipo_pago', 'impuesto')
            ->update(['tipo_pago' => 'alquiler']);

        DB::statement(
            "ALTER TABLE pagos_alquiler MODIFY COLUMN tipo_pago ENUM('alquiler', 'garantia') NOT NULL DEFAULT 'alquiler'"
        );
    }
};
