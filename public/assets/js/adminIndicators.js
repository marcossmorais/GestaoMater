// Mater — Observabilidade e Professores: ordenação de tabelas, expansão de disciplinas e filtros rápidos de professores
(function () {

    // 1. Ordenação em todas as tabelas [data-ind-table] (preserva sub-linhas [data-detail-for])
    document.querySelectorAll('[data-ind-table]').forEach((table) => {
        const body = table.tBodies[0];
        if (!body) return;

        table.querySelectorAll('thead [data-sort]').forEach((button, col) => {
            button.addEventListener('click', () => {
                const asc = button.getAttribute('aria-sort') !== 'ascending';
                table.querySelectorAll('thead [data-sort]').forEach((b) => {
                    b.removeAttribute('aria-sort');
                    const i = b.querySelector('i');
                    if (i) i.remove();
                });
                button.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
                button.insertAdjacentHTML('beforeend', `<i class="fas fa-sort-${asc ? 'up' : 'down'}" aria-hidden="true"></i>`);

                const mainRows = Array.from(body.rows).filter((r) => !r.hasAttribute('data-detail-for'));
                const value = (row) => (row.cells[col] && row.cells[col].dataset.value !== undefined ? row.cells[col].dataset.value : '');

                mainRows.sort((a, b) => {
                    const r = button.dataset.sort === 'num'
                        ? parseFloat(value(a)) - parseFloat(value(b))
                        : value(a).localeCompare(value(b), 'pt-BR');
                    return asc ? r : -r;
                });

                mainRows.forEach((row) => {
                    body.appendChild(row);
                    const id = row.getAttribute('data-row-id');
                    if (id) {
                        const detail = body.querySelector(`tr[data-detail-for="${id}"]`);
                        if (detail) body.appendChild(detail);
                    }
                });
            });
        });
    });

    // 2. Expansão das turmas de uma disciplina na tabela "Por disciplina"
    document.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-disc-toggle]');
        if (!btn) return;
        const targetId = btn.getAttribute('data-disc-toggle');
        const detail = document.querySelector(`tr[data-detail-for="${targetId}"]`);
        if (!detail) return;
        const open = detail.hidden;
        detail.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    // 3. Filtros rápidos da tela Professores (nome, disciplina, segmento)
    const filterBar = document.querySelector('[data-teacher-filters]');
    if (!filterBar) return;

    const nameInput = filterBar.querySelector('[data-tf-name]');
    const discSelect = filterBar.querySelector('[data-tf-discipline]');
    const stageSelect = filterBar.querySelector('[data-tf-stage]');
    const rows = Array.from(document.querySelectorAll('[data-tf-row]'));
    const cards = Array.from(document.querySelectorAll('[data-tf-card]'));
    const counter = document.querySelector('[data-teacher-count]');
    const emptyMsg = document.querySelector('[data-tf-empty]');

    const norm = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

    function applyFilters() {
        const q = norm(nameInput ? nameInput.value.trim() : '');
        const disc = discSelect ? discSelect.value : '';
        const stage = stageSelect ? stageSelect.value : '';

        const match = (el) => {
            if (q && !norm(el.dataset.tfName).includes(q)) return false;
            if (disc && !(el.dataset.tfDisciplines || '').split('|').includes(disc)) return false;
            if (stage && !(el.dataset.tfStages || '').split('|').includes(stage)) return false;
            return true;
        };

        let visible = 0;
        rows.forEach((r) => {
            const ok = match(r);
            r.hidden = !ok;
            if (ok) visible++;
        });
        cards.forEach((c) => {
            c.hidden = !match(c);
        });

        if (counter) {
            const total = rows.length;
            counter.textContent = visible === total
                ? `${total} professor${total === 1 ? '' : 'es'}`
                : `${visible} de ${total} professor${total === 1 ? '' : 'es'}`;
        }
        if (emptyMsg) {
            emptyMsg.hidden = visible > 0;
        }
    }

    if (nameInput) nameInput.addEventListener('input', applyFilters);
    if (discSelect) discSelect.addEventListener('change', applyFilters);
    if (stageSelect) stageSelect.addEventListener('change', applyFilters);

})();
