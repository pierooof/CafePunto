// Tema claro/oscuro. Se carga en <head> (sin defer) para fijar data-theme antes de pintar
// y evitar el parpadeo. Sin elección guardada, sigue el tema del sistema.
(() => {
    const KEY = 'cafepunto-theme';
    const root = document.documentElement;
    const systemDark = window.matchMedia('(prefers-color-scheme: dark)');

    const saved = () => {
        try { return localStorage.getItem(KEY); } catch { return null; }
    };

    const apply = (theme) => {
        root.dataset.theme = theme;
        document.querySelector('meta[name="theme-color"]')
            ?.setAttribute('content', theme === 'dark' ? '#100905' : '#3b2314');
        document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
            btn.setAttribute('aria-label', theme === 'dark' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
        });
    };

    apply(saved() || (systemDark.matches ? 'dark' : 'light'));
    document.addEventListener('DOMContentLoaded', () => apply(root.dataset.theme));

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-theme-toggle]');
        if (!btn) return;
        const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem(KEY, next); } catch { /* modo privado: solo dura la página */ }

        // El tema nuevo se abre como un círculo desde el botón (si el navegador lo permite).
        if (!document.startViewTransition || matchMedia('(prefers-reduced-motion: reduce)').matches) return apply(next);
        const { left, top, width, height } = btn.getBoundingClientRect();
        const x = left + width / 2;
        const y = top + height / 2;
        const radius = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
        root.classList.add('theme-vt');
        const transition = document.startViewTransition(() => apply(next));
        transition.ready.then(() => root.animate(
            { clipPath: [`circle(0 at ${x}px ${y}px)`, `circle(${radius}px at ${x}px ${y}px)`] },
            { duration: 550, easing: 'cubic-bezier(.2, .9, .2, 1)', pseudoElement: '::view-transition-new(root)' },
        ));
        transition.finished.finally(() => root.classList.remove('theme-vt'));
    });

    systemDark.addEventListener('change', (e) => {
        if (!saved()) apply(e.matches ? 'dark' : 'light');
    });
})();
