<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permiso exclusivo para el filtro de fecha del listado de "Comprobantes de
 * Abonos".
 *
 * Se separa de "Actualizar Comprobante Abono" para poder mostrar (u ocultar) el
 * filtro de fecha sin necesidad de otorgar permisos de edicion.
 */
return new class extends Migration
{
    private const PERMISSION = 'Filtrar Comprobante Abono';

    public function up(): void
    {
        Permission::firstOrCreate(['name' => self::PERMISSION]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', self::PERMISSION)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
