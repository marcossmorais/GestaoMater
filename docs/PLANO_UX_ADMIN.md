# Plano — Simplificação do portal Admin/Coordenação (UX)

Plano de execução task por task para um agente de código. Leia **todo** este arquivo e o `AGENTS.md` antes da primeira
task. Decidido com o dono do produto em 04/12/2026.

## 1. Objetivo

A sidebar do admin tem 14 itens e submenus, e a mesma entidade (aluno, professor, turma) tem duas ou três telas
diferentes. O objetivo é **reorganizar a navegação sem perder nenhuma funcionalidade**:

- menu curto, por entidade (como "Dashboard · Teachers · Students · Calendar…" de um painel escolar moderno);
- **uma página por entidade**, com tudo dela;
- o que espera resposta da coordenação num lugar só (**Pendências**);
- o painel inicial (home) mostra o resumo do que importa e leva às telas de detalhe.

## 2. Princípios (não negociáveis)

1. **Nenhuma funcionalidade some.** Toda ação que existe hoje continua acessível, no máximo a 2 cliques da nova página
   da entidade. Se uma task não consegue manter uma ação, pare e registre no PR.
2. **Nenhuma rota é removida nem renomeada** (exceto na T10, só com aprovação). Links antigos, favoritos e o smoke test
   continuam funcionando. Muda o menu e para onde os botões levam.
3. **Reaproveitar, não reescrever.** As telas antigas de cadastro (modais carregados por AJAX, jQuery em
   `public/assets/js/main.js`) continuam sendo usadas; a página nova **abre o mesmo modal**. Não reescreva formulários
   legados.
4. **As páginas da Observabilidade são as páginas oficiais** de professor, turma e aluno. Elas são as mais completas.
   O item "Observabilidade" continua no menu, com esse nome.
5. **Coordenador e Administrador veem o mesmo menu**, menos a seção Sistema (só Administrador, hierarquia 1).
6. Regras de negócio, banco e portais Docente/Aluno **não mudam** neste plano. Nenhuma migração é necessária
   (se achar que precisa, pare e pergunte).

## 3. Regras do projeto que valem em toda task (resumo do AGENTS.md)

- PHP 8.4, MVC próprio (`vendor/MF`), PostgreSQL, Bootstrap 4 + jQuery/JS puro. **Sem framework JS, sem CDN, sem
  dependência nova.** Chart.js já está no projeto (veja como `adminObservability.js` carrega).
- Controllers finos; SQL só em `App/Models/*`, sempre PDO com parâmetros. Lista de ids em `IN (...)`: só com
  `array_map('intval', …)`.
- **Escapar toda saída** em views (`htmlspecialchars(..., ENT_QUOTES)`; nas views novas use o helper
  `$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };`). Em JS, `escapeHtml` antes de `innerHTML`.
- Rota que grava dado: `'method' => 'POST'` em `App/Route.php`. Ação só do Administrador: `'role' => 'principal'`
  na rota (esconder botão não basta).
- **Mobile-first**: alvos de toque ≥ 44px; tabela vira card no celular; testar em 375px. Modo escuro funcionando.
- CSS novo em `public/assets/css/mater.css`, com prefixo `m-` (siga os padrões `.m-panel`, `.m-page-head`,
  `.m-pill`, `.m-empty`). JS novo em `public/assets/js/`, carregado com `asset()`.
- Git: uma branch por task a partir da anterior (`feat/admin-ux-tN-nome`), Conventional Commits em inglês
  (`feat(admin): …`), corpo em português se precisar. **Nunca** commitar `.env`, dados reais, `docs/treinamento/`.
  Sem `--force`, sem `--no-verify`.
- Antes de cada commit: lint (`docker exec mater-app php -l arquivo`), testes
  (`for f in tests/*Test.php; do docker exec mater-app php /var/www/html/$f; done`) e smoke de leitura
  (`MSYS_NO_PATHCONV=1 docker exec mater-app sh /var/www/html/docker/smoke-test.sh`) com **0 erros**.
  **Não rode `smoke-test.sh --writes`** (altera o banco de dev).
- Login de teste no dev: admin "Usuário Padrão" / 867532 (Administrador). Se o login travar por excesso de tentativas:
  `docker exec mater-db psql -U mater -d mater -c "delete from limite_tentativa"`.
- Ao final de cada task, atualizar `docs/PROPOSTA_ESCOPO.md` (uma linha `- [x]` descrevendo o que mudou) e marcar a
  task aqui (seção 7).

