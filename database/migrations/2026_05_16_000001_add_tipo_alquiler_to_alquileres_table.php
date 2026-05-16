<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alquileres', function (Blueprint $table) {
            if (! Schema::hasColumn('alquileres', 'tipo_alquiler')) {
                $table->boolean('tipo_alquiler')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('alquileres', function (Blueprint $table) {
            if (Schema::hasColumn('alquileres', 'tipo_alquiler')) {
                $table->dropColumn('tipo_alquiler');
            }
        });
    }
};