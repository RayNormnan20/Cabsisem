// Funciones globales para Alpine.js

// Función para el componente de rango de fechas
function dateRangePicker() {
    return {
        init() {
            // Inicialización del componente de rango de fechas
            console.log('DateRangePicker inicializado');
        }
    }
}

// Función de inicialización genérica
function init() {
    console.log('Componente Alpine.js inicializado');
}

// Hacer las funciones disponibles globalmente
window.dateRangePicker = dateRangePicker;
window.init = init;

// Función para notificaciones de Filament compatibles
window.showFilamentNotification = function(type, title, body) {
    if (typeof window.filament !== 'undefined' && window.filament.notify) {
        window.filament.notify({
            title: title,
            body: body,
            status: type,
            duration: 4000
        });
    } else if (typeof $filament !== 'undefined' && $filament.notify) {
        $filament.notify(type, body);
    } else {
        showFallbackNotification(type, title, body);
    }
};

function showFallbackNotification(type, title, body) {
    const container = ensureNotificationContainer();
    const toast = document.createElement('div');
    const colors = {
        success: '#16a34a',
        info: '#2563eb',
        warning: '#f59e0b',
        danger: '#ef4444'
    };
    const background = colors[type] ?? '#1f2937';
    const icon = {
        success: '✔️',
        info: 'ℹ️',
        warning: '⚠️',
        danger: '⛔'
    }[type] || '🔔';

    toast.style.margin = '0.5rem 0';
    toast.style.padding = '1rem 1rem 1rem 0.75rem';
    toast.style.borderRadius = '1rem';
    toast.style.boxShadow = '0 16px 40px rgba(15, 23, 42, 0.18)';
    toast.style.background = '#fff';
    toast.style.color = '#111827';
    toast.style.fontFamily = 'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
    toast.style.maxWidth = '360px';
    toast.style.border = '1px solid rgba(0, 0, 0, 0.08)';
    toast.style.pointerEvents = 'auto';
    toast.style.opacity = '0';
    toast.style.transform = 'translateY(-14px)';
    toast.style.transition = 'opacity 220ms ease, transform 220ms ease';
    toast.style.position = 'relative';

    toast.innerHTML = `
        <div style="display:flex; align-items:flex-start; gap:0.75rem;">
            <div style="width:2rem; height:2rem; min-width:2rem; border-radius:9999px; background:${background}; display:flex; align-items:center; justify-content:center; color:#fff; font-size:1rem; flex-shrink:0;">${icon}</div>
            <div style="flex:1;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:0.75rem;">
                    <strong style="font-size:0.95rem; font-weight:700; color:#111827;">${title}</strong>
                    <button type="button" aria-label="Cerrar" style="border:none; background:transparent; color:#6b7280; cursor:pointer; font-size:1rem; line-height:1; padding:0;">×</button>
                </div>
                <p style="margin:0.45rem 0 0; font-size:0.875rem; line-height:1.5; color:#4b5563;">${body}</p>
            </div>
        </div>
    `;

    const closeButton = toast.querySelector('button');
    closeButton.addEventListener('click', () => {
        removeToast(toast);
    });

    container.appendChild(toast);

    requestAnimationFrame(() => {
        toast.style.opacity = '1';
        toast.style.transform = 'translateY(0)';
    });

    const timeoutId = setTimeout(() => {
        removeToast(toast);
    }, 5000);

    toast.addEventListener('mouseenter', () => {
        clearTimeout(timeoutId);
    });
    toast.addEventListener('mouseleave', () => {
        setTimeout(() => removeToast(toast), 2000);
    });
}

function removeToast(toast) {
    toast.style.opacity = '0';
    toast.style.transform = 'translateY(-10px)';
    toast.addEventListener('transitionend', () => {
        toast.remove();
    }, { once: true });
}

function ensureNotificationContainer() {
    let container = document.getElementById('filament-fallback-notifications');
    if (! container) {
        container = document.createElement('div');
        container.id = 'filament-fallback-notifications';
        container.style.position = 'fixed';
        container.style.top = '1rem';
        container.style.right = '1rem';
        container.style.zIndex = '9999';
        container.style.display = 'flex';
        container.style.flexDirection = 'column';
        container.style.alignItems = 'flex-end';
        container.style.pointerEvents = 'none';
        container.style.width = 'auto';
        container.style.maxWidth = 'max(360px, calc(100% - 2rem))';
        document.body.appendChild(container);
    }
    return container;
}

console.log('Alpine.js functions loaded successfully');