## 4. Inventário: o que existe hoje (leia estes arquivos)

| Área | Rota | Arquivos principais |
|---|---|---|
| Sidebar | — | `App/Views/admin/components/painelLeft.php`; barra inferior mobile `App/Views/admin/components/navbarBottom.php`; layout `App/Views/layouts/AdminLayout.php` |
| Busca do topo | form GET `/admin/aluno/lista?busca=` | `App/Views/components/topbarTools.php` |
| Home | `/admin/home` | `AdminController::home`, `App/Views/admin/home.php` |
| Gestão geral (ano letivo, segmentos, salas, disciplinas, turmas) | `/admin/gestao/*` (99 rotas) | `AdminManagementController`, `App/Views/admin/management/*` |
| Perfil da turma (modal legado) | `/admin/gestao/turma/perfil-turma?id=` | `AdminManagementController::classProfile`, `management/components/modalClassProfile.php`, handlers em `main.js` delegados em `#profileClassModal` |
| Alunos: cadastrar/buscar + modal de perfil | `/admin/aluno/*` | `AdminStudentController`, `student/studentList.php`, `student/components/modalStudentProfile.php` (cadastro, notas, faltas, atestados, ocorrências, responsáveis, declarações) |
| Docentes: cadastrar/buscar + modal | `/admin/professor/*` | `AdminTeacherController`, `teacher/teacherList.php`, `teacher/components/modalTeacherProfile.php` |
| Administradores | `/admin/administrador/*` | só hierarquia 1 |
| Mural geral | `/admin/mural` | `AdminBoardController`, `admin/board.php` |
| Ocorrências | `/admin/ocorrencias` | `AdminOccurrenceController`, `admin/occurrences/index.php` |
| Cronograma | `/admin/cronograma` | `AdminCalendarController`, `admin/calendar/index.php` |
| Recebidos (roteiros, atestados, pedidos de ocorrência) | `/admin/pedagogico` | `AdminPedagogicalController`, `admin/pedagogical.php` |
| Área de avaliações | `/admin/avaliacoes` | `AdminAssessmentController`, `admin/assessments/*` |
| Frases prontas | `/admin/frases` | `AdminPhraseController`, `admin/phrases.php` |
| Observabilidade (abas turmas · disciplinas · professores, filtros e gráficos) | `/admin/observabilidade?aba=` | `AdminObservabilityController`, `admin/observability/index.php`, `adminObservability.js`, `adminIndicators.js` |
| Página da turma (alunos em risco, professores, carômetro) | `/admin/observabilidade/turma?id=` | `admin/observability/class.php` |
| Perfil pedagógico do aluno + boletim | `/admin/observabilidade/aluno?id=<matrícula>` | `AdminObservabilityController::student` (renderiza `teacherPortal/studentFile`) |
| Página do professor (resumo, planejamento, registros, notas, notificações) | `/admin/observabilidade/professor?id=&aba=` | `AdminTeacherReviewController`, `admin/observability/teacher.php`, `adminTeacherReview.js` |
| Carômetro | `/admin/carometro` | `AdminObservabilityController::faceBook` |
| Importação, Auditoria | `/admin/importacao`, `/admin/auditoria` | só hierarquia 1 |
| Configurações | link `#settings` na sidebar | `App/Views/admin/settings.php` |

Peça já pronta para reaproveitar: `App/Views/admin/observability/components/profileModals.php` monta as cascas dos
modais `#profileStudentModal` e `#profileTeacherModal` (as mesmas das listas) e é incluído em `observability/index.php`
e `class.php`. Os botões com `[data-student-profile]` / `[data-teacher-profile]` abrem esses modais (veja
`adminObservability.js`). **Use esse mesmo mecanismo** para "Editar cadastro".

Problemas encontrados que entram no plano:
- **Duplicações**: aluno (modal da lista × perfil da observabilidade), professor (modal × página da observabilidade),
  turma (modal da Gestão × página da observabilidade), roteiros (Recebidos × Área de avaliações), carômetro (menu ×
  aba da turma), ocorrências (menu × Recebidos × modal do aluno).
- **Bug**: em `navbarBottom.php`, o item "Sair da conta" aponta para `/admin/gestao` (deve ser `/admin/sair`).

## 5. Navegação alvo

