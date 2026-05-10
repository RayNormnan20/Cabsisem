<?php

namespace Tests\Feature;

use App\Filament\Resources\AbonosResource\Pages\CreateAbonos;
use App\Filament\Resources\AbonosResource\Pages\EditAbonos;
use App\Models\Abonos;
use App\Models\Creditos;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class AbonosSaldoLogicTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->integer('id_cliente')->primary();
            $table->integer('id_ruta')->nullable();
            $table->boolean('activo')->default(true);
            $table->string('nombre')->nullable();
            $table->string('apellido')->nullable();
            $table->string('nombre_completo')->nullable();
            $table->string('numero_documento')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ruta', function (Blueprint $table) {
            $table->integer('id_ruta')->primary();
            $table->string('nombre')->nullable();
            $table->boolean('activa')->default(true);
            $table->boolean('cierre_horario_activo')->default(false);
            $table->integer('cierre_hora_desde')->nullable();
            $table->integer('cierre_hora_hasta')->nullable();
            $table->timestamps();
        });

        Schema::create('conceptos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('tipo')->nullable();
            $table->timestamps();
        });

        Schema::create('creditos', function (Blueprint $table) {
            $table->integer('id_credito')->primary();
            $table->integer('id_cliente');
            $table->integer('id_ruta')->nullable();
            $table->integer('id_usuario_creador')->nullable();
            $table->date('fecha_credito')->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->decimal('valor_credito', 12, 2)->default(0);
            $table->decimal('porcentaje_interes', 8, 2)->default(0);
            $table->decimal('descuento_aplicado', 12, 2)->default(0);
            $table->decimal('saldo_actual', 12, 2)->default(0);
            $table->boolean('llamada_cliente')->default(false);
            $table->boolean('revisado')->default(false);
            $table->boolean('analizado')->default(false);
            $table->boolean('por_renovar')->default(false);
            $table->boolean('es_adicional')->default(false);
            $table->boolean('segundo_recorrido')->default(false);
            $table->timestamps();
        });

        Schema::create('abonos', function (Blueprint $table) {
            $table->integer('id_abono')->primary();
            $table->integer('id_credito')->nullable();
            $table->integer('id_cliente')->nullable();
            $table->integer('id_ruta')->nullable();
            $table->integer('id_usuario')->nullable();
            $table->integer('id_concepto')->nullable();
            $table->dateTime('fecha_pago')->nullable();
            $table->decimal('monto_abono', 12, 2)->default(0);
            $table->decimal('saldo_anterior', 12, 2)->default(0);
            $table->decimal('saldo_posterior', 12, 2)->default(0);
            $table->boolean('es_devolucion')->default(false);
            $table->timestamps();
        });

        Schema::create('conceptos_abono', function (Blueprint $table) {
            $table->integer('id_concepto_abono')->primary();
            $table->integer('id_abono')->nullable();
            $table->integer('id_usuario')->nullable();
            $table->integer('id_ruta')->nullable();
            $table->string('tipo_concepto')->nullable();
            $table->decimal('monto', 12, 2)->default(0);
            $table->string('referencia')->nullable();
            $table->dateTime('fecha_concepto')->nullable();
            $table->string('foto_comprobante')->nullable();
            $table->integer('id_caja')->nullable();
            $table->timestamps();
        });

        Schema::create('log_actividades', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('tipo')->nullable();
            $table->text('mensaje')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Abonos::flushEventListeners();
        Creditos::flushEventListeners();

        $user = User::query()->create([
            'name' => 'Tester',
            'email' => 'tester@example.com',
            'password' => bcrypt('secret'),
        ]);
        Auth::login($user);

        \App\Models\Concepto::query()->create(['nombre' => 'Abono', 'tipo' => 'Ingresos']);
        DB::table('ruta')->insert([
            'id_ruta' => 10,
            'nombre' => 'Ruta Test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permId = (int) DB::table('permissions')->insertGetId([
            'name' => 'Eliminar Abonos',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('model_has_permissions')->insert([
            'permission_id' => $permId,
            'model_type' => User::class,
            'model_id' => $user->id,
        ]);
    }

    public function test_crear_abono_descuenta_saldo_actual_y_devuelve_saldos(): void
    {
        \App\Models\Clientes::query()->create([
            'id_cliente' => 1,
            'id_ruta' => 10,
            'activo' => true,
            'nombre' => 'Juan',
            'apellido' => 'Perez',
            'nombre_completo' => 'Juan Perez',
        ]);

        DB::table('creditos')->insert([
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'fecha_credito' => now()->toDateString(),
            'valor_credito' => 1000,
            'porcentaje_interes' => 0,
            'descuento_aplicado' => 0,
            'saldo_actual' => 1000,
            'es_adicional' => false,
            'llamada_cliente' => false,
            'revisado' => false,
            'analizado' => false,
            'por_renovar' => false,
            'segundo_recorrido' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $page = app(CreateAbonos::class);
        $page->currentRutaId = 10;

        $data = [
            'id_cliente' => 1,
            'monto_abono' => 100,
            'es_devolucion' => false,
            'conceptosabonos' => [
                [
                    'tipo_concepto' => 'Efectivo',
                    'monto' => 100,
                    'referencia' => '',
                    'foto_comprobante' => null,
                ],
            ],
        ];

        $mutated = $this->callProtected($page, 'mutateFormDataBeforeCreate', [$data]);

        $credito = Creditos::findOrFail(100);
        $this->assertEquals(900.00, (float) $credito->saldo_actual);
        $this->assertEquals(1000.00, (float) $mutated['saldo_anterior']);
        $this->assertEquals(900.00, (float) $mutated['saldo_posterior']);
    }

    public function test_crear_abono_lanza_error_si_el_update_del_saldo_no_se_refleja(): void
    {
        \App\Models\Clientes::query()->create([
            'id_cliente' => 1,
            'id_ruta' => 10,
            'activo' => true,
            'nombre' => 'Juan',
            'apellido' => 'Perez',
            'nombre_completo' => 'Juan Perez',
        ]);

        DB::table('creditos')->insert([
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'fecha_credito' => now()->toDateString(),
            'valor_credito' => 1000,
            'porcentaje_interes' => 0,
            'descuento_aplicado' => 0,
            'saldo_actual' => 1000,
            'es_adicional' => false,
            'llamada_cliente' => false,
            'revisado' => false,
            'analizado' => false,
            'por_renovar' => false,
            'segundo_recorrido' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::statement('CREATE TRIGGER creditos_force_no_update AFTER UPDATE ON creditos BEGIN UPDATE creditos SET saldo_actual = OLD.saldo_actual WHERE id_credito = NEW.id_credito; END;');

        $page = app(CreateAbonos::class);
        $page->currentRutaId = 10;

        $data = [
            'id_cliente' => 1,
            'monto_abono' => 100,
            'es_devolucion' => false,
            'conceptosabonos' => [
                [
                    'tipo_concepto' => 'Efectivo',
                    'monto' => 100,
                    'referencia' => '',
                    'foto_comprobante' => null,
                ],
            ],
        ];

        $this->expectException(\Exception::class);
        $this->callProtected($page, 'mutateFormDataBeforeCreate', [$data]);

        $credito = Creditos::findOrFail(100);
        $this->assertEquals(1000.00, (float) $credito->saldo_actual);
    }

    public function test_crear_abono_mayor_al_saldo_no_actualiza_y_lanza_error(): void
    {
        \App\Models\Clientes::query()->create([
            'id_cliente' => 1,
            'id_ruta' => 10,
            'activo' => true,
            'nombre' => 'Juan',
            'apellido' => 'Perez',
            'nombre_completo' => 'Juan Perez',
        ]);

        DB::table('creditos')->insert([
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'fecha_credito' => now()->toDateString(),
            'valor_credito' => 1000,
            'porcentaje_interes' => 0,
            'descuento_aplicado' => 0,
            'saldo_actual' => 1000,
            'es_adicional' => false,
            'llamada_cliente' => false,
            'revisado' => false,
            'analizado' => false,
            'por_renovar' => false,
            'segundo_recorrido' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $page = app(CreateAbonos::class);
        $page->currentRutaId = 10;

        $data = [
            'id_cliente' => 1,
            'monto_abono' => 2000,
            'es_devolucion' => false,
            'conceptosabonos' => [
                [
                    'tipo_concepto' => 'Efectivo',
                    'monto' => 2000,
                    'referencia' => '',
                    'foto_comprobante' => null,
                ],
            ],
        ];

        $this->expectException(\Exception::class);
        $this->callProtected($page, 'mutateFormDataBeforeCreate', [$data]);

        $credito = Creditos::findOrFail(100);
        $this->assertEquals(1000.00, (float) $credito->saldo_actual);
    }

    public function test_eliminar_abono_restaura_saldo_actual_cuando_no_es_devolucion(): void
    {
        \App\Models\Clientes::query()->create([
            'id_cliente' => 1,
            'id_ruta' => 10,
            'activo' => true,
            'nombre' => 'Juan',
            'apellido' => 'Perez',
            'nombre_completo' => 'Juan Perez',
        ]);

        DB::table('creditos')->insert([
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'fecha_credito' => now()->toDateString(),
            'valor_credito' => 1000,
            'porcentaje_interes' => 0,
            'descuento_aplicado' => 0,
            'saldo_actual' => 900,
            'es_adicional' => false,
            'llamada_cliente' => false,
            'revisado' => false,
            'analizado' => false,
            'por_renovar' => false,
            'segundo_recorrido' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $credito = Creditos::findOrFail(100);

        DB::table('abonos')->insert([
            'id_abono' => 500,
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'id_usuario' => auth()->id(),
            'monto_abono' => 100,
            'saldo_anterior' => 1000,
            'saldo_posterior' => 900,
            'es_devolucion' => false,
            'fecha_pago' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $abono = Abonos::findOrFail(500);
        $this->assertTrue(auth()->user()->can('delete', $abono));

        $page = app(CreateAbonos::class);
        $page->deleteMobileAbono($abono->id_abono);

        $credito->refresh();
        $this->assertEquals(1000.00, (float) $credito->saldo_actual);
        $this->assertDatabaseMissing('abonos', ['id_abono' => 500]);
    }

    public function test_eliminar_abono_no_modifica_saldo_cuando_es_devolucion(): void
    {
        \App\Models\Clientes::query()->create([
            'id_cliente' => 1,
            'id_ruta' => 10,
            'activo' => true,
            'nombre' => 'Juan',
            'apellido' => 'Perez',
            'nombre_completo' => 'Juan Perez',
        ]);

        DB::table('creditos')->insert([
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'fecha_credito' => now()->toDateString(),
            'valor_credito' => 1000,
            'porcentaje_interes' => 0,
            'descuento_aplicado' => 0,
            'saldo_actual' => 900,
            'es_adicional' => false,
            'llamada_cliente' => false,
            'revisado' => false,
            'analizado' => false,
            'por_renovar' => false,
            'segundo_recorrido' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $credito = Creditos::findOrFail(100);

        DB::table('abonos')->insert([
            'id_abono' => 500,
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'id_usuario' => auth()->id(),
            'monto_abono' => 100,
            'saldo_anterior' => 900,
            'saldo_posterior' => 900,
            'es_devolucion' => true,
            'fecha_pago' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $abono = Abonos::findOrFail(500);
        $this->assertTrue(auth()->user()->can('delete', $abono));

        $page = app(CreateAbonos::class);
        $page->deleteMobileAbono($abono->id_abono);

        $credito->refresh();
        $this->assertEquals(900.00, (float) $credito->saldo_actual);
        $this->assertDatabaseMissing('abonos', ['id_abono' => 500]);
    }

    public function test_editar_abono_ajusta_saldo_por_diferencia(): void
    {
        \App\Models\Clientes::query()->create([
            'id_cliente' => 1,
            'id_ruta' => 10,
            'activo' => true,
            'nombre' => 'Juan',
            'apellido' => 'Perez',
            'nombre_completo' => 'Juan Perez',
        ]);

        DB::table('creditos')->insert([
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'fecha_credito' => now()->toDateString(),
            'valor_credito' => 1000,
            'porcentaje_interes' => 0,
            'descuento_aplicado' => 0,
            'saldo_actual' => 900,
            'es_adicional' => false,
            'llamada_cliente' => false,
            'revisado' => false,
            'analizado' => false,
            'por_renovar' => false,
            'segundo_recorrido' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $credito = Creditos::findOrFail(100);

        DB::table('abonos')->insert([
            'id_abono' => 500,
            'id_credito' => 100,
            'id_cliente' => 1,
            'id_ruta' => 10,
            'id_usuario' => auth()->id(),
            'monto_abono' => 100,
            'saldo_anterior' => 1000,
            'saldo_posterior' => 900,
            'es_devolucion' => false,
            'fecha_pago' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $abono = Abonos::findOrFail(500);

        $abono->monto_abono = 150;
        $abono->save();

        $page = app(EditAbonos::class);
        $this->setProtected($page, 'record', $abono->fresh());
        $page->originalMontoAbono = 100.0;
        $page->originalEsDevolucion = false;

        $this->callProtected($page, 'afterSave', []);

        $credito->refresh();
        $abono->refresh();

        $this->assertEquals(850.00, (float) $credito->saldo_actual);
        $this->assertEquals(1000.00, (float) $abono->saldo_anterior);
        $this->assertEquals(850.00, (float) $abono->saldo_posterior);
    }

    private function callProtected(object $object, string $method, array $args)
    {
        $ref = new \ReflectionClass($object);
        $m = $ref->getMethod($method);
        $m->setAccessible(true);
        return $m->invokeArgs($object, $args);
    }

    private function setProtected(object $object, string $property, mixed $value): void
    {
        $ref = new \ReflectionClass($object);
        while (! $ref->hasProperty($property) && $ref = $ref->getParentClass()) {}
        $prop = $ref->getProperty($property);
        $prop->setAccessible(true);
        $prop->setValue($object, $value);
    }
}
