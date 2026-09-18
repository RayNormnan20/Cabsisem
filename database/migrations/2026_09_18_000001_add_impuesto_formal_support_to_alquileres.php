<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alquileres', function (Blueprint $table) {
            if (!Schema::hasColumn('alquileres', 'aplica_impuesto_formal')) {
                $table->boolean('aplica_impuesto_formal')
                    ->default(false)
                    ->after('tipo_alquiler');
            }

            if (!Schema::hasColumn('alquileres', 'porcentaje_impuesto_formal')) {
                $table->decimal('porcentaje_impuesto_formal', 5, 2)
                    ->default(5.00)
                    ->after('aplica_impuesto_formal');
            }

            if (!Schema::hasColumn('alquileres', 'impuesto_aplica_desde')) {
                $table->date('impuesto_aplica_desde')
                    ->nullable()
                    ->after('porcentaje_impuesto_formal');
            }
        });

        if (!Schema::hasTable('alquiler_configuraciones')) {
            Schema::create('alquiler_configuraciones', function (Blueprint $table) {
                $table->id('id_alquiler_configuracion');
                $table->unsignedBigInteger('id_alquiler');
                $table->date('vigencia_desde');
                $table->decimal('precio_mensual', 10, 2);
                $table->boolean('aplica_impuesto')->default(false);
                $table->decimal('porcentaje_impuesto', 5, 2)->default(5.00);
                $table->timestamps();

                $table->unique(['id_alquiler', 'vigencia_desde'], 'alq_cfg_unique_vigencia');
                $table->index(['id_alquiler', 'vigencia_desde'], 'alq_cfg_idx_lookup');

                $table->foreign('id_alquiler')
                    ->references('id_alquiler')
                    ->on('alquileres')
                    ->onDelete('cascade');
            });
        }

        $now = now();
        $alquileres = DB::table('alquileres')
            ->select('id_alquiler', 'fecha_inicio', 'precio_mensual')
            ->orderBy('id_alquiler')
            ->get();

        foreach ($alquileres as $alquiler) {
            $existeConfiguracion = DB::table('alquiler_configuraciones')
                ->where('id_alquiler', $alquiler->id_alquiler)
                ->exists();

            if ($existeConfiguracion) {
                continue;
            }

            $vigenciaDesde = $alquiler->fecha_inicio
                ? Carbon::parse($alquiler->fecha_inicio)->startOfMonth()->toDateString()
                : $now->copy()->startOfMonth()->toDateString();

            DB::table('alquiler_configuraciones')->insert([
                'id_alquiler' => $alquiler->id_alquiler,
                'vigencia_desde' => $vigenciaDesde,
                'precio_mensual' => $alquiler->precio_mensual ?? 0,
                'aplica_impuesto' => false,
                'porcentaje_impuesto' => 5.00,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('alquiler_configuraciones')) {
            Schema::dropIfExists('alquiler_configuraciones');
        }

        Schema::table('alquileres', function (Blueprint $table) {
            $columns = [
                'aplica_impuesto_formal',
                'porcentaje_impuesto_formal',
                'impuesto_aplica_desde',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('alquileres', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
