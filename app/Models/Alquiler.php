<?php

namespace App\Models;

use App\Events\AlquilerCreated;
use App\Events\AlquilerUpdated;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

class Alquiler extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'alquileres';
    protected $primaryKey = 'id_alquiler';

    protected $fillable = [
        'id_departamento',
        'id_cliente_alquiler', // Inquilino
        'fecha_inicio',
        'fecha_fin',
        'precio_mensual',
        'deposito_garantia',
        'fecha_proximo_pago',
        'dia_pago', // Día del mes para pago
        'estado_alquiler', // activo, finalizado, suspendido
        'tipo_alquiler',
        'observaciones',
        'documento_formal_path', // Ruta del documento formal (PDF o imagen)
        'contrato_path', // Ruta del archivo del contrato
        'imagen_1_path', // Imagen opcional 1
        'imagen_2_path', // Imagen opcional 2
        'imagen_3_path', // Imagen opcional 3
        'video_path', // Video opcional del alquiler
        'id_usuario_creador'
    ];

    protected $casts = [
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'fecha_proximo_pago' => 'date',
        'precio_mensual' => 'decimal:2',
        'deposito_garantia' => 'decimal:2',
        'dia_pago' => 'integer',
        'tipo_alquiler' => 'integer',
    ];

    // Relación con Departamento
    public function departamento()
    {
        return $this->belongsTo(Departamento::class, 'id_departamento', 'id_departamento');
    }

    // Relación con ClienteAlquiler (inquilino)
    public function inquilino()
    {
        return $this->belongsTo(ClienteAlquiler::class, 'id_cliente_alquiler', 'id_cliente_alquiler');
    }

    // Relación con usuario creador
    public function creador()
    {
        return $this->belongsTo(User::class, 'id_usuario_creador');
    }

    // Relación con pagos de alquiler
    public function pagos()
    {
        return $this->hasMany(PagoAlquiler::class, 'id_alquiler', 'id_alquiler');
    }

    // Accessor para URL del contrato
    public function getContratoUrlAttribute()
    {
        return $this->contrato_path ? asset('storage/' . $this->contrato_path) : null;
    }

    public function getDocumentoFormalUrlAttribute()
    {
        return $this->documento_formal_path ? asset('storage/' . $this->documento_formal_path) : null;
    }

    public function getDocumentoFormalExtensionAttribute(): ?string
    {
        if (!$this->documento_formal_path) {
            return null;
        }

        return strtolower((string) pathinfo($this->documento_formal_path, PATHINFO_EXTENSION));
    }

    public function documentoFormalEsPdf(): bool
    {
        return $this->documento_formal_extension === 'pdf';
    }

    public function documentoFormalEsImagen(): bool
    {
        return in_array($this->documento_formal_extension, ['jpg', 'jpeg', 'png', 'webp'], true);
    }

    public function getVideoUrlAttribute()
    {
        return $this->video_path ? asset('storage/' . $this->video_path) : null;
    }

    // Scope para alquileres activos
    public function scopeActivos($query)
    {
        return $query->where('estado_alquiler', 'activo');
    }

    // Scope para alquileres vencidos
    public function scopeVencidos($query)
    {
        return $query->where('fecha_proximo_pago', '<', Carbon::now())
                    ->where('estado_alquiler', 'activo');
    }

    public function tieneOtroActivoEnDepartamento(): bool
    {
        return self::query()
            ->where('id_departamento', $this->id_departamento)
            ->where('estado_alquiler', 'activo')
            ->where('id_alquiler', '!=', $this->id_alquiler)
            ->exists();
    }

    public function tieneAlquilerPosteriorEnDepartamento(): bool
    {
        $alquilerIdActual = (int) $this->id_alquiler;
        $fechaInicioActual = $this->fecha_inicio
            ? Carbon::parse($this->fecha_inicio)->toDateString()
            : null;

        $query = self::query()
            ->where('id_departamento', $this->id_departamento)
            ->where('id_alquiler', '!=', $alquilerIdActual);

        if (!$fechaInicioActual) {
            return $query->where('id_alquiler', '>', $alquilerIdActual)->exists();
        }

        return $query
            ->where(function ($subQuery) use ($fechaInicioActual, $alquilerIdActual) {
                $subQuery->whereDate('fecha_inicio', '>', $fechaInicioActual)
                    ->orWhere(function ($sameDateQuery) use ($fechaInicioActual, $alquilerIdActual) {
                        $sameDateQuery->whereDate('fecha_inicio', '=', $fechaInicioActual)
                            ->where('id_alquiler', '>', $alquilerIdActual);
                    });
            })
            ->exists();
    }

    public function esUltimoDelDepartamento(): bool
    {
        return !$this->tieneAlquilerPosteriorEnDepartamento();
    }

    public function calcularTotalProgramadoDelMes(Carbon $fechaMes, ?Carbon $fechaReferencia = null): float
    {
        $precioMensual = (float) ($this->precio_mensual ?? 0);
        $fechaInicio = $this->fecha_inicio ? Carbon::parse($this->fecha_inicio) : null;

        if (!$fechaInicio || $precioMensual <= 0) {
            return 0.0;
        }

        $fechaReferencia = ($fechaReferencia ?? Carbon::now())->copy();
        $fechaFin = $this->fecha_fin ? Carbon::parse($this->fecha_fin) : null;
        $mesEvaluado = $fechaMes->copy()->startOfMonth();
        $diasBase = 30;
        $totalDelMes = $precioMensual;

        if ($mesEvaluado->isSameMonth($fechaInicio)) {
            // El primer mes solo debe considerar 30 días y no contar el mismo día de inicio.
            $diaInicio = min(max((int) $fechaInicio->day, 1), $diasBase);
            $diasCobrar = max(0, $diasBase - $diaInicio);
            $totalDelMes = round(($precioMensual / $diasBase) * $diasCobrar, 2);
        } elseif ($fechaFin && $mesEvaluado->isSameMonth($fechaFin)) {
            $diaFin = min(max((int) $fechaFin->day, 1), $diasBase);
            $diasCobrar = $diaFin;
            $totalDelMes = round(($precioMensual / $diasBase) * $diasCobrar, 2);
        } elseif ($mesEvaluado->isSameMonth($fechaReferencia)) {
            $diasTranscurridos = min(max((int) $fechaReferencia->day, 1), $diasBase);
            $totalDelMes = round(($precioMensual / $diasBase) * $diasTranscurridos, 2);
        }

        return round(min(max($totalDelMes, 0), $precioMensual), 2);
    }

    // Método para calcular la deuda total acumulada
    public function getDeudaTotalAttribute()
    {
        $fechaInicio = Carbon::parse($this->fecha_inicio);
        $fechaActual = Carbon::now();
        $fechaFin = $this->fecha_fin ? Carbon::parse($this->fecha_fin) : null;

        $fechaLimite = $fechaFin && $fechaFin->lt($fechaActual) ? $fechaFin : $fechaActual;
        $cursorMes = $fechaInicio->copy()->startOfMonth();

        $totalDeuda = 0;

        while ($cursorMes->lte($fechaLimite->copy()->startOfMonth())) {
            $abonosDelMes = (float) $this->pagos()
                ->where('mes_correspondiente', $cursorMes->month)
                ->where('ano_correspondiente', $cursorMes->year)
                ->where('tipo_pago', 'alquiler')
                ->sum('monto_pagado');

            $totalDelMes = $this->calcularTotalProgramadoDelMes($cursorMes, $fechaActual);
            $deudaMes = max(0, $totalDelMes - $abonosDelMes);
            $totalDeuda += $deudaMes;

            $cursorMes->addMonth();
        }

        return round($totalDeuda, 2);
    }

    // Método para calcular días de atraso
    public function getDiasAtrasoAttribute()
    {
        if ($this->fecha_proximo_pago && $this->fecha_proximo_pago < Carbon::now()) {
            return Carbon::now()->diffInDays($this->fecha_proximo_pago);
        }
        return 0;
    }

    protected static function boot()
    {
        parent::boot();

        static::created(function ($alquiler) {
            AlquilerCreated::dispatch($alquiler);
        });

        static::updated(function ($alquiler) {
            AlquilerUpdated::dispatch($alquiler);
        });

        static::deleting(function ($alquiler) {
            // Cuando se elimina un alquiler, cambiar el estado del departamento a 'Disponible'
            // solo si el estado actual es 'Ocupado' (id_estado_departamento = 2)
            $departamento = $alquiler->departamento;
            if ($departamento && $departamento->id_estado_departamento == 2) { // 2 = Ocupado
                $departamento->id_estado_departamento = 1; // 1 = Disponible
                $departamento->save();
            }
        });
    }
}