```
MENU
  Painel            /admin/home
  Turmas            /admin/observabilidade?aba=turmas
  Alunos            /admin/aluno/lista
  Professores       /admin/observabilidade?aba=professores
  Avaliações        /admin/avaliacoes
  Pendências  (N)   /admin/pedagogico            (contador de itens pendentes)
  Mural             /admin/mural
  Cronograma        /admin/cronograma
  Observabilidade   /admin/observabilidade?aba=disciplinas   (visão analítica, filtros e gráficos)
ESCOLA
  Estrutura escolar /admin/gestao                (ano letivo, segmentos, salas, disciplinas, gerenciar turmas)
  Frases prontas    /admin/frases
SISTEMA   (só Administrador)
  Equipe            /admin/administrador/lista
  Importação        /admin/importacao
  Auditoria         /admin/auditoria
rodapé: Configurações · Sair
```

Saem do menu (a rota continua existindo e é acessada por dentro das páginas): Carômetro (aba da turma e botão em
Turmas), Ocorrências (aba de Pendências), submenus "Cadastrar/Buscar" de Aluno e Docente (viram botão "+ Novo"
na lista), "Recebidos" (vira Pendências).

**Destaque ativo do menu**: hoje cada `<li name="…">` é marcado pelo JS da página. Como Turmas, Professores e
Observabilidade apontam para a mesma rota com `?aba=` diferente, o item ativo deve ser decidido pela URL completa
(caminho + `aba`). Páginas de detalhe acendem o pai: `/admin/observabilidade/turma` → Turmas;
`/admin/observabilidade/professor` → Professores; `/admin/observabilidade/aluno` → Alunos; `/admin/carometro` → Turmas;
`/admin/ocorrencias` → Pendências; `/admin/gestao/*` → Estrutura escolar.

## 6. Tasks

Ordem obrigatória: T0 → T1 → T2 … Cada task = 1 branch + 1 PR (ou 1 commit, se o dono pedir tudo num PR só).

---

### T0 — Preparação (sem commit)

1. `git checkout main && git pull`, criar `feat/admin-ux-t1-menu`.
2. Subir o ambiente (`docker compose up -d`), aplicar migrações
   (`MSYS_NO_PATHCONV=1 docker exec mater-app php /var/www/html/database/migrate.php`).
3. Rodar testes e smoke e anotar o resultado de base (deve ser 0 erros).
4. Abrir no navegador, logado como admin, cada rota da tabela da seção 4, em desktop e em 375px, e anotar o que cada
   tela faz (isso é a lista de verificação do princípio 1).

---

### T1 — Sidebar nova + barra inferior mobile

**Arquivos**: `painelLeft.php`, `navbarBottom.php`, `mater.css`, o JS que marca o item ativo (procure por
`name="home"`/`sidebar-lists` em `public/assets/js/mater.js` e `main.js`).

Passos:
1. Reescrever a lista de `painelLeft.php` com os grupos da seção 5 (títulos de grupo `MENU`, `ESCOLA`, `SISTEMA` no
   mesmo estilo do `<p>Navegação</p>` atual). Manter: logo, botão Minimizar, modo recolhido (`sidebar-responsive`),
   rodapé com Configurações (`#settings`, mesmo comportamento de hoje) e adicionar "Sair" (`/admin/sair`).
2. Seção SISTEMA só com `(int) $_SESSION['Admin']['hierarchyFunction'] === 1` (mesma checagem de hoje).
3. Marcar o item ativo pela URL (regra da seção 5), com `aria-current="page"` no link ativo. Pode ser em PHP
   (comparando `parse_url($_SERVER['REQUEST_URI'])` e `$_GET['aba']`) — preferível, porque funciona sem JS.
4. Pendências mostra um contador (badge) quando houver itens: por enquanto conte só o que `/admin/pedagogico` já
   lista como pendente (roteiros não vistos + atestados pendentes + pedidos de ocorrência pendentes). Crie
   `App/Models/Admin/Inbox.php` com `counts(): array` (uma consulta por tipo, `COUNT(*)`), chamado uma vez no
   `painelLeft.php`. A T6 amplia esse contador.
5. Ícones Font Awesome já usados no projeto (ex.: Painel `fa-home`, Turmas `fa-users`, Alunos `fa-user-graduate`,
   Professores `fa-chalkboard-teacher`, Avaliações `fa-marker`, Pendências `fa-inbox`, Mural `fa-thumbtack`,
   Cronograma `fa-calendar-alt`, Observabilidade `fa-chart-line`, Estrutura `fa-sliders-h`, Frases `fa-comment-dots`,
   Equipe `fa-user-cog`, Importação `fa-file-import`, Auditoria `fa-history`).
