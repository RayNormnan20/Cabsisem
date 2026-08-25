<?php

namespace Tests\Feature;

use App\Models\Alquiler;
use App\Models\PagoAlquiler;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AlquilerProrrateoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-08-20 10:00:00');

        Schema::dropAllTables();

        Schema::create('alquileres', function (Blueprint $table) {
            $table->integer('id_alquiler')->primary();
            $table->integer('id_departamento')->nullable();
            $table->integer('id_cliente_alquiler')->nullable();
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable();
            $table->decimal('precio_mensual', 10, 2)->default(0);
            $table->decimal('deposito_garantia', 10, 2)->default(0);
            $table->date('fecha_proximo_pago')->nullable();
            $table->integer('dia_pago')->nullable();
            $table->string('estado_alquiler')->nullable();
            $table->integer('tipo_alquiler')->nullable();
            $table->text('observaciones')->nullable();
            $table->string('contrato_path')->nullable();
            $table->string('imagen_1_path')->nullable();
            $table->string('imagen_2_path')->nullable();
            $table->string('imagen_3_path')->nullable();
            $table->string('video_path')->nullable();
            $table->integer('id_usuario_creador')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pagos_alquiler', function (Blueprint $table) {
            $table->integer('id_pago_alquiler')->primary();
            $table->integer('id_alquiler');
            $table->integer('id_ruta')->nullable();
            $table->date('fecha_pago')->nullable();
            $table->decimal('monto_pagado', 10, 2)->default(0);
            $table->integer('mes_correspondiente')->nullable();
            $table->integer('ano_correspondiente')->nullable();
            $table->string('metodo_pago')->nullable();
            $table->string('tipo_pago')->nullable();
            $table->string('referencia_pago')->nullable();
            $table->text('observaciones')->nullable();
            $table->string('recibo_path')->nullable();
            $table->string('foto_1_path')->nullable();
            $table->string('foto_2_path')->nullable();
            $table->string('foto_3_path')->nullable();
            $table->integer('id_usuario_registro')->nullable();
            $table->timestamps();
        });

        Alquiler::flushEventListeners();
        PagoAlquiler::flushEventListeners();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_prorratea_el_primer_mes_con_base_fija_de_30_dias(): void
    {
        DB::table('alquileres')->insert([
            'id_alquiler' => 1,
            'fecha_inicio' => '2026-08-06',
            'precio_mensual' => 1000,
            'estado_alquiler' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $alquiler = Alquiler::query()->findOrFail(1);

        $totalAgosto = $alquiler->calcularTotalProgramadoDelMes(Carbon::parse('2026-08-01'));

        $this->assertSame(800.0, $totalAgosto);
    }

    public function test_deuda_total_usa_el_mismo_prorrateo_del_primer_mes(): void
    {
        DB::table('alquileres')->insert([
            'id_alquiler' => 2,
            'fecha_inicio' => '2026-08-06',
            'precio_mensual' => 1000,
            'estado_alquiler' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pagos_alquiler')->insert([
            'id_pago_alquiler' => 1,
            'id_alquiler' => 2,
            'fecha_pago' => '2026-08-10',
            'monto_pagado' => 200,
            'mes_correspondiente' => 8,
            'ano_correspondiente' => 2026,
            'tipo_pago' => 'alquiler',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $alquiler = Alquiler::query()->findOrFail(2);

        $this->assertSame(600.0, (float) $alquiler->deuda_total);
    }
}
