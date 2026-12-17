<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comprobantes de abono enviados al cliente (imagen o PDF) por WhatsApp.
 *
 * El dispositivo genera el comprobante al registrar un abono EN EFECTIVO y lo
 * comparte desde el propio celular. Aqui se guarda el registro para poder
 * gestionar (listar/editar/eliminar) si el comprobante se envio o no, ademas
 * del archivo subido cuando el equipo recupera la conexion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comprobantes_abono', function (Blueprint $table) {
            $table->id('id_comprobante_abono');

            // Identificador generado en el dispositivo para evitar duplicados
            // cuando el comprobante creado sin conexion se sincroniza de nuevo.
            $table->uuid('client_uuid')->nullable();

            $table->unsignedBigInteger('id_abono')->nullable();
            $table->unsignedBigInteger('id_cliente')->nullable();
            $table->unsignedBigInteger('id_ruta')->nullable();
            $table->unsignedBigInteger('id_usuario')->nullable();

            // Datos que aparecen impresos en el comprobante (se guardan como
            // copia para no depender de que el abono/cliente siga existiendo).
            $table->string('cliente_nombre')->nullable();
            $table->decimal('monto', 12, 2)->default(0);
            $table->dateTime('fecha_abono')->nullable();

            // 'imagen' (PNG/JPG) o 'pdf'.
            $table->string('formato')->default('imagen');

            // Ruta del archivo subido en el disco public (storage/app/public).
            $table->string('archivo')->nullable();

            // Estado del envio: si el comprobante se compartio/envio al cliente.
            $table->boolean('enviado')->default(false);
            $table->dateTime('fecha_envio')->nullable();
            $table->string('canal')->nullable();

            $table->text('observaciones')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique('client_uuid', 'comprobantes_abono_client_uuid_unique');

            $table->foreign('id_abono')
                  ->references('id_abono')
                  ->on('abonos')
                  ->onDelete('cascade');

            $table->foreign('id_cliente')
                  ->references('id_cliente')
                  ->on('clientes')
                  ->onDelete('set null');

            $table->foreign('id_ruta')
                  ->references('id_ruta')
                  ->on('ruta')
                  ->onDelete('set null');

            $table->foreign('id_usuario')
                  ->references('id')
                  ->on('users')
                  ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comprobantes_abono');
    }
};
