// Mater — Coordenação: revisão do planejamento de um professor (aprovar, pendência, editar) e chamada de atenção
(function () {

    const root = document.getElementById('teacherReview');
    if (!root) return;

    const teacherId = parseInt(root.dataset.teacher, 10);

    const errors = {
        'nota-obrigatoria': 'Escreva qual é a pendência (até 500 caracteres).',
        'titulo-obrigatorio': 'O plano precisa de um título.',
        'codigo-bncc-invalido': 'Código BNCC inválido. Ex.: EF05MA01 ou EM13LGG101.',
        'bncc-de-outra-materia': 'A habilidade BNCC é de outra matéria ou de outro ano. Use uma da matéria deste plano, do ano da turma.',
        'texto-muito-longo': 'Texto longo demais.',
        'texto-invalido': 'Escreva a mensagem (até 500 caracteres).',
        'plano-inexistente': 'Esse plano não existe mais. Recarregue a página.',
        'planos-invalidos': 'Alguns planos mudaram. Recarregue a página.',
        'falha-ao-salvar': 'Não foi possível salvar. Tente de novo.'
    };

    function toast(message, type) {
        if (typeof tools !== 'undefined' && typeof tools.showToast === 'function') {
            tools.showToast(message, type === 'error' ? 'bg-danger' : 'bg-success');
        } else if (type === 'error') {
            window.alert(message);
        }
    }

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    async function post(url, body) {
        const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.error || 'falha-ao-salvar');
        return result;
    }

    const fail = (e) => toast(errors[e.message] || errors['falha-ao-salvar'], 'error');

    // ---------- Chamada de atenção
    const attention = root.querySelector('[data-review-attention]');
    const attentionOpen = root.querySelector('[data-review-attention-open]');
    let attentionType = 'atraso_planejamento';

    attentionOpen.addEventListener('click', () => {
        attention.hidden = !attention.hidden;
        attentionOpen.setAttribute('aria-expanded', String(!attention.hidden));
        if (!attention.hidden) attention.elements.text.focus();
    });
    root.querySelector('[data-review-attention-cancel]').addEventListener('click', () => {
        attention.hidden = true;
        attentionOpen.setAttribute('aria-expanded', 'false');
    });
    root.querySelector('[data-review-types]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-type]');
        if (!button) return;
        attentionType = button.dataset.type;
        root.querySelectorAll('[data-review-types] [data-type]').forEach((b) => {
            b.classList.toggle('is-active', b === button);
            b.setAttribute('aria-pressed', String(b === button));
        });
        attention.elements.text.value = button.dataset.suggest || '';
        attention.elements.text.focus();
    });
    attention.addEventListener('submit', async (event) => {
        event.preventDefault();
        const text = attention.elements.text.value.trim();
        if (!text) return toast(errors['texto-invalido'], 'error');
        const button = attention.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            await post('/admin/observabilidade/professor/notificar', { teacher: teacherId, type: attentionType, text });
            toast('Notificação enviada ao professor');
            window.location.reload();
        } catch (e) {
            button.disabled = false;
            fail(e);
        }
    });

    // ---------- Aprovar todos da semana
    const approveAll = root.querySelector('[data-review-approve-all]');
    if (approveAll) {
        approveAll.addEventListener('click', async () => {
            const plans = JSON.parse(approveAll.dataset.reviewApproveAll);
            if (!window.confirm(`Aprovar os ${plans.length} planos aguardando revisão nesta semana? O professor recebe uma notificação.`)) return;
            approveAll.disabled = true;
            try {
                await post('/admin/observabilidade/professor/plano/aprovar-todos', { plans });
                toast('Planos aprovados');
                window.location.reload();
            } catch (e) {
                approveAll.disabled = false;
                fail(e);
            }
        });
    }

    // ---------- Ações de cada plano
    const fields = [
        ['title', 'Título', 'input', 160],
        ['bnccCode', 'Código BNCC', 'input', 12],
        ['bnccSkill', 'Habilidade BNCC', 'textarea', 1000],
        ['objectives', 'Objetivos', 'textarea', 2000],
        ['development', 'Passo a passo', 'textarea', 4000],
        ['resources', 'Recursos', 'textarea', 1000],
        ['assessment', 'Como avaliar', 'textarea', 1000],
        ['homework', 'Tarefa de casa', 'textarea', 1000]
    ];

    function issueForm() {
        return `
            <form class="m-review-form" data-review-issue novalidate>
                <label class="m-att-field"><span class="m-att-label">Qual é a pendência? O professor recebe esta mensagem.</span>
                    <textarea class="form-control" name="note" rows="3" maxlength="500" required></textarea></label>
                <div class="m-plan-actions">
                    <button type="button" class="btn btn-light" data-review-close>Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane mr-2"></i>Enviar pendência</button>
                </div>
            </form>`;
    }

    function editForm(plan) {
        const inputs = fields.map(([name, label, tag, max]) => tag === 'input'
            ? `<label class="m-att-field"><span class="m-att-label">${label}</span><input class="form-control" name="${name}" maxlength="${max}" value="${escapeHtml(plan[name] || '')}"></label>`
            : `<label class="m-att-field"><span class="m-att-label">${label}</span><textarea class="form-control" name="${name}" rows="2" maxlength="${max}">${escapeHtml(plan[name] || '')}</textarea></label>`).join('');
        return `
            <form class="m-review-form" data-review-edit novalidate>
                ${inputs}
                <label class="m-att-field"><span class="m-att-label">Recado para o professor (opcional)</span>
                    <input class="form-control" name="message" maxlength="300" placeholder="Ex.: ajustei os objetivos à habilidade da BNCC."></label>
                <div class="m-plan-actions">
                    <button type="button" class="btn btn-light" data-review-close>Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check mr-2"></i>Salvar edição</button>
                </div>
            </form>`;
    }

    root.addEventListener('click', async (event) => {
        const close = event.target.closest('[data-review-close]');
        if (close) {
            close.closest('[data-review-form]').innerHTML = '';
            return;
        }

        const button = event.target.closest('[data-review-action]');
        if (!button) return;
        const card = button.closest('[data-review-plan]');
        const plan = JSON.parse(card.dataset.reviewPlan);
        const box = card.querySelector('[data-review-form]');

        if (button.dataset.reviewAction === 'aprovar') {
            button.disabled = true;
            try {
                const result = await post('/admin/observabilidade/professor/plano/revisar', { plan: plan.id, action: 'aprovar' });
                const pill = card.querySelector('[data-review-status]');
                pill.textContent = result.label;
                pill.className = 'm-pill m-pill-ok';
                card.className = card.className.replace(/is-\w+/, 'is-aprovado');
                button.remove();
                const note = card.querySelector('.m-review-note');
                if (note) note.remove();
                toast('Plano aprovado');
            } catch (e) {
                button.disabled = false;
                fail(e);
            }
            return;
        }

        box.innerHTML = button.dataset.reviewAction === 'pendencia' ? issueForm() : editForm(plan);
        box.querySelector('textarea, input').focus();
    });

    root.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-review-issue], [data-review-edit]');
        if (!form || form === attention) return;
        event.preventDefault();
        const card = form.closest('[data-review-plan]');
        const plan = JSON.parse(card.dataset.reviewPlan);
        const submit = form.querySelector('[type="submit"]');

        let url = '/admin/observabilidade/professor/plano/revisar';
        let body;
        if (form.matches('[data-review-issue]')) {
            const note = form.elements.note.value.trim();
            if (!note) return toast(errors['nota-obrigatoria'], 'error');
            body = { plan: plan.id, action: 'pendencia', note };
        } else {
            url = '/admin/observabilidade/professor/plano/editar';
            body = { plan: plan.id };
            fields.concat([['message']]).forEach(([name]) => { body[name] = form.elements[name].value.trim(); });
            if (!body.title) return toast(errors['titulo-obrigatorio'], 'error');
        }

        submit.disabled = true;
        try {
            await post(url, body);
            toast(body.action === 'pendencia' ? 'Pendência enviada ao professor' : 'Plano editado; o professor foi avisado');
            window.location.reload();
        } catch (e) {
            submit.disabled = false;
            fail(e);
        }
    });

})();
