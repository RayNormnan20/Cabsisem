<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `pagos_alquiler` MODIFY COLUMN `metodo_pago` ENUM('efectivo','Yape','transferencia') NOT NULL DEFAULT 'efectivo'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE `pagos_alquiler` MODIFY COLUMN `metodo_pago` ENUM('efectivo','Yape') NOT NULL DEFAULT 'efectivo'");
    }
};
