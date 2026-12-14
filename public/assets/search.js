// Búsqueda incremental del panel: muestra coincidencias mientras se escribe.
// Sin JS, el formulario sigue llevando a la página de resultados.
(() => {
    const input = document.querySelector('form.search input[name="q"]');
    const list = document.getElementById('live-results');
    if (!input || !list) return;

    let timer = 0;
    let latest = 0;

    const render = (results) => {
        list.replaceChildren(...results.map((r) => {
            const a = document.createElement('a');
            a.href = `/barista/customers/${r.id}`;
            const name = document.createElement('span');
            name.className = 'rank-name';
            name.textContent = r.name;
            const meta = document.createElement('span');
            meta.className = 'rank-meta';
            meta.textContent = `${r.phone} · ${r.stamps}/10`;
            a.append(name, meta);
            const li = document.createElement('li');
            li.append(a);
            return li;
        }));
        list.hidden = results.length === 0;
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) { latest++; list.hidden = true; return; }
        timer = setTimeout(async () => {
            const mine = ++latest;
            try {
                const res = await fetch(`/barista/search?format=json&q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
                const { results } = await res.json();
                if (mine === latest) render(results); // ignora respuestas que llegan tarde
            } catch { /* sin red: queda el botón Buscar */ }
        }, 180);
    });
})();
