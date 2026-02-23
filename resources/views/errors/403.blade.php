<x-filament::layouts.base :title="__('Acceso denegado')">
    <div class="min-h-screen flex flex-col items-center justify-center bg-gray-100 px-4">
        <div class="max-w-md w-full bg-white shadow-lg rounded-xl p-8 text-center">
            <div class="text-6xl font-extrabold text-red-500 mb-4">403</div>
            <h1 class="text-2xl font-semibold text-gray-800 mb-2">
                Acceso denegado
            </h1>
            <p class="text-gray-600 mb-6">
                No tienes permiso para acceder a esta sección. Si tu usuario está inactivo
                o no tiene los permisos necesarios, comunícate con el administrador.
            </p>
            <div class="flex flex-col sm:flex-row gap-3 justify-center">
                <a href="{{ url('/') }}"
                   class="inline-flex justify-center items-center px-4 py-2 rounded-lg bg-primary-600 text-white text-sm font-medium hover:bg-primary-700">
                    Ir al inicio
                </a>
                <a href="{{ route('filament.auth.login') }}"
                   class="inline-flex justify-center items-center px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm font-medium hover:bg-gray-50">
                    Volver a iniciar sesión
                </a>
            </div>
        </div>
    </div>
</x-filament::layouts.base>

