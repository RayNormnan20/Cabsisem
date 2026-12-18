// Componente Alpine para el filtro de fechas de vencimiento en Planilla Recaudador
// Se carga de forma SINCRONA (defer) ANTES que app.js (Alpine)
//
// Acepta configuracion opcional para reutilizarlo en otras vistas:
//   propDesde / propHasta / propPeriodo -> nombres de las propiedades Livewire
//   label -> texto que se muestra cuando no hay rango elegido
window.planillaDateFilter = function (config) {
    return {
        fechaDesde: null,
        fechaHasta: null,
        periodo: 'personalizado',
        openDropdown: false,
        openCalendar: false,
        mesIzq: null,
        tempStart: null,
        seleccionando: 'start',
        resaltarRango: false,
        // Propiedades Livewire a las que se envian los valores (se pueden
        // sobrescribir desde `config` para reutilizar el componente).
        propDesde: 'fechaVencimientoDesde',
        propHasta: 'fechaVencimientoHasta',
        propPeriodo: 'fechaPeriodo',
        labelVacio: 'Vencidos por fecha',
        diasSemana: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'],
        nombresMeses: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],

        init: function () {
            // Nombre de las propiedades Livewire y etiqueta (con valores por
            // defecto iguales a la vista Planilla Recaudador).
            this.propDesde = config.propDesde || 'fechaVencimientoDesde';
            this.propHasta = config.propHasta || 'fechaVencimientoHasta';
            this.propPeriodo = config.propPeriodo || 'fechaPeriodo';
            this.labelVacio = config.label || 'Vencidos por fecha';

            if (config.inicialDesde && config.inicialHasta) {
                this.fechaDesde = config.inicialDesde;
                this.fechaHasta = config.inicialHasta;
                this.periodo = config.inicialPeriodo || 'personalizado';
            } else {
                var hoy = new Date();
                hoy.setHours(0, 0, 0, 0);
                var iso = hoy.toISOString().split('T')[0];
                this.fechaDesde = iso;
                this.fechaHasta = iso;
                this.periodo = 'hoy';
            }
            var mesBase = new Date(this.fechaDesde + 'T00:00:00');
            mesBase.setDate(1);
            this.mesIzq = mesBase;
            this.resaltarRango = false;
        },

        mismaFecha: function (a, b) {
            if (!a || !b) return false;
            var da = new Date(a + 'T00:00:00');
            var db = new Date(b + 'T00:00:00');
            return da.getTime() === db.getTime();
        },

        get displayLabel() {
            if (!this.fechaDesde && !this.fechaHasta) {
                return 'Todos';
            }
            if (this.fechaDesde && this.fechaHasta) {
                if (this.mismaFecha(this.fechaDesde, this.fechaHasta)) {
                    return this.formatDisplay(this.fechaDesde);
                }
                return this.formatDisplay(this.fechaDesde) + ' - ' + this.formatDisplay(this.fechaHasta);
            }
            return this.labelVacio;
        },

        get displayRange() {
            if (!this.fechaDesde && !this.fechaHasta) {
                return 'Todos';
            }
            if (this.fechaDesde && this.fechaHasta) {
                if (this.mismaFecha(this.fechaDesde, this.fechaHasta)) {
                    return this.formatDisplay(this.fechaDesde);
                }
                return this.formatDisplay(this.fechaDesde) + ' - ' + this.formatDisplay(this.fechaHasta);
            }
            if (this.fechaDesde) {
                return this.formatDisplay(this.fechaDesde) + ' - ...';
            }
            return 'Seleccionar rango';
        },

        get mesDer() {
            var d = new Date(this.mesIzq);
            d.setMonth(d.getMonth() + 1);
            return d;
        },

        get mesIzqLabel() {
            return this.nombresMeses[this.mesIzq.getMonth()] + ' ' + this.mesIzq.getFullYear();
        },

        get mesDerLabel() {
            var d = this.mesDer;
            return this.nombresMeses[d.getMonth()] + ' ' + d.getFullYear();
        },

        cambiarMesIzq: function (delta) {
            var nuevo = new Date(this.mesIzq);
            nuevo.setMonth(nuevo.getMonth() + delta);
            this.mesIzq = nuevo;
        },

        cambiarMesDer: function (delta) {
            var nuevo = new Date(this.mesIzq);
            nuevo.setMonth(nuevo.getMonth() + delta);
            this.mesIzq = nuevo;
        },

        generarCeldas: function (mesRef) {
            var celdas = [];
            var anio = mesRef.getFullYear();
            var mes = mesRef.getMonth();
            var primerDia = new Date(anio, mes, 1);
            var ultimoDia = new Date(anio, mes + 1, 0);
            var diasEnMes = ultimoDia.getDate();
            var diaSemanaInicio = primerDia.getDay();

            var ultimoDiaMesAnterior = new Date(anio, mes, 0).getDate();
            for (var i = diaSemanaInicio - 1; i >= 0; i--) {
                var dia = ultimoDiaMesAnterior - i;
                var fecha = new Date(anio, mes - 1, dia);
                celdas.push(this.crearCelda(fecha, false));
            }

            for (var d = 1; d <= diasEnMes; d++) {
                var fecha2 = new Date(anio, mes, d);
                celdas.push(this.crearCelda(fecha2, true));
            }

            var faltantes = 42 - celdas.length;
            for (var d2 = 1; d2 <= faltantes; d2++) {
                var fecha3 = new Date(anio, mes + 1, d2);
                celdas.push(this.crearCelda(fecha3, false));
            }

            return celdas;
        },

        crearCelda: function (fecha, valido) {
            var iso = fecha.toISOString().split('T')[0];
            var f = new Date(fecha);
            f.setHours(0, 0, 0, 0);

            var inRange = false;
            var isStart = false;
            var isEnd = false;

            if (this.tempStart && this.fechaDesde) {
                var start = new Date(this.fechaDesde + 'T00:00:00');
                var temp = new Date(this.tempStart + 'T00:00:00');
                var lo = start < temp ? start : temp;
                var hi = start < temp ? temp : start;
                inRange = f > lo && f < hi;
                isStart = f.getTime() === start.getTime();
                isEnd = f.getTime() === temp.getTime();
            } else if (this.resaltarRango && this.fechaDesde && this.fechaHasta) {
                var start2 = new Date(this.fechaDesde + 'T00:00:00');
                var end = new Date(this.fechaHasta + 'T00:00:00');
                isStart = f.getTime() === start2.getTime();
                isEnd = f.getTime() === end.getTime();
                inRange = f > start2 && f < end;
            }

            return {
                dia: fecha.getDate(),
                iso: iso,
                valido: valido,
                inRange: inRange,
                isStart: isStart,
                isEnd: isEnd,
            };
        },

        get celdasIzq() {
            return this.generarCeldas(this.mesIzq);
        },

        get celdasDer() {
            return this.generarCeldas(this.mesDer);
        },

        seleccionarFecha: function (iso) {
            if (this.seleccionando === 'start') {
                this.fechaDesde = iso;
                this.fechaHasta = null;
                this.tempStart = iso;
                this.resaltarRango = false;
                this.seleccionando = 'end';
            } else {
                var start = new Date(this.fechaDesde + 'T00:00:00');
                var end = new Date(iso + 'T00:00:00');
                if (end < start) {
                    this.fechaHasta = this.fechaDesde;
                    this.fechaDesde = iso;
                } else {
                    this.fechaHasta = iso;
                }
                this.tempStart = null;
                this.resaltarRango = true;
                this.seleccionando = 'start';
            }
        },

        aplicarPeriodo: function (periodo) {
            var hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            var desde = null;
            var hasta = null;

            switch (periodo) {
                case 'hoy':
                    desde = new Date(hoy);
                    hasta = new Date(hoy);
                    break;
                case 'ayer':
                    desde = new Date(hoy);
                    desde.setDate(desde.getDate() - 1);
                    hasta = new Date(desde);
                    break;
                case 'semana':
                    desde = new Date(hoy);
                    desde.setDate(hoy.getDate() - hoy.getDay());
                    hasta = new Date(desde);
                    hasta.setDate(desde.getDate() + 6);
                    break;
                case 'semana_anterior':
                    desde = new Date(hoy);
                    desde.setDate(hoy.getDate() - hoy.getDay() - 7);
                    hasta = new Date(desde);
                    hasta.setDate(desde.getDate() + 6);
                    break;
                case 'ultimas_2_semanas':
                    desde = new Date(hoy);
                    desde.setDate(hoy.getDate() - hoy.getDay() - 7);
                    hasta = new Date(hoy);
                    hasta.setDate(hoy.getDate() - hoy.getDay() + 6);
                    break;
                case 'mes':
                    desde = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
                    hasta = new Date(hoy.getFullYear(), hoy.getMonth() + 1, 0);
                    break;
                case 'mes_anterior':
                    desde = new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1);
                    hasta = new Date(hoy.getFullYear(), hoy.getMonth(), 0);
                    break;
                case 'personalizado':
                default:
                    return;
            }

            this.fechaDesde = desde.toISOString().split('T')[0];
            this.fechaHasta = hasta.toISOString().split('T')[0];
            this.seleccionando = 'start';
            this.tempStart = null;
            this.resaltarRango = false;
            var mb = new Date(desde);
            mb.setDate(1);
            this.mesIzq = mb;
        },

        limpiar: function () {
            var hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            var iso = hoy.toISOString().split('T')[0];
            this.fechaDesde = iso;
            this.fechaHasta = iso;
            this.periodo = 'hoy';
            this.tempStart = null;
            this.resaltarRango = false;
            this.seleccionando = 'start';
            var ml = new Date();
            ml.setDate(1);
            this.mesIzq = ml;
        },

        aplicar: function () {
            $wire.set(this.propDesde, this.fechaDesde);
            $wire.set(this.propHasta, this.fechaHasta);
            $wire.set(this.propPeriodo, this.periodo);
            this.openDropdown = false;
            this.openCalendar = false;
        },

        formatDisplay: function (iso) {
            if (!iso) return '';
            var d = new Date(iso + 'T00:00:00');
            return d.getDate() + ' ' + this.nombresMeses[d.getMonth()] + ' ' + d.getFullYear();
        },
    };
};

// Variante del mismo filtro para el listado de "Comprobantes de Abonos".
// Reutiliza el componente anterior cambiando solo las propiedades Livewire y la
// etiqueta, para que el diseno sea identico al de "Vencidos por fecha".
//
// Se guarda una referencia local en el momento en que se carga este script
// (en el <head>, antes del resto), de modo que si otro script vuelve a definir
// `window.planillaDateFilter` este filtro siga usando esta implementacion.
(function () {
    var base = window.planillaDateFilter;
    window.comprobantesDateFilter = function (config) {
        return base(Object.assign({
            propDesde: 'fechaComprobanteDesde',
            propHasta: 'fechaComprobanteHasta',
            propPeriodo: 'fechaComprobantePeriodo',
            label: 'Fecha',
        }, config || {}));
    };
})();
