<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos para la gestion de los comprobantes de abono enviados al cliente.
 *
 * Con estos permisos se controla que usuarios ven (o no) la vista de
 * "Comprobantes de Abonos" en el panel web, replicando el patron de los
 * permisos de abonos/conceptos.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'Listar Comprobantes Abonos',
        'Ver Comprobante Abono',
        'Enviar Comprobante Abono',
        'Actualizar Comprobante Abono',
        'Eliminar Comprobante Abono',
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
