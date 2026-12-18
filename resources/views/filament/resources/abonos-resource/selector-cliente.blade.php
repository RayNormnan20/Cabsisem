<div class="mb-6 bg-white dark:bg-gray-800 p-4 rounded-lg shadow hidden md:block border border-gray-200 dark:border-gray-700">
    <label for="cliente-selector" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
        Seleccionar Cliente
    </label>

    <div class="flex-1 relative" x-data="{
        open: false,
        search: '',
        selectedClienteId: @entangle('cliente_id'),
        clientes: @js($clientes),
        normalize(str) {
            return (str || '').toString().toLowerCase()
                .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        },
        get filteredClientes() {
            const q = this.normalize(this.search).trim();
            if (!q) return this.clientes;
            const terms = q.split(/\s+/);
            const filtered = {};
            Object.keys(this.clientes).forEach(id => {
                const nombre = this.normalize(this.clientes[id]);
                if (terms.every(t => nombre.includes(t))) {
                    filtered[id] = this.clientes[id];
                }
            });
            return filtered;
        },
        focusSearch() {
            this.$nextTick(() => {
                if (this.$refs.searchInput) this.$refs.searchInput.focus();
            });
        },
        get selectedClienteName() {
            if (!this.selectedClienteId) return 'Todos los clientes';
            return this.clientes[this.selectedClienteId] || 'Cliente no encontrado';
        },
        selectCliente(id, nombre) {
            this.selectedClienteId = id === '' ? null : parseInt(id);
            this.open = false;
            this.search = '';
            $wire.call('cargarDatosCliente', id === '' ? null : parseInt(id));
        }
    }">
        <!-- Input/Button principal -->
        <button @click="open = !open; if (open) focusSearch()" type="button"
            class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-left text-gray-900 dark:text-gray-100 focus:border-indigo-300 dark:focus:border-indigo-500 focus:ring focus:ring-indigo-200 dark:focus:ring-indigo-800 focus:ring-opacity-50 transition-colors">
            <span x-text="selectedClienteName" class="block truncate"></span>
            <svg class="w-4 h-4 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        <!-- Dropdown -->
        <div x-show="open" @click.away="open = false" x-cloak
            class="absolute z-50 mt-1 w-full bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-md shadow-lg max-h-60 overflow-hidden transition-all">
            <!-- Input de búsqueda -->
            <div class="p-2 border-b border-gray-200 dark:border-gray-700">
                <input x-ref="searchInput" x-model="search" type="text" placeholder="Buscar cliente..."
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md text-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-300 dark:focus:border-indigo-500 focus:ring focus:ring-indigo-200 dark:focus:ring-indigo-800 focus:ring-opacity-50">
            </div>

            <!-- Lista de opciones -->
            <div class="max-h-48 overflow-y-auto">
                <!-- Opción "Todos los clientes" -->
                <button @click="selectCliente('', 'Todos los clientes')" type="button"
                    class="w-full px-3 py-2 text-left text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 focus:bg-gray-100 dark:focus:bg-gray-700 focus:outline-none transition-colors"
                    :class="{ 'bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 font-bold': selectedClienteId === null }">
                    Todos los clientes
                </button>

                <!-- Opciones de clientes filtradas -->
                <template x-for="[id, nombre] in Object.entries(filteredClientes)" :key="id">
                    <button @click="selectCliente(id, nombre)" type="button"
                        class="w-full px-3 py-2 text-left text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700 focus:bg-gray-100 dark:focus:bg-gray-700 focus:outline-none transition-colors"
                        :class="{ 'bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 font-bold': selectedClienteId == id }">
                        <span x-text="nombre"></span>
                    </button>
                </template>

                <!-- Mensaje cuando no hay resultados -->
                <div x-show="Object.keys(filteredClientes).length === 0 && search !== ''"
                    class="px-3 py-2 text-gray-500 dark:text-gray-400 text-sm">
                    No se encontraron clientes
                </div>
            </div>
        </div>
    </div>
</div>