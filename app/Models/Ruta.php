<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Ruta extends Model
{
    use HasFactory;

    protected $table = 'ruta';
    protected $primaryKey = 'id_ruta';

    protected $fillable = [
        'nombre',
        'codigo',
        'id_oficina',
        'id_usuario',
        'creada_en',
        'activa',
        'id_tipo_documento',
        'id_tipo_cobro',
        'agregar_ceros_cantidades',
        'porcentajes_credito',
        'editar_interes_credito',
        'considerar_domingos_pago',
        'enrutamiento_automatico',
        'cobradores_agregan_gastos',
        'cierre_horario_activo',
        'cierre_hora_desde',
        'cierre_hora_hasta',
    ];

    protected $casts = [
        'activa' => 'boolean',
        'agregar_ceros_cantidades' => 'boolean',
        'creada_en' => 'date',
        'editar_interes_credito' => 'boolean',
        'considerar_domingos_pago' => 'boolean',
        'enrutamiento_automatico' => 'boolean',
        'cobradores_agregan_gastos' => 'boolean',
        'cierre_horario_activo' => 'boolean',
        'cierre_hora_desde' => 'integer',
        'cierre_hora_hasta' => 'integer',
    ];

    // Relación con Oficina
    public function oficina()
    {
        return $this->belongsTo(Oficina::class, 'id_oficina', 'id_oficina');
    }


// Agrega esta relación al modelo
public function usuarios()
{
    return $this->belongsToMany(User::class, 'usuario_ruta', 'id_ruta', 'user_id');
}


    // Relación con TipoDocumento
    public function tipoDocumento()
    {
        return $this->belongsTo(TipoDocumento::class, 'id_tipo_documento', 'id_tipo_documento');
    }

    // Relación con TipoCobro
    public function tipoCobro()
    {
        return $this->belongsTo(TipoCobro::class, 'id_tipo_cobro', 'id_tipo_cobro');
    }

    /**
     * Relación con los clientes a través de los créditos
     * Obtiene todos los clientes que tienen créditos en esta ruta
     */
    public function clientes()
    {
        return $this->hasManyThrough(
            Clientes::class,
            Creditos::class,
            'id_ruta', // Foreign key on Creditos table
            'id_cliente', // Foreign key on Clientes table
            'id_ruta', // Local key on Ruta table
            'id_cliente' // Local key on Creditos table
        )->distinct();
    }

    /**
     * Relación directa con los créditos de esta ruta
     */
    public function creditos()
    {
        return $this->hasMany(Creditos::class, 'id_ruta');
    }

    /**
     * Relación con abonos a través de créditos
     */
    public function abonos()
    {
        return $this->hasManyThrough(
            Abonos::class,
            Creditos::class,
            'id_ruta', // FK en créditos
            'id_credito', // FK en abonos
            'id_ruta', // PK en ruta
            'id_credito' // PK en créditos
        );
    }

    /**
     * Scope para rutas activas
     */
    public function scopeActivas($query)
    {
        return $query->where('activa', true);
    }

    /**
     * Scope para rutas de un usuario específico (ahora usa la relación muchos-a-muchos)
     */
    public function scopeDeUsuario($query, $userId)
    {
        return $query->whereHas('usuarios', function($q) use ($userId) {
            $q->where('users.id', $userId);
        });
    }

    /**
     * Scope para rutas de una oficina específica
     */
    public function scopeDeOficina($query, $oficinaId)
    {
        return $query->where('id_oficina', $oficinaId);
    }

    /**
     * Obtener el nombre completo de la ruta (con código)
     */
    public function getNombreCompletoAttribute()
    {
        return "{$this->codigo} - {$this->nombre}";
    }

    /**
     * Verificar si la ruta pertenece a un usuario (ahora verifica la relación muchos-a-muchos)
     */
    public function perteneceAUsuario($userId)
    {
        return $this->usuarios()->where('users.id', $userId)->exists();
    }

    /**
     * Obtener el usuario principal (alias para compatibilidad)
     */
    public function getUsuarioAttribute()
    {
        return $this->usuarioPrincipal;
    }

    public function estaCerradaParaRegistrar(?Carbon $now = null): bool
    {
        $activa = (bool) ($this->activa ?? false);
        $cierreHorarioActivo = (bool) ($this->cierre_horario_activo ?? false);

        if ($activa) {
            return false;
        }

        if (! $cierreHorarioActivo) {
            return true;
        }

        $desde = $this->cierre_hora_desde;
        $hasta = $this->cierre_hora_hasta;

        if ($desde === null || $hasta === null) {
            return true;
        }

        $desde = (int) $desde;
        $hasta = (int) $hasta;

        if ($desde < 0 || $desde > 23 || $hasta < 0 || $hasta > 23) {
            return true;
        }

        $hour = ($now ?? now())->hour;

        if ($desde === $hasta) {
            return true;
        }

        if ($desde < $hasta) {
            $enRango = $hour >= $desde && $hour < $hasta;
        } else {
            $enRango = $hour >= $desde || $hour < $hasta;
        }

        if (! $enRango) {
            $this->forceFill(['activa' => true])->save();
            return false;
        }

        return true;
    }
}