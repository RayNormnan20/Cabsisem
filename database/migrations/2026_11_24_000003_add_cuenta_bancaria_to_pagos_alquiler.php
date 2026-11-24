<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos_alquiler', function (Blueprint $table) {
            $table->string('cuenta_bancaria_nombre', 100)->nullable()->after('referencia_pago');
            $table->string('cuenta_bancaria_numero', 50)->nullable()->after('cuenta_bancaria_nombre');
        });
    }

    public function down(): void
    {
        Schema::table('pagos_alquiler', function (Blueprint $table) {
            $table->dropColumn(['cuenta_bancaria_nombre', 'cuenta_bancaria_numero']);
        });
    }
};
