<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;
use Spatie\LaravelSettings\Exceptions\SettingAlreadyExists;

class AddCuentaBancariaToGeneralSettings extends SettingsMigration
{
    public function up(): void
    {
        try {
            $this->migrator->add('general.cuenta_bancaria_nombre', '');
        } catch (SettingAlreadyExists $e) {}

        try {
            $this->migrator->add('general.cuenta_bancaria_numero', '');
        } catch (SettingAlreadyExists $e) {}
    }

    public function down(): void
    {
        try {
            $this->migrator->delete('general.cuenta_bancaria_nombre');
            $this->migrator->delete('general.cuenta_bancaria_numero');
        } catch (\Exception $e) {}
    }
}