6. `navbarBottom.php` (mobile): Painel · Turmas · Pendências (com badge) · Mais. "Mais" abre a sidebar (reaproveite o
   botão que já abre o menu no celular). **Corrigir** o link de "Sair" para `/admin/sair`.

Aceite:
- [ ] Todo item da seção 5 abre a rota certa; Coordenador não vê SISTEMA (testar com um usuário hierarquia 2, ou
      mudando temporariamente a sessão); rotas `'role' => 'principal'` continuam com 403 para o Coordenador.
- [ ] Item ativo correto em cada página listada na seção 5, inclusive as páginas de detalhe.
- [ ] Menu recolhido, modo escuro e 375px funcionando; alvos ≥ 44px.
- [ ] Nenhuma rota removida; smoke 0 erros.

Commit: `feat(admin): group the sidebar by entity and add the inbox counter`.

---

### T2 — Painel (home) novo

**Arquivos**: `AdminController::home`, `App/Views/admin/home.php`, model novo `App/Models/Admin/Dashboard.php`,
JS novo `public/assets/js/adminHome.js`, `mater.css`.

Layout (desktop: grade 2/3 + 1/3; celular: uma coluna nesta ordem):
1. **Linha de indicadores** (4 cards clicáveis):
   - Alunos ativos → `/admin/aluno/lista` (fonte: `Student::countActive()`, já usado hoje).
   - Frequência de hoje: % de chamadas feitas hoje sobre as aulas previstas hoje → `/admin/observabilidade?aba=turmas`.
     Fonte: turma/disciplinas com aula hoje em `grade_horario` (dia da semana) × `chamada` com `data_aula = CURRENT_DATE`;
     Fund. 1 conta a `chamada_diaria` da turma. Se hoje não é dia letivo (`App\Tools\SchoolDays`), mostrar "Sem aula hoje".
   - Planejamento em dia: média de "% de planejamento em dia" dos professores → `/admin/observabilidade?aba=professores`.
     Fonte: `Admin\TeacherIndicators::forTeachers()` (mesmo cálculo do Painel dos professores; não recalcule de outro jeito).
   - Notas pendentes: avaliações já aplicadas com aluno sem nota → `/admin/avaliacoes?situacao=pendentes`.
     Fonte: `Admin\Assessments::exams([...])` filtrando como `AdminAssessmentController::index` faz para `pendentes`.
2. **Precisa da sua atenção** (coluna larga): até 6 itens, os mais antigos primeiro, cada um com link:
   pendências da T1 (`Inbox`), professores com atraso no planejamento ou no registro (dos indicadores, maior atraso
   primeiro, link para a página do professor), avaliações com notas atrasadas. Vazio: "Nada pendente".
3. **Agenda** (coluna estreita): mini-calendário do mês (dias com a mesma cor do cronograma — reutilize
   `SchoolDays::classify`) e a lista dos próximos 14 dias: eventos do cronograma (`SchoolCalendar::between`) e
   avaliações marcadas. Link "Ver cronograma".
4. **Gráficos** (2 cards, Chart.js): frequência por segmento (Fund. 1, Fund. 2, Médio) e alunos em risco por turma
   (top 8). Reaproveite os dados que `Admin\Observability::summarize` já calcula (campos `stages` e `charts`) — não
   duplique SQL.
5. Manter "Atividades recentes" (auditoria) como último card, recolhido no celular.
6. **Remover** "Matriculados recentemente" (matrícula é fora de escopo do sistema).

Desempenho: a home não pode ficar lenta. `TeacherIndicators::forTeachers()` monta a sequência de todos os
professores; meça o tempo da página (<1 s no dev). Se passar, calcule os indicadores do painel numa chamada AJAX
separada (`GET /admin/home/indicadores`, JSON) e mostre um esqueleto de carregamento.

Aceite:
- [ ] Cada número bate com a tela de destino (conferir à mão com 2 professores e 2 turmas).
- [ ] Todos os cards levam à tela de detalhe; nada some de quem usava "Atividades recentes".
- [ ] 375px em uma coluna, modo escuro, sem erro no console.

Commit: `feat(admin): dashboard with indicators, attention list and agenda`.

---

### T3 — Uma página do aluno

Página oficial: `/admin/observabilidade/aluno?id=<id_matricula>`.

Passos:
1. No topo dessa página, uma barra de ações: **Editar cadastro, responsáveis e documentos** (abre o modal legado
   `#profileStudentModal` com o mesmo carregamento das listas: inclua `observability/components/profileModals.php`
   e use `[data-student-profile]` com o id que o modal espera — confira em `studentList.php`/`main.js` se é o id da
   matrícula ou do aluno), **Boletim** (já existe), **Ocorrências** (âncora para a seção de ocorrências da página).
