@if($showAccessRestrictionIndicator)
    <div class="flex items-center py-1 -mb-4">
        <button
            type="button"
            wire:click="toggleSelectedRouteAccessRestriction"
            wire:loading.attr="disabled"
            class="inline-flex h-11 items-center gap-3 rounded-lg border px-4 text-sm font-medium shadow-sm transition
                {{ $restrictionEnabled ? 'border-green-200 bg-green-50 text-green-700' : 'border-gray-300 bg-white text-gray-700' }}"
        >
            <span class="flex items-center">
                <span class="relative flex h-5 w-5 items-center justify-center rounded border
                    {{ $restrictionEnabled ? 'border-green-600 bg-green-600' : 'border-gray-400 bg-white' }}">
                    @if($restrictionEnabled)
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-white" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-7.25 7.25a1 1 0 01-1.414 0l-3.75-3.75a1 1 0 111.414-1.414l3.043 3.043 6.543-6.543a1 1 0 011.414 0z" clip-rule="evenodd" />
                        </svg>
                    @endif
                </span>
            </span>

            <span>
                Accesos
                <span class="ml-2 font-semibold">
                    {{ $restrictionEnabled ? 'Activado' : 'Desactivado' }}
                </span>
                @if($restrictionEnabled && $accessRestrictionStartedAt)
                    <span class="ml-2 text-xs">
                        Inicio: {{ $accessRestrictionStartedAt }}
                    </span>
                @endif
            </span>
        </button>
    </div>
@endif
