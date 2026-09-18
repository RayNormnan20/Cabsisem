<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AlquilerConfiguracion extends Model
{
    use HasFactory;

    protected $table = 'alquiler_configuraciones';
    protected $primaryKey = 'id_alquiler_configuracion';

    protected $fillable = [
        'id_alquiler',
        'vigencia_desde',
        'precio_mensual',
        'aplica_impuesto',
        'porcentaje_impuesto',
    ];

    protected $casts = [
        'vigencia_desde' => 'date',
        'precio_mensual' => 'decimal:2',
        'aplica_impuesto' => 'boolean',
        'porcentaje_impuesto' => 'decimal:2',
    ];

    public function alquiler()
    {
        return $this->belongsTo(Alquiler::class, 'id_alquiler', 'id_alquiler');
    }
}
