// Mater — Coordenação: área de avaliações (etapa 6). Filtros da lista; na avaliação, histórico de cada nota (ícone "i"),
// alteração de notas pela coordenação e pedido de alteração ao professor.
(function () {

    const errors = {
        'nota-invalida': 'Nota inválida.',
        'nota-acima-do-valor': 'A nota passa do valor da avaliação.',
        'sem-recuperacao': 'Este aluno não ficou abaixo da média: não faz recuperação.',
        'aluno-fora-da-turma': 'Um aluno não está mais na turma. Recarregue a página.',
        'texto-invalido': 'Escreva o que precisa mudar (até 400 caracteres).',
        'texto-muito-longo': 'O motivo pode ter até 300 caracteres.',
        'avaliacao-inexistente': 'Essa avaliação não existe mais.',
        'falha-ao-salvar': 'Não foi possível salvar. Tente de novo.'
    };

    function toast(message, type) {
        if (typeof tools !== 'undefined' && typeof tools.showToast === 'function') {
            tools.showToast(message, type === 'error' ? 'bg-danger' : 'bg-success');
        } else if (type === 'error') {
            window.alert(message);
        }
    }

    async function post(url, body) {
        const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw Object.assign(new Error(result.error || 'falha-ao-salvar'), { student: result.student });
        return result;
    }

    // ---------- lista: os selects filtram ao mudar
    document.querySelectorAll('[data-asm-autosubmit]').forEach((select) => {
        select.addEventListener('change', () => select.form.submit());
    });

    const root = document.getElementById('adminAssessmentExam');
    if (!root) return;

    const examId = parseInt(root.dataset.exam, 10);
    const maxValue = parseFloat(root.dataset.value);

    // ---------- histórico da nota
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-asm-history]');
        if (!button) return;
        const list = button.closest('[data-student]').querySelector('.m-asm-history');
        list.hidden = !list.hidden;
        button.setAttribute('aria-expanded', String(!list.hidden));
    });

    // ---------- roteiro visto
    const seen = root.querySelector('[data-asm-guide-seen]');
    if (seen) {
        seen.addEventListener('click', async () => {
            seen.disabled = true;
            try {
                await post('/admin/pedagogico/roteiro/visto', { id: examId });
                const pill = root.querySelector('[data-asm-guide-pill]');
                if (pill) { pill.textContent = 'Visto'; pill.className = 'm-pill m-pill-ok'; }
                seen.remove();
            } catch (e) {
                seen.disabled = false;
                toast(errors[e.message] || errors['falha-ao-salvar'], 'error');
            }
        });
    }

    // ---------- pedido de alteração
    const requestForm = root.querySelector('[data-asm-request]');
    const requestOpen = root.querySelector('[data-asm-request-open]');
    const toggleRequest = (open) => {
        requestForm.hidden = !open;
        requestOpen.setAttribute('aria-expanded', String(open));
        if (open) requestForm.querySelector('textarea').focus();
    };
    requestOpen.addEventListener('click', () => toggleRequest(requestForm.hidden));
    requestForm.querySelector('[data-asm-request-cancel]').addEventListener('click', () => toggleRequest(false));
    requestForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const text = requestForm.querySelector('textarea').value.trim();
        if (!text) return toast(errors['texto-invalido'], 'error');
        const button = requestForm.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            await post('/admin/avaliacoes/solicitar', { exam: examId, text });
            toast('Pedido enviado ao professor');
            window.location.reload();
        } catch (e) {
            toast(errors[e.message] || errors['falha-ao-salvar'], 'error');
        } finally {
            button.disabled = false;
        }
    });

    // ---------- notas
    const form = root.querySelector('[data-asm-grades]');
    const inputs = Array.from(form.querySelectorAll('.m-asm-input'));
    if (!inputs.length) return;

    const save = form.querySelector('[data-asm-save]');
    const dirtyLabel = form.querySelector('[data-asm-dirty]');
    const changed = () => inputs.filter((input) => input.value.trim() !== input.dataset.original);

    function refresh() {
        const list = changed();
        inputs.forEach((input) => input.closest('[data-student]').classList.toggle('is-dirty', list.includes(input)));
        save.disabled = !list.length;
        dirtyLabel.textContent = list.length ? `${list.length} ${list.length === 1 ? 'nota alterada' : 'notas alteradas'}` : 'Nenhuma nota alterada';
    }
    inputs.forEach((input) => input.addEventListener('input', refresh));

    window.addEventListener('beforeunload', (event) => {
        if (changed().length) { event.preventDefault(); event.returnValue = ''; }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const list = changed();
        if (!list.length) return;

        const grades = {};
        for (const input of list) {
            const raw = input.value.trim().replace(',', '.');
            const value = raw === '' ? null : Number(raw);
            if (value !== null && (Number.isNaN(value) || value < 0 || value > maxValue + 0.001)) {
                input.focus();
                return toast(Number.isNaN(value) ? errors['nota-invalida'] : errors['nota-acima-do-valor'], 'error');
            }
            grades[input.closest('[data-student]').dataset.student] = value;
        }

        const removed = Object.values(grades).filter((v) => v === null).length;
        if (removed && !window.confirm(`${removed === 1 ? 'Uma nota será apagada' : removed + ' notas serão apagadas'}. Continuar?`)) return;

        save.disabled = true;
        try {
            const result = await post('/admin/avaliacoes/notas/salvar', { exam: examId, grades, reason: form.querySelector('[name="reason"]').value.trim() });
            inputs.forEach((input) => { input.dataset.original = input.value.trim(); });
            toast(result.changed ? 'Notas salvas. O professor foi avisado.' : 'Nada mudou.');
            window.location.reload();
        } catch (e) {
            const input = e.student && form.querySelector(`[name="grade-${e.student}"]`);
            if (input) input.focus();
            toast(errors[e.message] || errors['falha-ao-salvar'], 'error');
            refresh();
        }
    });
})();
