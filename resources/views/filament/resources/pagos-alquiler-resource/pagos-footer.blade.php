<div class="mt-6 border-t pt-4 bg-white dark:bg-gray-800 rounded-lg shadow w-full max-w-none">
    <div wire:poll.5s class="px-4 py-3 flex flex-wrap gap-x-8 gap-y-4 w-full">
        @foreach($this->getUsuariosResumen() as $usuario)
            <div class="flex items-center gap-3 bg-gray-50 dark:bg-gray-800/50 rounded-lg px-4 py-2">
                <span class="text-lg font-medium text-gray-800 dark:text-gray-200">
                    {{ $usuario['name'] }}
                </span>

                @if(($usuario['efectivo'] ?? 0) > 0)
                    <span class="text-sm font-semibold text-green-600 dark:text-green-400">
                        Efectivo: S/ {{ number_format($usuario['efectivo'], 2) }}
                    </span>
                @endif

                @if(($usuario['yape'] ?? 0) > 0)
                    <span class="text-sm font-semibold text-purple-600 dark:text-purple-400">
                        Yape: S/ {{ number_format($usuario['yape'], 2) }}
                    </span>
                @endif

                @if(($usuario['garantia'] ?? 0) > 0)
                    <span class="text-sm font-semibold text-yellow-700 dark:text-yellow-400">
                        Garantía: S/ {{ number_format($usuario['garantia'], 2) }}
                    </span>
                @endif

                @if(($usuario['impuesto'] ?? 0) > 0)
                    <span class="text-sm font-semibold text-rose-700 dark:text-rose-400">
                        Impuesto: S/ {{ number_format($usuario['impuesto'], 2) }}
                    </span>
                @endif

                @if(($usuario['total_e'] ?? 0) > 0)
                    <span class="text-sm font-bold text-blue-700 dark:text-blue-400 border-l pl-3 ml-1 border-gray-300 dark:border-gray-600">
                        Total Efectivo: S/ {{ number_format($usuario['total_e'], 2) }}
                    </span>
                @endif
            </div>
        @endforeach
    </div>
</div>
