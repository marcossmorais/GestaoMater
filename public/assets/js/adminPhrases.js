// Mater — Coordenação: frases prontas da escola (etapa 8): adicionar e desativar/reativar
(function () {

    const root = document.getElementById('adminPhrases');
    if (!root) return;

    const errors = {
        'texto-invalido': 'A frase precisa ter de 3 a 300 caracteres.',
        'frase-repetida': 'Essa frase já existe para essa disciplina.',
        'disciplina-invalida': 'Disciplina inválida.',
        'frase-inexistente': 'Essa frase não existe mais. Recarregue a página.'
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
        if (!response.ok) throw new Error(result.error || 'falha');
        return result;
    }

    const form = root.querySelector('[data-phrase-form]');
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            await post('/admin/frases/salvar', { text: form.text.value, disciplineId: parseInt(form.disciplineId.value, 10) || null });
            window.location.reload();
        } catch (e) {
            toast(errors[e.message] || 'Não foi possível salvar.', 'error');
            button.disabled = false;
        }
    });

    root.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-phrase-active]');
        if (!button) return;
        button.disabled = true;
        try {
            await post('/admin/frases/ativar', { id: parseInt(button.closest('[data-phrase]').dataset.phrase, 10), active: button.dataset.phraseActive === '1' });
            window.location.reload();
        } catch (e) {
            toast(errors[e.message] || 'Não foi possível salvar.', 'error');
            button.disabled = false;
        }
    });
})();
