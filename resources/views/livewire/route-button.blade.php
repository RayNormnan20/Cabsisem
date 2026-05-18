<div class="flex items-center gap-2">
    <button
        type="button"
        x-data="{}"
        x-on:click="$dispatch('open-modal', { id: 'modal-con-select' })"
        class="
            inline-flex items-center justify-center
            rounded-lg px-4 py-2 text-sm font-semibold
            bg-blue-600 text-white
            hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2
            transition-all duration-200 shadow-md
        "
    >
        <span>{{ $buttonText ?? 'Ingressos y Gastos' }}</span>
    </button>

    @if(($buttonText ?? 'Ruta') !== 'Ruta' && ($canToggleRuta ?? false))
        <button
            type="button"
            wire:click="openToggleConfirm"
            class="
                inline-flex items-center justify-center
                rounded-lg px-4 py-2 text-sm font-semibold
                {{ ($rutaActiva ?? true) ? 'bg-red-600 hover:bg-red-700 focus:ring-red-500' : 'bg-emerald-600 hover:bg-emerald-700 focus:ring-emerald-500' }} text-white
                focus:outline-none focus:ring-2 focus:ring-offset-2
                transition-all duration-200 shadow-md
            "
        >
            <span>{{ ($rutaActiva ?? true) ? 'Cerrar Ruta' : 'Abrir Ruta' }}</span>
        </button>
    @endif

    <div
        x-data="{ open: @entangle('confirmToggleOpen') }"
        x-cloak
        x-show="open"
        x-transition.opacity
        class="fixed inset-0 z-[100] flex items-center justify-center bg-black/40 dark:bg-black/60 p-4"
        x-on:keydown.escape.window="open = false; $wire.closeToggleConfirm()"
        x-on:click.self="open = false; $wire.closeToggleConfirm()"
    >
        <div class="w-full max-w-md rounded-2xl bg-white dark:bg-gray-800 shadow-2xl ring-1 ring-black/5 dark:ring-white/10 overflow-hidden">
            <div class="flex items-start gap-4 p-5">
                <div class="mt-0.5 flex h-11 w-11 items-center justify-center rounded-xl {{ ($rutaActiva ?? true) ? 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400' }}">
                    @if(($rutaActiva ?? true))
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-11a1 1 0 10-2 0v4a1 1 0 00.293.707l2 2a1 1 0 001.414-1.414L11 10.586V7z" clip-rule="evenodd" />
                        </svg>
                    @else
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.707a1 1 0 00-1.414-1.414L9 10.172 7.707 8.879a1 1 0 10-1.414 1.414L9 13.001l4.707-4.708z" clip-rule="evenodd" />
                        </svg>
                    @endif
                </div>

                <div class="flex-1">
                    <div class="flex items-start justify-between gap-3">
                        <div class="text-base font-semibold text-slate-900 dark:text-slate-100">
                            {{ ($rutaActiva ?? true) ? 'Cerrar Ruta' : 'Abrir Ruta' }}
                        </div>
                        <button
                            type="button"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-700 dark:text-slate-400 dark:hover:bg-gray-700 dark:hover:text-slate-200"
                            x-on:click="open = false; $wire.closeToggleConfirm()"
                            aria-label="Cerrar"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </div>

                    <div class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        Ruta: <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $buttonText ?? 'Ruta' }}</span>
                    </div>
                    <div class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                        {{ ($rutaActiva ?? true) ? 'Se cerrará la ruta seleccionada y no se podrán registrar operaciones.' : 'Se abrirá la ruta seleccionada y se podrán registrar operaciones.' }}
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 bg-slate-50 dark:bg-gray-900/50 px-5 py-4">
                <button
                    type="button"
                    class="rounded-xl border border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-4 py-2.5 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-gray-700"
                    x-on:click="open = false; $wire.closeToggleConfirm()"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    class="rounded-xl px-4 py-2.5 text-sm font-semibold text-white {{ ($rutaActiva ?? true) ? 'bg-red-600 hover:bg-red-700' : 'bg-emerald-600 hover:bg-emerald-700' }}"
                    wire:click="toggleRutaActiva"
                >
                    Confirmar
                </button>
            </div>
        </div>
    </div>
    
    <!-- Dropdown de configuración -->
    <div class="relative" x-data="{ open: false }">
        <!-- Ícono de configuración -->
        <button
            type="button"
            @mouseenter="open = true"
            @mouseleave="open = false"
            class="
                inline-flex items-center justify-center
                w-10 h-10 rounded-lg
                bg-gray-100 text-gray-600
                hover:bg-gray-200 hover:text-gray-800
                focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2
                transition-all duration-200 shadow-sm
                dark:bg-gray-700 dark:text-gray-300
                dark:hover:bg-gray-600 dark:hover:text-white
            "
            title="Configuración"
        >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                      d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
            </svg>
        </button>

        <!-- Dropdown menu -->
        <div 
            x-show="open"
            @mouseenter="open = true"
            @mouseleave="open = false"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="
                absolute right-0 top-full mt-2 w-56
                bg-white dark:bg-gray-800
                rounded-lg shadow-lg border border-gray-200 dark:border-gray-700
                py-2 z-50
            "
            style="display: none;"
        >
            <!-- Opción: Modo Oscuro -->
            <button 
                type="button"
                onclick="toggleDarkMode()"
                class="
                    flex items-center px-4 py-3 w-full text-left
                    text-sm text-gray-700 dark:text-gray-300
                    hover:bg-gray-50 dark:hover:bg-gray-700
                    hover:text-gray-900 dark:hover:text-white
                    transition-colors duration-150
                "
            >
                <svg class="w-5 h-5 mr-3 text-gray-400 dark-mode-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                          d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"></path>
                </svg>
                <svg class="w-5 h-5 mr-3 text-gray-400 light-mode-icon hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                          d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path>
                </svg>
                <div>
                    <div class="font-medium">Modo Oscuro</div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">Alternar tema claro/oscuro</div>
                </div>
            </button>

            <!-- Separador -->
            <div class="border-t border-gray-200 dark:border-gray-600 my-2"></div>

            <!-- Opción: Registro de Actividad -->
            <a 
                href="{{ route('filament.resources.log-actividads.index') }}"
                class="
                    flex items-center px-4 py-3
                    text-sm text-gray-700 dark:text-gray-300
                    hover:bg-gray-50 dark:hover:bg-gray-700
                    hover:text-gray-900 dark:hover:text-white
                    transition-colors duration-150
                "
            >
                <svg class="w-5 h-5 mr-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                          d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <div>
                    <div class="font-medium">Registro de Actividad</div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">Ver historial de actividades</div>
                </div>
            </a>
        </div>
    </div>
