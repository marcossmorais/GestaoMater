// Mater — Frases prontas no registro de aula (etapa 8). Enquanto o professor escreve, sugere frases da escola e dele,
// filtradas pelas disciplinas do registro; "Frases prontas" mostra as mais usadas; "Salvar como minha frase" guarda uma nova.
// Uso: MaterPhrases.attach(textarea, { disciplines: () => [ids], discipline: () => id|null })
(function () {

    const cache = {};
    const SENTENCE = /[.;!?\n]/;

    const errors = {
        'texto-invalido': 'A frase precisa ter de 3 a 300 caracteres.',
        'frase-repetida': 'Você já tem essa frase.',
        'limite-frases': 'Você chegou ao limite de 200 frases. Apague alguma antes.',
        'disciplina-invalida': 'Disciplina inválida.'
    };

    function toast(message, type) {
        if (typeof tools !== 'undefined' && typeof tools.showToast === 'function') {
            tools.showToast(message, type === 'error' ? 'bg-danger' : 'bg-success');
        } else if (type === 'error') {
            window.alert(message);
        }
    }

    const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const normalize = (text) => String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

    async function post(url, body) {
        const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.error || 'falha');
        return result;
    }

    async function load(disciplines) {
        const key = disciplines.slice().sort((a, b) => a - b).join(',');
        if (!cache[key]) {
            cache[key] = fetch(`/portal-docente/frases?disciplinas=${encodeURIComponent(key)}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then((r) => (r.ok ? r.json() : { phrases: [] }))
                .then((d) => (d.phrases || []).map((p) => Object.assign(p, { norm: normalize(p.text) })))
                .catch(() => { delete cache[key]; return []; });
        }
        return cache[key];
    }

    // trecho que o professor está escrevendo: do fim da última frase até o cursor
    function fragment(textarea) {
        const caret = textarea.selectionStart;
        const before = textarea.value.slice(0, caret);
        let start = before.length;
        while (start > 0 && !SENTENCE.test(before[start - 1])) start--;
        const lead = before.slice(start).match(/^\s*/)[0].length;
        return { start: start + lead, end: caret, text: before.slice(start + lead) };
    }

    function matches(phrases, text) {
        const words = normalize(text).split(/\s+/).filter(Boolean);
        if (!words.length || normalize(text).length < 3) return [];
        const query = normalize(text.trim());
        return phrases
            .filter((p) => p.norm !== query && words.every((w) => p.norm.includes(w)))
            .sort((a, b) => (b.norm.startsWith(query) ? 1 : 0) - (a.norm.startsWith(query) ? 1 : 0))
            .slice(0, 5);
    }

    function attach(textarea, options) {
        if (!textarea || textarea.dataset.phrases) return;
        textarea.dataset.phrases = '1';
        const disciplines = () => (options.disciplines() || []).map(Number).filter(Boolean);

        const box = document.createElement('div');
        box.className = 'm-phrases';
        box.innerHTML = `
            <ul class="m-phrase-list" role="listbox" aria-label="Frases sugeridas" hidden></ul>
            <div class="m-phrase-bar">
                <button type="button" class="btn btn-light btn-sm" data-phrase-toggle aria-expanded="false"><i class="fas fa-comment-dots mr-1" aria-hidden="true"></i>Frases prontas</button>
                <button type="button" class="btn btn-link btn-sm" data-phrase-save><i class="fas fa-plus mr-1" aria-hidden="true"></i>Salvar como minha frase</button>
            </div>
            <div class="m-phrase-panel" hidden></div>`;
        textarea.insertAdjacentElement('afterend', box);

        const list = box.querySelector('.m-phrase-list');
        const panel = box.querySelector('.m-phrase-panel');
        const toggle = box.querySelector('[data-phrase-toggle]');
        let shown = [];
        let active = -1;
        let inserting = false; // o input disparado pela própria inserção não abre sugestões

        const hideList = () => { list.hidden = true; shown = []; active = -1; textarea.removeAttribute('aria-activedescendant'); };

        function insert(phrase, range) {
            const value = textarea.value;
            const start = range ? range.start : textarea.selectionStart;
            const end = range ? range.end : textarea.selectionEnd;
            const before = value.slice(0, start);
            const pad = before && !/\s$/.test(before) ? ' ' : '';
            const after = value.slice(end);
            const tail = after && !/^\s/.test(after) ? ' ' : '';
            textarea.value = before + pad + phrase.text + tail + after;
            const caret = (before + pad + phrase.text + tail).length;
            textarea.focus();
            textarea.setSelectionRange(caret, caret);
            inserting = true;
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            inserting = false;
            hideList();
            post('/portal-docente/frases/usar', { id: phrase.id }).catch(() => {});
            phrase.uses++;
        }

        function renderList() {
            list.innerHTML = shown.map((p, i) => `<li role="option" id="phrase-opt-${p.id}" class="${i === active ? 'is-active' : ''}" aria-selected="${i === active}"><button type="button" data-phrase-pick="${i}">${escapeHtml(p.text)}${p.own ? '<small>minha</small>' : ''}</button></li>`).join('');
            list.hidden = !shown.length;
            if (active >= 0 && shown[active]) textarea.setAttribute('aria-activedescendant', `phrase-opt-${shown[active].id}`);
        }

        let timer = null;
        textarea.addEventListener('input', (event) => {
            if (inserting) return;
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const frag = fragment(textarea);
                const phrases = await load(disciplines());
                shown = matches(phrases, frag.text);
                active = -1;
                renderList();
            }, 150);
        });

        textarea.addEventListener('keydown', (event) => {
            if (list.hidden || !shown.length) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                active = (active + (event.key === 'ArrowDown' ? 1 : -1) + shown.length) % shown.length;
                renderList();
            } else if ((event.key === 'Enter' || event.key === 'Tab') && active >= 0) {
                event.preventDefault();
                insert(shown[active], fragment(textarea));
            } else if (event.key === 'Escape') {
                hideList();
            }
        });

        textarea.addEventListener('blur', () => setTimeout(() => { if (!box.contains(document.activeElement)) hideList(); }, 150));

        list.addEventListener('mousedown', (event) => event.preventDefault()); // não tira o foco do texto
        list.addEventListener('click', (event) => {
            const button = event.target.closest('[data-phrase-pick]');
            if (button) insert(shown[parseInt(button.dataset.phrasePick, 10)], fragment(textarea));
        });

        // ---------- painel: as mais usadas para as disciplinas do registro
        async function renderPanel() {
            const phrases = await load(disciplines());
            panel.innerHTML = phrases.length
                ? `<div class="m-phrase-chips">${phrases.slice(0, 15).map((p) => `
                    <span class="m-phrase-chip"><button type="button" data-phrase-chip="${p.id}">${escapeHtml(p.text)}</button>${p.own ? `<button type="button" class="m-phrase-del" data-phrase-del="${p.id}" aria-label="Apagar minha frase" title="Apagar minha frase"><i class="fas fa-times"></i></button>` : ''}</span>`).join('')}</div>`
                : '<p class="m-phrase-empty">Nenhuma frase pronta para esta disciplina ainda.</p>';
        }

        toggle.addEventListener('click', async () => {
            const open = panel.hidden;
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', String(open));
            if (open) await renderPanel();
        });

        panel.addEventListener('click', async (event) => {
            const phrases = await load(disciplines());
            const pick = event.target.closest('[data-phrase-chip]');
            if (pick) {
                const phrase = phrases.find((p) => p.id === parseInt(pick.dataset.phraseChip, 10));
                if (phrase) insert(phrase, { start: textarea.value.length, end: textarea.value.length });
                return;
            }
            const del = event.target.closest('[data-phrase-del]');
            if (del && window.confirm('Apagar esta frase das suas frases prontas?')) {
                try {
                    await post('/portal-docente/frases/excluir', { id: parseInt(del.dataset.phraseDel, 10) });
                    Object.keys(cache).forEach((k) => delete cache[k]);
                    await renderPanel();
                } catch (e) { toast('Não foi possível apagar.', 'error'); }
            }
        });

        // ---------- salvar: o texto selecionado ou a frase em que está o cursor
        box.querySelector('[data-phrase-save]').addEventListener('click', async () => {
            const selected = textarea.value.slice(textarea.selectionStart, textarea.selectionEnd).trim();
            const suggestion = selected || fragment(textarea).text.trim();
            const text = window.prompt('Salvar como sua frase pronta:', suggestion);
            if (text === null) return;
            try {
                await post('/portal-docente/frases/salvar', { text, disciplineId: options.discipline ? options.discipline() : null });
                Object.keys(cache).forEach((k) => delete cache[k]);
                toast('Frase salva');
                if (!panel.hidden) await renderPanel();
            } catch (e) {
                toast(errors[e.message] || 'Não foi possível salvar.', 'error');
            }
        });
    }

    window.MaterPhrases = { attach };
})();
