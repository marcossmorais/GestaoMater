// Mater — Busca global do topo do portal Admin (alunos, professores e turmas).
// Padrão acessível combobox/listbox (baseado em phraseSuggest.js). Sem dependências.
(function () {

    const form = document.querySelector('[data-gsearch-form]');
    const input = document.querySelector('[data-gsearch-input]');
    const menu = document.getElementById('adminGlobalSearchList');
    const mobileBtn = document.querySelector('[data-gsearch-open]');
    if (!form || !input || !menu) return;

    const escapeHtml = (s) => String(s == null ? '' : s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

    const GROUPS = [
        ['students', 'Alunos', 'fa-user-graduate'],
        ['teachers', 'Professores', 'fa-chalkboard-teacher'],
        ['classes', 'Turmas', 'fa-users'],
    ];

    let items = [];
    let active = -1;
    let timer = null;
    let controller = null;

    function close() {
        menu.hidden = true;
        menu.innerHTML = '';
        items = [];
        active = -1;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function setMobileOpen(open) {
        form.classList.toggle('is-open', open);
        if (mobileBtn) mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            input.focus();
        } else {
            close();
        }
    }

    if (mobileBtn) {
        mobileBtn.addEventListener('click', (event) => {
            event.stopPropagation();
            setMobileOpen(!form.classList.contains('is-open'));
        });
    }

    function setActive(index) {
        const opts = menu.querySelectorAll('[role="option"]');
        opts.forEach((el, i) => {
            const on = i === index;
            el.classList.toggle('is-active', on);
            el.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        active = index;
        if (index >= 0 && opts[index]) {
            input.setAttribute('aria-activedescendant', opts[index].id);
            opts[index].scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }

    function render(data, query) {
        items = [];
        active = -1;
        let html = '';
        let idx = 0;

        GROUPS.forEach(([key, label, icon]) => {
            const list = Array.isArray(data[key]) ? data[key] : [];
            if (!list.length) return;
            html += `<div class="m-gsearch-group"><div class="m-gsearch-heading">${escapeHtml(label)}</div>`;
            list.forEach((entry) => {
                const url = typeof entry.url === 'string' && entry.url.startsWith('/') ? entry.url : '/admin/home';
                const optId = 'gsearch-opt-' + idx;
                items.push({ url, id: optId });
                html += `<a id="${optId}" role="option" aria-selected="false" class="m-gsearch-item" href="${escapeHtml(url)}">`
                    + `<i class="fas ${icon}" aria-hidden="true"></i>`
                    + `<span class="m-gsearch-item-body"><strong>${escapeHtml(entry.name)}</strong>`
                    + (entry.meta ? `<small>${escapeHtml(entry.meta)}</small>` : '')
                    + `</span></a>`;
                idx++;
            });
            html += '</div>';
        });

        if (!items.length) {
            html = `<div class="m-gsearch-empty">Nenhum resultado para "${escapeHtml(query)}". Pressione Enter para buscar na lista de alunos.</div>`;
        }

        menu.innerHTML = html;
        menu.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        input.removeAttribute('aria-activedescendant');
    }

    async function search(q) {
        if (controller) controller.abort();
        controller = new AbortController();
        try {
            const res = await fetch('/admin/busca?q=' + encodeURIComponent(q), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: controller.signal
            });
            if (!res.ok) return close();
            const data = await res.json();
            if (input.value.trim() !== q) return;
            render(data || {}, q);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            close();
        }
    }

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) return close();
        timer = setTimeout(() => search(q), 200);
    });

    input.addEventListener('keydown', (event) => {
        if (menu.hidden) {
            if (event.key === 'Escape' && form.classList.contains('is-open')) setMobileOpen(false);
            return;
        }
        if (event.key === 'ArrowDown') {
            if (!items.length) return;
            event.preventDefault();
            setActive((active + 1) % items.length);
        } else if (event.key === 'ArrowUp') {
            if (!items.length) return;
            event.preventDefault();
            setActive(active <= 0 ? items.length - 1 : active - 1);
        } else if (event.key === 'Enter') {
            if (active >= 0 && items[active]) {
                event.preventDefault();
                window.location.href = items[active].url;
            }
            // sem seleção: mantém o submit padrão para /admin/aluno/lista?busca=
        } else if (event.key === 'Escape') {
            event.preventDefault();
            close();
            if (form.classList.contains('is-open')) setMobileOpen(false);
        }
    });

    document.addEventListener('click', (event) => {
        if (!form.contains(event.target) && (!mobileBtn || !mobileBtn.contains(event.target))) {
            close();
            if (form.classList.contains('is-open')) setMobileOpen(false);
        }
    });

})();