2. A lista `/admin/aluno/lista` (resultado de cada linha/card): clique principal abre a página oficial; um botão
   secundário "Editar cadastro" continua abrindo o modal. Botão "+ Novo aluno" no topo da lista → `/admin/aluno/cadastro`.
3. Busca do topo (`topbarTools.php`) continua indo para a lista; na T8 ela vira busca global.
4. Na página da turma (`class.php`), o nome do aluno já leva à página oficial — conferir.

Aceite:
- [ ] Tudo o que o modal antigo fazia (cadastro, foto, responsáveis, atestados, ocorrências, declarações de matrícula
      e frequência, notas, faltas) continua funcionando **a partir da página oficial**.
- [ ] Aluno sem matrícula ativa: a lista não quebra (mostrar só "Editar cadastro").

Commit: `feat(admin): one student page with the record editor inside`.

---

### T4 — Uma página do professor

Página oficial: `/admin/observabilidade/professor?id=`.

Passos:
1. Nova aba **Cadastro** em `AdminTeacherReviewController::TABS` / `teacher.php`: mostra os dados principais (nome,
   e-mail, telefone, situação da conta, disciplinas que leciona — use os dados que `teacherProfile` já monta) e o
   botão **Editar cadastro** que abre o modal legado `#profileTeacherModal` (`[data-teacher-profile]`).
2. Professores no menu → Painel dos professores (`/admin/observabilidade?aba=professores`). Lá, botão
   "+ Novo professor" (`/admin/professor/cadastro`) e link "Lista de cadastro" (`/admin/professor/lista`).
3. `/admin/professor/lista`: clique principal abre a página oficial; botão secundário "Editar cadastro" abre o modal.

Aceite:
- [ ] Abas existentes (resumo, planejamento com aprovar/pendência/editar, registros, notas, notificações, chamada de
      atenção) intactas.
- [ ] Editar cadastro, foto e atribuições continua funcionando a partir da página oficial.

Commit: `feat(admin): teacher page gets the record tab`.

---

### T5 — Uma página da turma

Página oficial: `/admin/observabilidade/turma?id=`.

Passos:
1. Barra de ações no topo: **Gerenciar turma** — abre o modal legado de perfil da turma (disciplinas, horário,
   titular/substituição, avisos, histórico de notas, médias, configurações). Copie a casca `#profileClassModal` de
   `management/pages/classeManagement.php` para `observability/components/profileModals.php` (o id **tem de ser**
   `profileClassModal`: os handlers do `main.js` são delegados por ele) e carregue o conteúdo com a mesma chamada que
   a lista de turmas da Gestão usa (procure quem chama `/admin/gestao/turma/perfil-turma`).
2. Atalhos na barra: **Avaliações da turma** → `/admin/avaliacoes?turma=<id>` (a Área de avaliações já filtra por
   turma) e **Carômetro** (a aba `ver=carometro` que já existe).
3. Na lista de turmas da Gestão (`/admin/gestao/turma`), o nome da turma leva à página oficial; "Gerenciar" continua
   abrindo o modal.
4. A aba Avaliações do modal legado: trocar o conteúdo por um aviso com link para `/admin/avaliacoes?turma=<id>`
   **somente se** tudo o que ela faz (criar avaliação, lançar nota pelo admin) já existir na Área de avaliações.
   Se não existir, **não mexa** e registre no PR.

Aceite:
- [ ] Todas as ações do modal da turma funcionam abertas a partir da página oficial (testar: adicionar disciplina,
      salvar horário, trocar titular, criar e remover substituição, criar aviso).
- [ ] Carômetro e lista de alunos em risco intactos.

Commit: `feat(admin): class page opens the class manager and assessments`.

---

### T6 — Pendências (substitui "Recebidos")

Rota: `/admin/pedagogico` (mesma rota, título novo "Pendências").

Passos:
1. Abas no topo da página (padrão de abas de `observability/teacher.php`): **Pedidos de ocorrência** · **Atestados**
   · **Planos aguardando revisão** · **Notas pedidas** · **Ocorrências** (a lista de `/admin/ocorrencias`, por link ou
   incluída) — cada aba com contador.
2. Roteiros: **sair daqui** (a Área de avaliações já mostra roteiro novo/visto e marca como visto). No lugar, um card
   "N roteiros novos" com link para `/admin/avaliacoes?situacao=roteiro-novo`.
