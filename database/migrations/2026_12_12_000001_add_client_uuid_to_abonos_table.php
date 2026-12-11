<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abonos', function (Blueprint $table) {
            // Identificador generado en el dispositivo móvil para evitar
            // duplicados cuando un abono creado sin señal se sincroniza mas de una vez.
            $table->uuid('client_uuid')->nullable()->after('id_abono');
            $table->unique('client_uuid', 'abonos_client_uuid_unique');
        });
    }

    public function down(): void
    {
        Schema::table('abonos', function (Blueprint $table) {
            $table->dropUnique('abonos_client_uuid_unique');
            $table->dropColumn('client_uuid');
        });
    }
};
