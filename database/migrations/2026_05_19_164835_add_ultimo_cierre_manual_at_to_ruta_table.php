<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ruta', function (Blueprint $table) {
            if (!Schema::hasColumn('ruta', 'ultimo_cierre_manual_at')) {
                $table->timestamp('ultimo_cierre_manual_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ruta', function (Blueprint $table) {
            if (Schema::hasColumn('ruta', 'ultimo_cierre_manual_at')) {
                $table->dropColumn('ultimo_cierre_manual_at');
            }
        });
    }
};
