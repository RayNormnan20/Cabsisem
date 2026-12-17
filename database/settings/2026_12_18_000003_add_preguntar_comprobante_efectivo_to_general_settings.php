<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;
use Spatie\LaravelSettings\Exceptions\SettingAlreadyExists;

class AddPreguntarComprobanteEfectivoToGeneralSettings extends SettingsMigration
{
    public function up(): void
    {
        try {
            // Si esta activo, al registrar un abono en EFECTIVO se ofrece enviar
            // el comprobante al cliente (imagen/PDF por WhatsApp). Se administra
            // aqui, en "Administrar la configuracion general", y de ahi baja al
            // movil (catalogos -> abono_flags). En la app el usuario solo lo VE,
            // y solo si tiene el permiso "Manage general settings".
            $this->migrator->add('general.preguntar_comprobante_efectivo', true);
        } catch (SettingAlreadyExists $e) {}
    }

    public function down(): void
    {
        try {
            $this->migrator->delete('general.preguntar_comprobante_efectivo');
        } catch (\Exception $e) {}
    }
}
