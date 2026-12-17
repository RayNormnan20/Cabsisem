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
        'aplica_impuesto_formal',
        'porcentaje_impuesto_formal',
        'impuesto_aplica_desde',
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
        'aplica_impuesto_formal' => 'boolean',
        'porcentaje_impuesto_formal' => 'decimal:2',
        'impuesto_aplica_desde' => 'date',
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

    public function configuraciones()
    {
        return $this->hasMany(AlquilerConfiguracion::class, 'id_alquiler', 'id_alquiler');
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

    public function asegurarConfiguracionInicial(): void
    {
        if ($this->configuraciones()->exists()) {
            return;
        }

        $vigenciaDesde = ($this->fecha_inicio ? Carbon::parse($this->fecha_inicio) : Carbon::now())
            ->copy()
            ->startOfMonth();

        $this->configuraciones()->create([
            'vigencia_desde' => $vigenciaDesde->toDateString(),
            'precio_mensual' => (float) ($this->precio_mensual ?? 0),
            'aplica_impuesto' => (bool) ($this->aplica_impuesto_formal ?? false),
            'porcentaje_impuesto' => (float) ($this->porcentaje_impuesto_formal ?? 5),
        ]);
    }

    /**
     * Devuelve la lista de meses del alquiler (formato Y-m) desde fecha_inicio
     * hasta fecha_fin (o 12 meses después de la fecha actual si no hay fecha_fin).
     */
    public function mesesDelAlquiler(): array
    {
        $fechaInicio = $this->fecha_inicio
            ? Carbon::parse($this->fecha_inicio)->startOfMonth()
            : Carbon::now()->startOfMonth();

        $fechaFin = $this->fecha_fin
            ? Carbon::parse($this->fecha_fin)->endOfMonth()
            : Carbon::now()->startOfMonth()->addMonth(12);

        $meses = [];
        $cursor = $fechaInicio->copy();

        while ($cursor->lte($fechaFin)) {
            $meses[] = $cursor->format('Y-m');
            $cursor->addMonth();
        }

        return $meses;
    }

    /**
     * Aplica una configuración (precio, impuesto) SOLO a los meses seleccionados.
     * Crea configuraciones de continuación en los meses no seleccionados para
     * preservar sus valores originales.
     */
    public function aplicarConfiguracionEnMeses(
        array $meses,
        float $nuevoPrecio,
        bool $nuevoAplicaImpuesto,
        float $nuevoPorcentajeImpuesto
    ): void {
        if (empty($meses)) {
            return;
        }

        $meses = array_values(array_unique($meses));
        sort($meses);
        $mesesSeleccionados = collect($meses);

        // Capturar configuraciones originales antes de modificar
        $configuracionesOriginales = $this->configuraciones()
            ->orderBy('vigencia_desde')
            ->get()
            ->keyBy(fn ($c) => Carbon::parse($c->vigencia_desde)->format('Y-m'));

        // Aplicar nuevos valores a cada mes seleccionado
        foreach ($mesesSeleccionados as $mes) {
            $fechaMes = Carbon::createFromFormat('Y-m', $mes)->startOfMonth();
            $configuracion = $this->configuraciones()
                ->whereDate('vigencia_desde', $fechaMes->toDateString())
                ->first();

            $payload = [
                'precio_mensual' => $nuevoPrecio,
                'aplica_impuesto' => $nuevoAplicaImpuesto,
                'porcentaje_impuesto' => $nuevoPorcentajeImpuesto,
            ];

            if ($configuracion) {
                $configuracion->update($payload);
            } else {
                $this->configuraciones()->create([
                    'vigencia_desde' => $fechaMes->toDateString(),
                    ...$payload,
                ]);
            }
        }

        // Para cada mes seleccionado, verificar el mes siguiente:
        // si no está seleccionado y no tiene configuración propia,
        // crear una configuración de continuación con los valores originales.
        foreach ($mesesSeleccionados as $mes) {
            $fechaMes = Carbon::createFromFormat('Y-m', $mes)->startOfMonth();
            $mesSiguiente = $fechaMes->copy()->addMonth();
            $keySiguiente = $mesSiguiente->format('Y-m');

            // Si el mes siguiente también está seleccionado, no hacer nada
            if ($mesesSeleccionados->contains($keySiguiente)) {
                continue;
            }

            // Si el mes siguiente ya tiene configuración propia, no hacer nada
            $tieneConfigPropia = $this->configuraciones()
                ->whereDate('vigencia_desde', $mesSiguiente->toDateString())
                ->exists();

            if ($tieneConfigPropia) {
                continue;
            }

            // Buscar los valores originales vigentes para el mes siguiente
            $configOriginal = $configuracionesOriginales
                ->filter(function ($c) use ($mesSiguiente) {
                    return Carbon::parse($c->vigencia_desde)->lte($mesSiguiente->copy()->endOfMonth());
                })
                ->sortByDesc('vigencia_desde')
                ->first();

            if ($configOriginal) {
                $this->configuraciones()->create([
                    'vigencia_desde' => $mesSiguiente->toDateString(),
                    'precio_mensual' => $configOriginal->precio_mensual,
                    'aplica_impuesto' => (bool) $configOriginal->aplica_impuesto,
                    'porcentaje_impuesto' => $configOriginal->porcentaje_impuesto,
                ]);
            }
        }
    }

    public function obtenerConfiguracionParaMes(Carbon $fechaMes): ?AlquilerConfiguracion
    {
        $this->asegurarConfiguracionInicial();

        return $this->configuraciones()
            ->whereDate('vigencia_desde', '<=', $fechaMes->copy()->startOfMonth()->toDateString())
            ->orderByDesc('vigencia_desde')
            ->first();
    }

    public function obtenerPrecioMensualParaMes(Carbon $fechaMes): float
    {
        $configuracion = $this->obtenerConfiguracionParaMes($fechaMes);

        if ($configuracion) {
            return round((float) ($configuracion->precio_mensual ?? 0), 2);
        }

        return round((float) ($this->precio_mensual ?? 0), 2);
    }

    public function aplicaImpuestoParaMes(Carbon $fechaMes): bool
    {
        if ((int) ($this->tipo_alquiler ?? 0) !== 1) {
            return false;
        }

        $configuracion = $this->obtenerConfiguracionParaMes($fechaMes);
        if (!$configuracion || !(bool) $configuracion->aplica_impuesto) {
            return false;
        }

        $vigenciaDesde = $configuracion->vigencia_desde
            ? Carbon::parse($configuracion->vigencia_desde)->startOfMonth()
            : null;

        return $vigenciaDesde ? $fechaMes->copy()->startOfMonth()->gte($vigenciaDesde) : false;
    }

    public function obtenerPorcentajeImpuestoParaMes(Carbon $fechaMes): float
    {
        $configuracion = $this->obtenerConfiguracionParaMes($fechaMes);

        if (!$configuracion) {
            return round((float) ($this->porcentaje_impuesto_formal ?? 0), 2);
        }

        return round((float) ($configuracion->porcentaje_impuesto ?? 0), 2);
    }

    public function impuestoDebeMostrarseOCobrarse(Carbon $fechaMes, ?Carbon $fechaReferencia = null): bool
    {
        if (!$this->aplicaImpuestoParaMes($fechaMes)) {
            return false;
        }

        $fechaReferencia = ($fechaReferencia ?? Carbon::now())->copy()->startOfMonth();
        $mesCobro = $fechaMes->copy()->startOfMonth()->addMonth();

        return $mesCobro->lte($fechaReferencia);
    }

    public function calcularImpuestoGeneradoDelMes(Carbon $fechaMes, ?Carbon $fechaReferencia = null): float
    {
        if (!$this->aplicaImpuestoParaMes($fechaMes)) {
            return 0.0;
        }

        $porcentaje = $this->obtenerPorcentajeImpuestoParaMes($fechaMes);
        if ($porcentaje <= 0) {
            return 0.0;
        }

        $baseDelMes = $this->calcularTotalProgramadoDelMes($fechaMes, $fechaReferencia);

        return round(($baseDelMes * $porcentaje) / 100, 2);
    }

    public function calcularImpuestoProgramadoDelMes(Carbon $fechaMes, ?Carbon $fechaReferencia = null): float
    {
        if (!$this->impuestoDebeMostrarseOCobrarse($fechaMes, $fechaReferencia)) {
            return 0.0;
        }

        return $this->calcularImpuestoGeneradoDelMes($fechaMes, $fechaReferencia);
    }

    public function calcularTotalProgramadoDelMes(Carbon $fechaMes, ?Carbon $fechaReferencia = null): float
    {
        $precioMensual = $this->obtenerPrecioMensualParaMes($fechaMes);
        $fechaInicio = $this->fecha_inicio ? Carbon::parse($this->fecha_inicio) : null;

        if (!$fechaInicio || $precioMensual <= 0) {
            return 0.0;
        }

        $fechaReferencia = ($fechaReferencia ?? Carbon::now())->copy();
        $fechaFin = $this->fecha_fin ? Carbon::parse($this->fecha_fin) : null;
        $mesEvaluado = $fechaMes->copy()->startOfMonth();
        $diasBase = 30;
        $totalDelMes = $precioMensual;

        if ($mesEvaluado->isSameMonth($fechaReferencia)) {
            // Mes actual: cobrar según los días transcurridos desde el inicio
            // del alquiler (o desde el inicio del mes si empezó antes).
            $diaInicioMes = $mesEvaluado->isSameMonth($fechaInicio)
                ? min(max((int) $fechaInicio->day, 1), $diasBase)
                : 1;
            $diaActual = min(max((int) $fechaReferencia->day, 1), $diasBase);
            $diasCobrar = max(1, $diaActual - $diaInicioMes + 1);
            $totalDelMes = round(($precioMensual / $diasBase) * $diasCobrar, 2);
        } elseif ($mesEvaluado->isSameMonth($fechaInicio)) {
            $diaInicio = min(max((int) $fechaInicio->day, 1), $diasBase);
            // Mes de inicio: si arranca el día 1 corresponde el mes completo (30 días);
            // si arranca otro día, se cobran los días restantes del mes (30 - día).
            $diasCobrar = $diaInicio === 1
                ? $diasBase
                : max(0, $diasBase - $diaInicio);
            $totalDelMes = round(($precioMensual / $diasBase) * $diasCobrar, 2);
        } elseif ($fechaFin && $mesEvaluado->isSameMonth($fechaFin)) {
            $diaFin = min(max((int) $fechaFin->day, 1), $diasBase);
            $diasCobrar = $diaFin;
            $totalDelMes = round(($precioMensual / $diasBase) * $diasCobrar, 2);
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

            $abonosImpuestoDelMes = (float) $this->pagos()
                ->where('mes_correspondiente', $cursorMes->month)
                ->where('ano_correspondiente', $cursorMes->year)
                ->where('tipo_pago', 'impuesto')
                ->sum('monto_pagado');

            $impuestoDelMes = $this->calcularImpuestoProgramadoDelMes($cursorMes, $fechaActual);
            $totalDeuda += max(0, $impuestoDelMes - $abonosImpuestoDelMes);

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
