<div class="w-full flex justify-start">
    <x-filament::tabs>
        <a href="{{ $urlCreditos }}" role="tab"
            @class([ 'flex whitespace-nowrap items-center h-9 px-5 text-base font-bold rounded-lg whitespace-nowrap focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-inset'
            , 'hover:text-gray-800 focus:text-primary-600'=> $activeKey !== 'creditos',
            'dark:text-gray-400 dark:hover:text-gray-300 dark:focus:text-gray-400' => ($activeKey !== 'creditos') &&
            config('filament.dark_mode'),
            'text-primary-600 shadow bg-white' => $activeKey === 'creditos',
            'dark:text-white dark:bg-primary-600' => ($activeKey === 'creditos') && config('filament.dark_mode'),
            ])
            @if($activeKey === 'creditos') aria-selected @endif
            >
            Créditos
        </a>

        @if($puedeVerCreditosCancelados)
        <a href="{{ $urlCanceladosHoy }}" role="tab"
            @class([ 'flex whitespace-nowrap items-center h-9 px-5 text-base font-bold rounded-lg whitespace-nowrap focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-inset'
            , 'hover:text-gray-800 focus:text-primary-600'=> $activeKey !== 'cancelados_hoy',
            'dark:text-gray-400 dark:hover:text-gray-300 dark:focus:text-gray-400' => ($activeKey !== 'cancelados_hoy')
            && config('filament.dark_mode'),
            'text-primary-600 shadow bg-white' => $activeKey === 'cancelados_hoy',
            'dark:text-white dark:bg-primary-600' => ($activeKey === 'cancelados_hoy') && config('filament.dark_mode'),
            ])
            @if($activeKey === 'cancelados_hoy') aria-selected @endif
            >
            Cancelados ({{ (int) ($canceladosHoyTotal ?? 0) }})
        </a>
        @endif
    </x-filament::tabs>
</div>