<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Comprobante de abono enviado al cliente (imagen o PDF).
 *
 * Se registra al compartir desde el celular el comprobante de un abono en
 * EFECTIVO y permite gestionar, desde el panel web, si se envio o no al
 * cliente, ademas del archivo subido por el dispositivo.
 */
class ComprobanteAbono extends Model
{
    use SoftDeletes;

    protected $table = 'comprobantes_abono';
    protected $primaryKey = 'id_comprobante_abono';

    protected $fillable = [
        'client_uuid',
        'id_abono',
        'id_cliente',
        'id_ruta',
        'id_usuario',
        'cliente_nombre',
        'monto',
        'fecha_abono',
        'formato',
        'archivo',
        'enviado',
        'fecha_envio',
        'canal',
        'observaciones',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'fecha_abono' => 'datetime',
        'fecha_envio' => 'datetime',
        'enviado' => 'boolean',
    ];

    public function abono()
    {
        return $this->belongsTo(Abonos::class, 'id_abono');
    }

    public function cliente()
    {
        return $this->belongsTo(Clientes::class, 'id_cliente');
    }

    public function ruta()
    {
        return $this->belongsTo(Ruta::class, 'id_ruta');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($comprobante) {
            if (! $comprobante->id_usuario) {
                $comprobante->id_usuario = auth()->id();
            }
        });
    }
}
