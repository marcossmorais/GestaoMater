// Mater — Observabilidade: painel de indicadores dos professores (etapa 4)
(function () {
    const table = document.querySelector('[data-ind-table]');
    if (!table) return;
    const body = table.tBodies[0];

    table.querySelectorAll('thead [data-sort]').forEach((button, col) => {
        button.addEventListener('click', () => {
            const asc = button.getAttribute('aria-sort') !== 'ascending';
            table.querySelectorAll('thead [data-sort]').forEach((b) => { b.removeAttribute('aria-sort'); const i = b.querySelector('i'); if (i) i.remove(); });
            button.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
            button.insertAdjacentHTML('beforeend', `<i class="fas fa-sort-${asc ? 'up' : 'down'}" aria-hidden="true"></i>`);

            const value = (row) => row.cells[col].dataset.value;
            const rows = Array.from(body.rows).sort((a, b) => {
                const r = button.dataset.sort === 'num' ? parseFloat(value(a)) - parseFloat(value(b)) : value(a).localeCompare(value(b), 'pt-BR');
                return asc ? r : -r;
            });
            rows.forEach((row) => body.appendChild(row));
        });
    });
})();