3. Planos aguardando revisão: lista por professor (nome, quantos planos, o mais antigo), link para
   `/admin/observabilidade/professor?id=…&aba=planejamento&ver=aguardando`. Fonte: `Admin\PlanReview::counts` ou
   consulta nova em `PlanReview` (por professor, `revisao = 'aguardando'`).
4. Notas pedidas: pedidos de alteração (`notificacao.tipo = 'nota_solicitacao'`) ainda não atendidos — use
   `Admin\Assessments::requests` + `GradeHistory::answered` como a página da avaliação faz.
5. `Inbox::counts()` passa a somar: roteiros novos, atestados pendentes, pedidos de ocorrência pendentes, planos
   aguardando, pedidos de nota não atendidos. O badge da sidebar e o card do Painel usam esse número.
6. `/admin/ocorrencias` continua existindo; o menu a acessa por esta página.

Aceite:
- [ ] Aceitar/recusar atestado e pedido de ocorrência funcionam como antes (mesmo JS, mesmas rotas POST).
- [ ] Contador da sidebar = soma dos contadores das abas.

Commit: `feat(admin): inbox page for everything waiting on coordination`.

---

### T7 — Escola e Sistema

Passos:
1. `/admin/gestao` (Gestão geral) passa a se chamar **Estrutura escolar**: título e textos. As áreas (ano letivo,
   segmentos, salas, disciplinas, turmas) continuam como estão. Adicionar um card "Frases prontas" com link para
   `/admin/frases` (que fica no grupo ESCOLA do menu).
2. Seção SISTEMA do menu já criada na T1; conferir que Equipe (administradores), Importação e Auditoria só aparecem
   para o Administrador e que as rotas com `'role' => 'principal'` seguem bloqueando o Coordenador.

Aceite:
- [ ] Nenhuma tela da Gestão mudou de comportamento.

Commit: `feat(admin): school structure and system sections`.

---

### T8 — Busca global no topo

Passos:
1. Rota nova `GET /admin/busca?q=` (JSON), controller fino, SQL em `App/Models/Admin/Search.php`:
   até 5 alunos (nome, turma, link para a página oficial pela matrícula ativa), 5 professores (link para a página
   oficial), 5 turmas (link para a página da turma). Mínimo 2 caracteres; `ILIKE` com parâmetro
   (`'%' || :q || '%'`), sem acento: `unaccent` só se a extensão já existir — senão compare com `lower()`.
2. `topbarTools.php`: placeholder "Buscar aluno, professor ou turma…"; ao digitar (debounce 200 ms) mostra o menu de
   resultados agrupado; setas + Enter navegam; Enter sem seleção mantém o comportamento atual (lista de alunos).
   Acessível: `role="combobox"`, `aria-expanded`, `aria-activedescendant` (copie o padrão de `phraseSuggest.js`).
3. Não registrar o termo buscado em log (LGPD).

Aceite:
- [ ] Busca acha aluno, professor e turma; resultado leva à página oficial; funciona no celular.

Commit: `feat(admin): global search for students, teachers and classes`.

---

### T9 — Revisão final

1. Repetir a lista da T0 (cada função antiga, a partir das páginas novas) e anexar o resultado no PR.
2. Testes, smoke 0 erros, 375px e modo escuro em todas as telas mexidas, console sem erro.
3. Atualizar `docs/PROPOSTA_ESCOPO.md` (seção do admin) e marcar as tasks abaixo.

---

### T10 — (só com aprovação do dono) Remover sobras de rematrícula do admin

Rematrícula é fora de escopo (o colégio usa outro sistema). Sobras: aba `#class-rematrug` do modal da turma
(`modalClassProfile.php`, `listRequestRematrung.php`), handlers em `main.js` (`#addRematrung`,
`containerRematrugRequests`), controle `controlRematrug` em Configurações, rotas `/admin/gestao/turma/perfil-turma/rematricular`
e `.../solicitacoes-rematricula`. **Pergunte antes**; se aprovado, remova a interface primeiro (rotas por último) e
rode o smoke.

## 7. Andamento

- [x] T0 Preparação
- [x] T1 Sidebar e barra mobile
- [x] T2 Painel
- [x] T3 Página do aluno
- [x] T4 Página do professor
- [x] T5 Página da turma
- [x] T6 Pendências
- [x] T7 Escola e Sistema
- [x] T8 Busca global
- [x] T9 Revisão final
- [ ] T10 Rematrícula (aguarda aprovação)