</div>

<script>
function toggleDarkMode() {
    const html = document.documentElement;
    const isDark = html.classList.contains('dark');
    
    if (isDark) {
        html.classList.remove('dark');
        localStorage.setItem('theme', 'light');
    } else {
        html.classList.add('dark');
        localStorage.setItem('theme', 'dark');
    }
    
    // Actualizar iconos
    updateThemeIcons();
}

function updateThemeIcons() {
    const isDark = document.documentElement.classList.contains('dark');
    const darkIcons = document.querySelectorAll('.dark-mode-icon');
    const lightIcons = document.querySelectorAll('.light-mode-icon');
    
    if (isDark) {
        darkIcons.forEach(icon => icon.classList.add('hidden'));
        lightIcons.forEach(icon => icon.classList.remove('hidden'));
    } else {
        darkIcons.forEach(icon => icon.classList.remove('hidden'));
        lightIcons.forEach(icon => icon.classList.add('hidden'));
    }
}

// Inicializar tema al cargar la página
document.addEventListener('DOMContentLoaded', function() {
    const savedTheme = localStorage.getItem('theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    
    if (savedTheme === 'dark' || (!savedTheme && prefersDark)) {
        document.documentElement.classList.add('dark');
    } else {
        document.documentElement.classList.remove('dark');
    }
    
    updateThemeIcons();

    if (!window.__cabsisemResponsiveCookieInit) {
        window.__cabsisemResponsiveCookieInit = true;

        const setResponsiveCookie = () => {
            const isResponsive = window.matchMedia('(max-width: 1024px)').matches;
            document.cookie = 'responsive_view=' + (isResponsive ? '1' : '0') + '; path=/; samesite=lax';
        };

        setResponsiveCookie();
        window.addEventListener('resize', setResponsiveCookie, { passive: true });
        window.addEventListener('orientationchange', setResponsiveCookie);
    }
});
</script>
