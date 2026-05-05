<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos_alquiler', function (Blueprint $table) {
            $table->enum('tipo_pago', ['alquiler', 'garantia'])
                ->default('alquiler')
                ->after('metodo_pago');
        });

        DB::table('pagos_alquiler')
            ->whereNull('tipo_pago')
            ->update(['tipo_pago' => 'alquiler']);
    }

    public function down(): void
    {
        Schema::table('pagos_alquiler', function (Blueprint $table) {
            $table->dropColumn('tipo_pago');
        });
    }
};
