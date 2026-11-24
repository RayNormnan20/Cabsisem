<div class="mt-8 space-y-6">
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow overflow-hidden">
        <div class="bg-yellow-400 px-4 py-2">
            <h2 class="text-center font-bold text-black text-lg">PLANILLA RECAUDADOR ALQUILERES</h2>
        </div>

        <div class="bg-gray-100 dark:bg-gray-700 px-4 py-2">
            <h3 class="font-semibold text-gray-800 dark:text-gray-200">FORMALES</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-700">
                    <tr>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">N°</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Edificio</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">N° Dep.</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Cliente</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Dirección</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Inicio</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Alquiler</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Saldo</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Total Impuesto</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Impuesto Pagados</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Garantía cancelada</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Contrato</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Video</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Modalidad</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Estado</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Acciones</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach($alquileresFormales as $index => $alquiler)
                        <tr class="{{ $index % 2 === 0 ? 'bg-white' : 'bg-gray-50' }} dark:{{ $index % 2 === 0 ? 'bg-gray-800' : 'bg-gray-700' }}">
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $index + 1 }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $alquiler->departamento?->edificio?->nombre ?? 'Sin edificio' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $alquiler->departamento?->numero_departamento ?? 'S/N' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $alquiler->inquilino?->nombre_completo ?? 'Sin cliente' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ trim(implode(' - ', array_filter([$alquiler->inquilino?->direccion, $alquiler->inquilino?->direccion2]))) ?: '-' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $alquiler->fecha_inicio ? \Carbon\Carbon::parse($alquiler->fecha_inicio)->format('d/m/Y') : '-' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) ($alquiler->monto_alquiler_planilla ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) ($alquiler->saldo_planilla ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) ($alquiler->monto_total_impuesto_planilla ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) ($alquiler->monto_impuesto_pagado_planilla ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) (data_get($alquiler, 'suma_garantia') ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">{{ !empty($alquiler->contrato_path) ? 'SI' : 'NO' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">{{ !empty($alquiler->video_path) ? 'SI' : 'NO' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">{{ ((int) ($alquiler->tipo_alquiler ?? 0) === 1) ? 'F.' : 'NO F.' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">{{ strtoupper((string) ($alquiler->estado_alquiler ?? '---')) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    @php
                                        $canActualizar = auth()->user()?->can('Actualizar Alquiler') ?? false;
                                        $canEliminar = auth()->user()?->can('Eliminar Alquiler') ?? false;
                                        $estadoNorm = strtolower(trim((string) ($alquiler->estado_alquiler ?? '')));
                                        $esFinalizado = $estadoNorm === 'finalizado';
                                        $tieneImagenes = !empty($alquiler->imagen_1_path) || !empty($alquiler->imagen_2_path) || !empty($alquiler->imagen_3_path);

                                        static $editCache = [];
                                        static $deleteCache = [];
                                        static $tienePagosCache = [];

                                        $key = (int) $alquiler->id_alquiler;
                                        if (!array_key_exists($key, $editCache) || !array_key_exists($key, $deleteCache) || !array_key_exists($key, $tienePagosCache)) {
                                            $tieneOtroActivo = \App\Models\Alquiler::query()
                                                ->where('id_departamento', $alquiler->id_departamento)
                                                ->where('estado_alquiler', 'activo')
                                                ->where('id_alquiler', '!=', $alquiler->id_alquiler)
                                                ->exists();

                                            $tienePagos = \App\Models\PagoAlquiler::query()
                                                ->where('id_alquiler', $alquiler->id_alquiler)
                                                ->exists();

                                            $editCache[$key] = !$esFinalizado && !$tieneOtroActivo;
                                            $deleteCache[$key] = !$esFinalizado && !$tieneOtroActivo && !$tienePagos;
                                            $tienePagosCache[$key] = $tienePagos;
                                        }

                                        $editAllowed = (bool) $editCache[$key];
                                        $deleteAllowed = (bool) $deleteCache[$key];
                                        $tienePagos = (bool) $tienePagosCache[$key];

                                        $editMessage = 'Este alquiler no se puede editar porque está finalizado o el departamento ya tiene otro alquiler activo.';
                                        $deleteMessage = $tienePagos
                                            ? 'Debe eliminar los abonos primero para poder eliminar el alquiler.'
                                            : ($esFinalizado
                                                ? 'Este alquiler no se puede eliminar porque está finalizado o el departamento ya tiene otro alquiler activo.'
                                                : 'Este alquiler no se puede eliminar porque el departamento ya tiene otro alquiler activo.');
                                    @endphp

                                    @if($canActualizar && $editAllowed)
                                        <button type="button"
                                            wire:click="editarAlquilerDesdePlanilla({{ (int) $alquiler->id_alquiler }})"
                                            class="bg-blue-500 hover:bg-blue-600 text-white px-2 py-1 rounded text-xs">
                                            Editar
                                        </button>
                                    @elseif($canActualizar)
                                        <button type="button" title="{{ $editMessage }}"
                                            wire:click="notificarEdicionDenegada({{ (int) $alquiler->id_alquiler }})"
                                            class="bg-gray-300 hover:bg-gray-400 text-white px-2 py-1 rounded text-xs">
                                            Editar
                                        </button>
                                    @endif

                                    @if($canEliminar && $deleteAllowed)
                                        <button type="button"
                                            wire:click="confirmarEliminarAlquiler({{ (int) $alquiler->id_alquiler }})"
                                            class="bg-red-500 hover:bg-red-600 text-white px-2 py-1 rounded text-xs">
                                            Eliminar
                                        </button>
                                    @elseif($canEliminar)
                                        <button type="button" title="{{ $deleteMessage }}"
                                            wire:click="notificarEliminacionDenegada({{ (int) $alquiler->id_alquiler }})"
                                            class="bg-gray-300 hover:bg-gray-400 text-white px-2 py-1 rounded text-xs">
                                            Eliminar
                                        </button>
                                    @endif

                                    <button type="button"
                                        wire:click="verImagenesAlquiler({{ (int) $alquiler->id_alquiler }})"
                                        class="{{ $tieneImagenes ? 'bg-gray-800 hover:bg-black' : 'bg-gray-300 hover:bg-gray-400' }} text-white px-2 py-1 rounded text-xs">
                                        Ver
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach

                    <tr class="bg-yellow-100 dark:bg-yellow-900 font-bold">
                        <td colspan="6" class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">TOTALES:</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesFormales['alquiler'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesFormales['saldo'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesFormales['total_impuesto'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesFormales['impuesto_pagado'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesFormales['garantia_cancelada'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow overflow-hidden">
        <div class="bg-gray-100 dark:bg-gray-700 px-4 py-2">
            <h3 class="font-semibold text-gray-800 dark:text-gray-200">NO FORMALES</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-700">
                    <tr>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">N°</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Edificio</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">N° Dep.</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Cliente</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Dirección</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Inicio</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Alquiler</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Saldo</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Total Impuesto</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Impuesto Pagados</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Garantía cancelada</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Contrato</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Video</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Modalidad</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Estado</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider border border-gray-300">Acciones</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach($alquileresNoFormales as $index => $alquiler)
                        <tr class="{{ $index % 2 === 0 ? 'bg-white' : 'bg-gray-50' }} dark:{{ $index % 2 === 0 ? 'bg-gray-800' : 'bg-gray-700' }}">
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $index + 1 }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $alquiler->departamento?->edificio?->nombre ?? 'Sin edificio' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $alquiler->departamento?->numero_departamento ?? 'S/N' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $alquiler->inquilino?->nombre_completo ?? 'Sin cliente' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ trim(implode(' - ', array_filter([$alquiler->inquilino?->direccion, $alquiler->inquilino?->direccion2]))) ?: '-' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300">{{ $alquiler->fecha_inicio ? \Carbon\Carbon::parse($alquiler->fecha_inicio)->format('d/m/Y') : '-' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) ($alquiler->monto_alquiler_planilla ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) ($alquiler->saldo_planilla ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) ($alquiler->monto_total_impuesto_planilla ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) ($alquiler->monto_impuesto_pagado_planilla ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format((float) (data_get($alquiler, 'suma_garantia') ?? 0), 2) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">{{ !empty($alquiler->contrato_path) ? 'SI' : 'NO' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">{{ !empty($alquiler->video_path) ? 'SI' : 'NO' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">{{ ((int) ($alquiler->tipo_alquiler ?? 0) === 1) ? 'F.' : 'NO F.' }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">{{ strtoupper((string) ($alquiler->estado_alquiler ?? '---')) }}</td>
                            <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    @php
                                        $canActualizar = auth()->user()?->can('Actualizar Alquiler') ?? false;
                                        $canEliminar = auth()->user()?->can('Eliminar Alquiler') ?? false;
                                        $estadoNorm = strtolower(trim((string) ($alquiler->estado_alquiler ?? '')));
                                        $esFinalizado = $estadoNorm === 'finalizado';
                                        $tieneImagenes = !empty($alquiler->imagen_1_path) || !empty($alquiler->imagen_2_path) || !empty($alquiler->imagen_3_path);

                                        static $editCache = [];
                                        static $deleteCache = [];
                                        static $tienePagosCache = [];

                                        $key = (int) $alquiler->id_alquiler;
                                        if (!array_key_exists($key, $editCache) || !array_key_exists($key, $deleteCache) || !array_key_exists($key, $tienePagosCache)) {
                                            $tieneOtroActivo = \App\Models\Alquiler::query()
                                                ->where('id_departamento', $alquiler->id_departamento)
                                                ->where('estado_alquiler', 'activo')
                                                ->where('id_alquiler', '!=', $alquiler->id_alquiler)
                                                ->exists();

                                            $tienePagos = \App\Models\PagoAlquiler::query()
                                                ->where('id_alquiler', $alquiler->id_alquiler)
                                                ->exists();

                                            $editCache[$key] = !$esFinalizado && !$tieneOtroActivo;
                                            $deleteCache[$key] = !$esFinalizado && !$tieneOtroActivo && !$tienePagos;
                                            $tienePagosCache[$key] = $tienePagos;
                                        }

                                        $editAllowed = (bool) $editCache[$key];
                                        $deleteAllowed = (bool) $deleteCache[$key];
                                        $tienePagos = (bool) $tienePagosCache[$key];

                                        $editMessage = 'Este alquiler no se puede editar porque está finalizado o el departamento ya tiene otro alquiler activo.';
                                        $deleteMessage = $tienePagos
                                            ? 'Debe eliminar los abonos primero para poder eliminar el alquiler.'
                                            : ($esFinalizado
                                                ? 'Este alquiler no se puede eliminar porque está finalizado o el departamento ya tiene otro alquiler activo.'
                                                : 'Este alquiler no se puede eliminar porque el departamento ya tiene otro alquiler activo.');
                                    @endphp

                                    @if($canActualizar && $editAllowed)
                                        <button type="button"
                                            wire:click="editarAlquilerDesdePlanilla({{ (int) $alquiler->id_alquiler }})"
                                            class="bg-blue-500 hover:bg-blue-600 text-white px-2 py-1 rounded text-xs">
                                            Editar
                                        </button>
                                    @elseif($canActualizar)
                                        <button type="button" title="{{ $editMessage }}"
                                            wire:click="notificarEdicionDenegada({{ (int) $alquiler->id_alquiler }})"
                                            class="bg-gray-300 hover:bg-gray-400 text-white px-2 py-1 rounded text-xs">
                                            Editar
                                        </button>
                                    @endif

                                    @if($canEliminar && $deleteAllowed)
                                        <button type="button"
                                            wire:click="confirmarEliminarAlquiler({{ (int) $alquiler->id_alquiler }})"
                                            class="bg-red-500 hover:bg-red-600 text-white px-2 py-1 rounded text-xs">
                                            Eliminar
                                        </button>
                                    @elseif($canEliminar)
                                        <button type="button" title="{{ $deleteMessage }}"
                                            wire:click="notificarEliminacionDenegada({{ (int) $alquiler->id_alquiler }})"
                                            class="bg-gray-300 hover:bg-gray-400 text-white px-2 py-1 rounded text-xs">
                                            Eliminar
                                        </button>
                                    @endif

                                    <button type="button"
                                        wire:click="verImagenesAlquiler({{ (int) $alquiler->id_alquiler }})"
                                        class="{{ $tieneImagenes ? 'bg-gray-800 hover:bg-black' : 'bg-gray-300 hover:bg-gray-400' }} text-white px-2 py-1 rounded text-xs">
                                        Ver
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach

                    <tr class="bg-yellow-100 dark:bg-yellow-900 font-bold">
                        <td colspan="6" class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">TOTALES:</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesNoFormales['alquiler'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesNoFormales['saldo'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesNoFormales['total_impuesto'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesNoFormales['impuesto_pagado'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300 text-right">S/ {{ number_format($totalesNoFormales['garantia_cancelada'], 2) }}</td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                        <td class="px-2 py-2 text-sm text-gray-900 dark:text-gray-100 border border-gray-300"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    @if($this->confirmandoEliminacionAlquiler)
        @php
            $alquilerTarget = null;
            try {
                $alquilerTarget = $alquileresFormales?->firstWhere('id_alquiler', $this->alquilerAEliminarId)
                    ?? $alquileresNoFormales?->firstWhere('id_alquiler', $this->alquilerAEliminarId);
            } catch (\Throwable $e) {
                $alquilerTarget = null;
            }
            $desc = '';
            if ($alquilerTarget) {
                $edif = $alquilerTarget->departamento?->edificio?->nombre ?? 'Sin edificio';
                $depto = $alquilerTarget->departamento?->numero_departamento ?? 'S/N';
                $cliente = $alquilerTarget->inquilino?->nombre_completo ?? 'Sin cliente';
                $desc = $edif . ' - Depto. ' . $depto . ' (' . $cliente . ')';
            }
        @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/40" wire:click="cancelarEliminarAlquiler"></div>
            <div class="relative bg-white dark:bg-gray-900 rounded-lg shadow-xl w-full max-w-md p-6">
                <h3 class="text-lg font-semibold mb-2">Confirmar eliminación</h3>
                <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">
                    ¿Desea eliminar este alquiler? {{ $desc ? ('(' . $desc . ')') : '' }}
                </p>
                <div class="flex justify-end gap-2">
                    <button wire:click="cancelarEliminarAlquiler"
                        class="px-3 py-2 text-sm bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded">Cancelar</button>
                    <button wire:click="eliminarAlquiler"
                        class="px-3 py-2 text-sm bg-red-600 hover:bg-red-700 text-white rounded">Eliminar</button>
                </div>
            </div>
        </div>
    @endif

    @if($this->visualizandoImagenesAlquiler)
        <div class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/40" wire:click="cerrarImagenesAlquiler"></div>
            <div class="relative bg-white dark:bg-gray-900 rounded-lg shadow-xl w-full max-w-5xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold">Imágenes del Alquiler</h3>
                    <button wire:click="cerrarImagenesAlquiler"
                        class="px-3 py-2 text-sm bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded">Cerrar</button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach(($this->imagenesAlquiler ?? []) as $url)
                        <div class="space-y-2">
                            <div class="flex justify-center">
                                <img src="{{ $url }}"
                                    class="rounded-lg max-h-72 max-w-full object-contain cursor-pointer border shadow-sm"
                                    onclick="window.open(this.src, '_blank')"
                                    alt="Imagen alquiler">
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-4">
        <div class="bg-green-100 dark:bg-green-900 p-4 rounded border-2 border-green-400">
            <h3 class="text-lg font-bold text-center text-gray-800 dark:text-gray-200 mb-2">TOTAL GENERAL</h3>
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4 text-center">
                <div>
                    <span class="block text-sm font-medium text-gray-600 dark:text-gray-400">Alquiler</span>
                    <span class="block text-lg font-bold text-gray-900 dark:text-gray-100">S/ {{ number_format($totalGeneral['alquiler'], 2) }}</span>
                </div>
                <div>
                    <span class="block text-sm font-medium text-gray-600 dark:text-gray-400">Total Impuesto</span>
                    <span class="block text-lg font-bold text-orange-600 dark:text-orange-400">S/ {{ number_format($totalGeneral['total_impuesto'], 2) }}</span>
                </div>
                <div>
                    <span class="block text-sm font-medium text-gray-600 dark:text-gray-400">Impuesto Pagados</span>
                    <span class="block text-lg font-bold text-blue-600 dark:text-blue-400">S/ {{ number_format($totalGeneral['impuesto_pagado'], 2) }}</span>
                </div>
                <div>
                    <span class="block text-sm font-medium text-gray-600 dark:text-gray-400">Saldo</span>
                    <span class="block text-lg font-bold text-red-600 dark:text-red-400">S/ {{ number_format($totalGeneral['saldo'], 2) }}</span>
                </div>
                <div>
                    <span class="block text-sm font-medium text-gray-600 dark:text-gray-400">Garantía cancelada</span>
                    <span class="block text-lg font-bold text-green-600 dark:text-green-400">S/ {{ number_format($totalGeneral['garantia_cancelada'], 2) }}</span>
                </div>
            </div>
        </div>
    </div>
</div>
