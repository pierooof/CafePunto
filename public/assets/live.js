// Tarjeta viva, sin recargar la página.
//  - Cliente: consulta /card/state y, si hay novedades, se redibuja y el sello nuevo cae.
//  - Barista: los formularios marcados con data-inplace se envían por fetch y la ficha se actualiza.
// Sin JS todo sigue funcionando con recargas normales.
(() => {
    const main = document.getElementById('main');
    if (!main) return;

    const lit = () => main.querySelectorAll('.stamps .is-on').length;

    // Sustituye el contenido de <main> por el de la respuesta y anima los sellos que acaban de aparecer.
    async function swap(res) {
        const next = new DOMParser().parseFromString(await res.text(), 'text/html').getElementById('main');
        if (!next) return location.reload();
        const before = lit();
        main.replaceChildren(...next.childNodes);
        const after = lit();
        if (after > before) {
            const stamps = main.querySelectorAll('.stamps .stamp');
            for (let i = before; i < after; i++) stamps[i]?.classList.add('is-new');
            navigator.vibrate?.(30);
        }
    }

    // --- Cliente: sondeo ligero solo con la pestaña visible.
    if (main.querySelector('[data-live]')) {
        const poll = async () => {
            const card = main.querySelector('[data-live]');
            if (document.hidden || !card) return;
            try {
                const state = await fetch('/card/state', { headers: { Accept: 'application/json' }, cache: 'no-store' });
                const { version } = await state.json();
                if (version === card.dataset.live) return;
                const page = await fetch('/card', { cache: 'no-store' });
                if (page.ok && !page.redirected) await swap(page);
            } catch { /* sin red o sesión caducada: se reintenta en el siguiente ciclo */ }
        };
        setInterval(poll, 5000);
        document.addEventListener('visibilitychange', poll);
    }

    // Sin conexión (tarjeta guardada por el service worker): aviso visible por CSS (.is-offline).
    const syncOnline = () => document.documentElement.classList.toggle('is-offline', !navigator.onLine);
    syncOnline();
    addEventListener('online', syncOnline);
    addEventListener('offline', syncOnline);

    // Mientras se enseña el QR la pantalla no se apaga (se suelta a los 2 minutos).
    if (main.querySelector('[data-live]') && 'wakeLock' in navigator) {
        let lock = null;
        const hold = async () => {
            if (document.visibilityState !== 'visible' || lock) return;
            try {
                lock = await navigator.wakeLock.request('screen');
                lock.addEventListener('release', () => { lock = null; });
                setTimeout(() => lock?.release(), 120000);
            } catch { /* sin permiso o sin batería: no pasa nada */ }
        };
        hold();
        document.addEventListener('visibilitychange', hold);
    }

    // --- Barista: envío de formularios en el sitio.
    document.addEventListener('submit', async (e) => {
        const form = e.target.closest?.('form[data-inplace]');
        if (!form || e.defaultPrevented) return;
        e.preventDefault();
        // El FormData se arma antes de deshabilitar: un botón deshabilitado no envía su valor (amount).
        const body = new FormData(form, e.submitter);
        form.querySelectorAll('button').forEach((b) => { b.disabled = true; });
        try {
            const res = await fetch(form.action, { method: 'POST', body });
            // Si nos mandan a otra parte (p. ej. sesión caducada) o falla, se muestra tal cual.
            if (!res.ok || !new URL(res.url).pathname.startsWith('/barista/customers/')) return location.assign(res.ok ? res.url : location.href);
            await swap(res);
        } catch {
            // Sin respuesta: recargar enseña el estado real (y un reenvío no duplicaría: lleva request_id).
            location.reload();
        }
    });
})();
