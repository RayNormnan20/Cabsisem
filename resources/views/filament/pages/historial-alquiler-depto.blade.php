<x-filament::page>
    <div class="space-y-4">
        <x-filament::card>
            <div class="px-4 pt-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Historial de Alquiler —
                    {{ $this->departamento->edificio->nombre ?? 'N/A' }} /
                    {{ $this->departamento->numero_departamento }}</h2>
                @if(!$this->tieneActivo)
                <a href="{{ \App\Filament\Resources\AlquileresResource::getUrl('create') }}?prefillDepartamento={{ $this->departamento->id_departamento }}"
                    class="px-3 py-2 bg-primary-600 hover:bg-primary-700 text-white text-sm rounded-md shadow-sm">Crear
                    Alquiler</a>
                @endif
            </div>
            <div class="p-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Cliente</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Inicio</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Fin</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Estado</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Precio</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($this->alquileres as $alquiler)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-200">
                                <button wire:click="verPagos({{ $alquiler->id_alquiler }})"
                                    class="text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 font-medium">
                                    {{ $alquiler->inquilino->nombre_completo ?? 'N/A' }}
                                </button>
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300">
                                {{ \Carbon\Carbon::parse($alquiler->fecha_inicio)->format('d/m/Y') }}</td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300">
                                @php
                                    $fin = $alquiler->fecha_fin;
                                    if (!$fin && ($alquiler->estado_alquiler ?? null) === 'finalizado') {
                                        $fin = $alquiler->updated_at ?? null;
                                    }
                                @endphp
                                {{ $fin ? \Carbon\Carbon::parse($fin)->format('d/m/Y') : '—' }}
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300">
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $alquiler->estado_alquiler === 'activo' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300' }}">
                                    {{ ucfirst($alquiler->estado_alquiler) }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300 font-medium">S/
                                {{ number_format($alquiler->precio_mensual, 2) }}</td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300 text-right">
                                <div class="flex justify-end gap-2">
                                    @php
                                        $puedeEditarAlquiler = auth()->user()?->can('Actualizar Alquiler')
                                            && (
                                                $alquiler->estado_alquiler !== 'finalizado'
                                                || (
                                                    $alquiler->esUltimoDelDepartamento()
                                                    && !$alquiler->tieneOtroActivoEnDepartamento()
                                                )
                                            );
                                    @endphp
                                    @if($puedeEditarAlquiler)
                                        <form method="POST" action="{{ route('alquileres.edit-from-historial', ['record' => $alquiler->id_alquiler]) }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="return_url" value="{{ $this->returnUrl }}?alquilerId={{ $alquiler->id_alquiler }}">
                                            <input type="hidden" name="departamento_id" value="{{ $this->departamento?->id_departamento }}">
                                            <input type="hidden" name="alquiler_id" value="{{ $alquiler->id_alquiler }}">
                                            <button type="submit" class="inline-flex items-center px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-gray-800 hover:bg-black text-white transition-all shadow-sm active:scale-95 border border-gray-700">
                                                <svg class="w-3 h-3 mr-1.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                </svg>
                                                Editar
                                            </button>
                                        </form>
                                    @endif
                                    @if($alquiler->estado_alquiler === 'activo')
                                    <button wire:click="abrirConfirmacion({{ $alquiler->id_alquiler }})"
                                        class="px-3 py-1 text-xs bg-red-600 hover:bg-red-700 text-white rounded transition-colors shadow-sm">Finalizar
                                        Alquiler</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Sin registros</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::card>

        @if($this->alquilerSeleccionadoId)
        <x-filament::card>
            @php
                $alquilerSel = null;
                try {
                    $alquilerSel = $this->alquileres?->firstWhere('id_alquiler', $this->alquilerSeleccionadoId);
                } catch (\Throwable $e) {
                    $alquilerSel = null;
                }
                $alquilerInicio = $alquilerSel?->fecha_inicio ? \Carbon\Carbon::parse($alquilerSel->fecha_inicio)->format('d/m/Y') : null;
                $alquilerFin = $alquilerSel?->fecha_fin ? \Carbon\Carbon::parse($alquilerSel->fecha_fin)->format('d/m/Y') : null;
                if (!$alquilerFin && ($alquilerSel?->estado_alquiler ?? null) === 'finalizado' && $alquilerSel?->updated_at) {
                    $alquilerFin = \Carbon\Carbon::parse($alquilerSel->updated_at)->format('d/m/Y');
                }
            @endphp
            <div class="px-4 pt-4 flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-md font-semibold text-gray-900 dark:text-white">Abonos del Cliente</h3>
                    @if($alquilerInicio || $alquilerFin)
                        <div class="mt-1 inline-flex items-center gap-2 rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30">
                            <span>Ingreso:</span>
                            <span class="font-black">{{ $alquilerInicio ?? '—' }}</span>
                            <span class="text-amber-700/80 dark:text-amber-200/70">·</span>
                            <span>Fin:</span>
                            <span class="font-black">{{ $alquilerFin ?? '—' }}</span>
                        </div>
                    @endif
                </div>
            </div>
            <div class="p-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Fecha</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Monto</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Método</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Tipo</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Mes</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Usuario</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Comprobantes</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($this->pagosCliente as $pago)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300">
                                {{ \Carbon\Carbon::parse($pago['fecha_pago'])->format('d/m/Y') }}</td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-200 font-medium">S/ {{ number_format($pago['monto_pagado'], 2) }}
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300">
                                @php
                                $metodo = (string) ($pago['metodo_pago'] ?? '');
                                $metodoLabel = $metodo === 'efectivo' ? 'Efectivo' : ucfirst($metodo);
                                @endphp
                                {{ $metodoLabel }}
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300">
                                @php
                                $tipo = (string) ($pago['tipo_pago'] ?? 'alquiler');
                                $tipoLabel = match ($tipo) {
                                    'garantia' => 'Garantía',
                                    'impuesto' => 'Impuesto',
                                    default => 'Alquiler',
                                };
                                $tipoClass = match ($tipo) {
                                    'garantia' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400',
                                    'impuesto' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-400',
                                    default => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400',
                                };
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $tipoClass }}">
                                    {{ $tipoLabel }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300">
                                @php
                                $meses = [
                                1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
                                5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
                                9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
                                ];
                                $mesNumero = (int) ($pago['mes_correspondiente'] ??
                                \Carbon\Carbon::parse($pago['fecha_pago'])->format('n'));
                                $mesTexto = $meses[$mesNumero] ?? '—';
                                @endphp
                                {{ $mesTexto }}
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300">
                                {{ $pago['usuario_registro']['name'] ?? ($pago['usuarioRegistro']['name'] ?? 'N/A') }}
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300 text-right">
                                @php
                                $tieneFotos = !empty($pago['foto_1_path']) || !empty($pago['foto_2_path']) ||
                                !empty($pago['foto_3_path']);
                                @endphp
                                @if($tieneFotos)
                                <button wire:click="abrirFotosPago({{ $pago['id_pago_alquiler'] }})"
                                    class="inline-flex items-center px-2 py-1 text-xs rounded bg-blue-600 hover:bg-blue-700 text-white shadow-sm transition-colors">
                                    Ver fotos
                                </button>
                                @else
                                —
                                @endif
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-300 text-right">
                                <div class="inline-flex items-center gap-2">
                                    @if($this->puedeModificarPagos && auth()->user()?->can('Editar Abono Historial Alquiler Dep'))
                                    <form method="POST"
                                        action="{{ route('pago-alquilers.edit-from-historial', ['record' => $pago['id_pago_alquiler']]) }}">
                                        @csrf
                                        <input type="hidden" name="return_url" value="{{ $this->returnUrl }}">
                                        <input type="hidden" name="departamento_id"
                                            value="{{ $this->departamento?->id_departamento }}">
                                        <input type="hidden" name="alquiler_id"
                                            value="{{ $this->alquilerSeleccionadoId }}">
                                        <button type="submit"
                                            class="inline-flex items-center px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-gray-800 hover:bg-black text-white transition-all shadow-sm active:scale-95 border border-gray-700">
                                            <svg class="w-3 h-3 mr-1.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                            </svg>
                                            Editar
                                        </button>
                                    </form>
                                    @endif
                                    @if($this->puedeModificarPagos && auth()->user()?->can('Eliminar Abono Historial Alquiler Dep'))
                                    <button wire:click="confirmarEliminarPago({{ $pago['id_pago_alquiler'] }})"
                                        class="inline-flex items-center px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-white hover:bg-red-50 text-red-600 transition-all shadow-sm active:scale-95 border border-red-200 dark:bg-gray-800 dark:hover:bg-red-900/20 dark:border-red-900/30 dark:text-red-400">
                                        <svg class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                        Eliminar
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Sin abonos</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::card>
        @endif

        @if($this->confirmandoFinalizacion)
        <div class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/40" wire:click="cancelarConfirmacion"></div>
            <div class="relative bg-white dark:bg-gray-900 rounded-lg shadow-xl w全文 max-w-md p-6">
                <h3 class="text-lg font-semibold mb-2">Confirmar finalización</h3>
                <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">¿Desea finalizar este alquiler? El departamento
                    pasará a estado Disponible.</p>
                <div class="flex justify-end gap-2">
                    <button wire:click="cancelarConfirmacion"
                        class="px-3 py-2 text-sm bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded">Cancelar</button>
                    <button wire:click="finalizarAlquiler({{ $this->alquilerAConfirmarId }})"
                        class="px-3 py-2 text-sm bg-red-600 hover:bg-red-700 text-white rounded">Finalizar</button>
                </div>
            </div>
        </div>
        @endif

        @if($this->visualizandoFotos)
        <div class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/60" wire:click="cerrarFotosPago"></div>
            <div class="relative bg-white dark:bg-gray-900 rounded-lg shadow-xl w-full max-w-2xl p-4">
                <div x-data="{ i: 0, fotos: @js($this->fotosPago) }" class="relative">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-md font-semibold">Fotos del Pago</h3>
                        <div class="text-sm text-gray-500">Imagen <span x-text="i + 1"></span>/<span
                                x-text="fotos.length"></span></div>
                    </div>
                    <div
                        class="relative w-full h-[360px] bg-gray-100 dark:bg-gray-800 flex items-center justify-center rounded">
                        <template x-if="fotos.length > 0">
                            <img :src="fotos[i]" alt="Foto" class="max-h-[340px] max-w-full rounded shadow" />
                        </template>
                        <template x-if="fotos.length === 0">
                            <div class="text-gray-500">Sin fotos</div>
                        </template>
                        <button type="button"
                            class="absolute left-2 top-1/2 -translate-y-1/2 px-3 py-2 bg-gray-700/70 text-white rounded"
                            @click="i = (i - 1 + fotos.length) % fotos.length" x-show="fotos.length > 1">◀</button>
                        <button type="button"
                            class="absolute right-2 top-1/2 -translate-y-1/2 px-3 py-2 bg-gray-700/70 text-white rounded"
                            @click="i = (i + 1) % fotos.length" x-show="fotos.length > 1">▶</button>
                    </div>
                    <div class="mt-3 flex justify-end">
                        <button wire:click="cerrarFotosPago"
                            class="px-3 py-2 text-sm bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($this->confirmandoEliminacionPago)
        <div class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/40" wire:click="cancelarEliminarPago"></div>
            <div class="relative bg-white dark:bg-gray-900 rounded-lg shadow-xl w-full max-w-md p-6">
                <h3 class="text-lg font-semibold mb-2">Confirmar eliminación</h3>
                <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">¿Desea eliminar este abono del historial?</p>
                <div class="flex justify-end gap-2">
                    <button wire:click="cancelarEliminarPago"
                        class="px-3 py-2 text-sm bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded">Cancelar</button>
                    <button wire:click="eliminarPago"
                        class="px-3 py-2 text-sm bg-red-600 hover:bg-red-700 text-white rounded">Eliminar</button>
                </div>
            </div>
        </div>
        @endif
    </div>
</x-filament::page>
