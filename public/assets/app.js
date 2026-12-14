// Botón mostrar/ocultar contraseña. Sin JS el botón sigue oculto y el campo funciona igual.
document.querySelectorAll('[data-pw-toggle]').forEach((btn) => {
    const input = document.getElementById(btn.dataset.pwToggle);
    if (!input) return;
    btn.hidden = false;
    btn.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', String(show));
        btn.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
        input.focus();
    });
});

// Formularios con data-confirm piden confirmación antes de enviarse.
document.addEventListener('submit', (e) => {
    const form = e.target.closest?.('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) e.preventDefault();
});

// Service worker (tarjeta sin conexión). Al salir o borrar la cuenta se borra la copia guardada.
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
}
document.addEventListener('submit', async (e) => {
    const form = e.target.closest?.('form[action="/logout"], form[action="/account/delete"]');
    if (!form || e.defaultPrevented || !('caches' in window)) return;
    e.preventDefault();
    try { await caches.delete('cafepunto-card-v1'); } finally { form.submit(); }
});

// Cifras del panel: cuentan hasta su valor una sola vez (sin animación si se prefiere menos movimiento).
if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.querySelectorAll('[data-count]').forEach((el) => {
        const to = parseInt(el.textContent, 10);
        if (!(to > 0)) return;
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / 700);
            el.textContent = String(Math.round(to * (1 - (1 - t) ** 3)));
            if (t < 1) requestAnimationFrame(step);
        };
        el.textContent = '0';
        requestAnimationFrame(step);
    });
}
