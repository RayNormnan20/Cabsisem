<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alquileres', function (Blueprint $table) {
            if (! Schema::hasColumn('alquileres', 'documento_formal_path')) {
                $table->string('documento_formal_path', 500)->nullable()->after('observaciones');
            }
        });
    }

    public function down(): void
    {
        Schema::table('alquileres', function (Blueprint $table) {
            if (Schema::hasColumn('alquileres', 'documento_formal_path')) {
                $table->dropColumn('documento_formal_path');
            }
        });
    }
};
