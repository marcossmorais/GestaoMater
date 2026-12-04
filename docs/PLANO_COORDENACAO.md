# Plano — Coordenação: planejamento, registro, observabilidade e avaliações

Decisões combinadas com o cliente em 03/12/2026. Cada etapa vira um PR. Coordenador e Administrador fazem tudo
o que está aqui (nenhuma rota `'role' => 'principal'`).

## Regras de base

- **Dia letivo**: segunda a sexta, dentro do período letivo (`periodo_letivo.data_inicio`–`data_fim`), sem feriado
  nem recesso no cronograma (da escola ou da turma). Fonte única: `App/Models/GeneralManagement/SchoolDays.php`.
- **Cronograma** (`evento_escolar`) é um só: sem turma = escola toda; com turma = só aquela turma.
- **Cores do dia** (o card inteiro, borda fina, eventos dentro com borda branca), por prioridade:
  feriado vermelho (também no sábado/domingo) › recesso verde claro › início/fim do ano letivo ciano ›
  avaliação laranja › evento/reunião/outro roxo › sábado e domingo azul › dia letivo cinza.
  Fora do ano letivo: sem cor (sábado e domingo continuam azuis; feriado continua vermelho).

## Etapas

1. **Cronograma: cores e dias letivos** — card do dia inteiro colorido; início/fim do ano automáticos pelo período letivo;
   `SchoolDays` classifica cada data (base das etapas seguintes). Semana de avaliação = evento "Avaliação" com início e fim.
2. **Planejamento e registro em sequência**
   - Planeja o dia D da turma/disciplina só se todos os dias letivos anteriores com aula dela já tiverem plano.
   - Registra a aula do dia D só se houver plano do dia D e o dia letivo anterior já estiver registrado.
   - Feriado/recesso não precisam de plano. "Sem aula neste dia" (com motivo) conta como preenchido.
   - Especialista: plano e registro por turma (cada turma tem sua sequência); botão "copiar plano para outras turmas".
   - Polivalente (Fund. 1): um planejamento e um registro por dia para a turma, com todas as disciplinas do dia.
     Feito: o **plano do dia** é um formulário só; o titular marca as matérias do dia e cada matéria marcada precisa de
     tema; cada matéria tem a sua habilidade BNCC, do componente dela (o servidor recusa código de outra matéria); atividades e o resto são opcionais. Grava um plano por matéria (`POST /portal-docente/planejamento/dia`,
     numa transação); matéria desmarcada perde o plano do dia (recusado se já registrada com a trava ligada) e plano sem
     mudança não é regravado, então mantém a revisão da coordenação. O calendário mostra um cartão "plano do dia" por
     turma, antes das aulas dos especialistas.
   - Editar sempre pode; excluir só o último da sequência. Quem entra no meio do ano começa na data da atribuição.
   - Configuração do admin **"Travar sequência"** (liga/desliga) e data a partir da qual conta; em produção fica fixa.
     A trava cuida só da ordem: aula sem plano nunca é registrada, com a trava ligada ou não (antes da data de início o
     registro é livre). A migração 48 põe a data de início no dia da implantação, para quem já usa o sistema não ficar
     travado pelos dias passados. Desfazer "sem aula" não pode deixar buraco antes de dias já planejados ou registrados.
   - **BNCC por matéria e segmento** (`App/Models/TeacherStudent/Bncc.php`, testes em `tests/BnccTest.php`): o código tem
     de ser do componente da disciplina e do ano da turma (Fund. 1 e 2: `EF` + anos + componente; Médio: `EM13` + área, sem
     série). Disciplina sem componente na BNCC (Filosofia e Espanhol no Fundamental) não aceita código. O servidor confere
     no plano, no plano do dia, no registro da aula, no diário do dia (das matérias do titular) e na edição da coordenação.
   - Feito: `App/Tools/PlanSequence.php` (regra), `App/Models/TeacherStudent/PlanSequence.php`, migração 44. O substituto
     do titular fica fora da trava; a data de início de quem assume no meio do ano é a da troca de professor.
3. **Revisão do planejamento e notificações** — coordenação aprova ✔, abre pendência ⚠ (texto) ou edita ✏ o plano;
   o professor recebe notificação no sininho (fora do mural). Chamada de atenção: atraso no planejamento, no registro,
   nas notas, ou texto livre. Professor alterou plano aprovado → volta a "aguardando revisão". Tudo auditado.
   - Feito: migração 45 (`plano_aula.revisao`, tabela `notificacao`), `/admin/observabilidade/professor` (semana,
     aguardando, pendências; aprovar todos da semana), `App/Models/Admin/PlanReview.php`, `App/Models/Teacher/Notification.php`,
     sininho e `/portal-docente/notificacoes`; o link da notificação abre o dia no calendário (`?data=`). A edição da
     coordenação não muda a situação da revisão. Aula de hoje sem registro não conta como atraso para a coordenação.
4. **Observabilidade** — Professores › professor: resumo, planejamento (calendário dele com revisão), registro de aulas,
   notas/boletins, notificações. Turmas › turma: professores e alunos (perfil igual ao do professor). Painel do professor
   com indicadores (não é índice): % de chamadas feitas, % de planejamento em dia, dias de atraso no planejamento e no
   registro, prazo médio para lançar notas.
   - Feito: abas na página do professor (resumo, planejamento, registros, notas e boletins, notificações), Painel dos
     professores na aba Por professor (ordenável), professores na página da turma. `App/Tools/TeacherIndicators.php`
     (regra) e `App/Models/Admin/TeacherIndicators.php`; o tempo para lançar notas vem da auditoria (corrigir a nota muda
     `data_postagem`). O titular do Fund. 1 conta a chamada diária uma vez por turma.
5. **Registro de aula pré-preenchido** — após a chamada, cards compactos do plano do dia (disciplinas, BNCC, objetivos,
   atividades) travados; caneta libera edição. Professor escreve o resumo/observações. Editar no registro não altera o plano.
   - Feito: cartão do plano em `lessons.js` (especialista) e em `components/dailyLog.php` (Fund. 1, todos os planos do
     dia); `LessonPlan::openFor` liga o registro vindo da chamada ao plano do dia; `LessonPlan::forClassDay` traz os planos
     do titular. Registrar só liga a aula ao plano (`fk_id_aula`); o conteúdo e a revisão do plano não mudam.
6. **Área de avaliações** (unifica roteiro, dias de prova e notas) — professor envia roteiro, marca dias de avaliação e
   lança notas. Coordenação vê quem lançou, solicita alteração ou altera a nota; cada alteração grava quem, de quem, quando.
   Ícone "i" mostra o histórico das últimas edições.
   - Feito: `/admin/avaliacoes` (menu Avaliações) lista as avaliações do período ativo em "Próximas provas" e "Já
     aplicadas", com roteiro (sem roteiro, novo, visto), notas lançadas, quem lançou e quantas notas a coordenação alterou;
     filtros por bimestre, etapa, turma, professor e situação. A página da avaliação (`/admin/avaliacoes/avaliacao`) mostra
     o roteiro (marcar como visto), os pedidos de alteração (atendido quando o professor mexe nas notas depois do pedido) e
     as notas: a coordenação altera em qualquer bimestre, com as mesmas regras do professor (`Gradebook::validateGrades`), e
     o professor recebe a notificação `nota_alterada`; "Pedir alteração" manda `nota_solicitacao` com o link para as notas.
     O "i" de cada aluno mostra quem lançou, alterou ou apagou, de quanto para quanto e quando, lido da auditoria da
     `nota_avaliacao` (`App/Tools/GradeHistory.php`, testes em `tests/GradeHistoryTest.php`). Migração 46: tipos novos e
     `notificacao.fk_id_avaliacao`, índice da auditoria por avaliação. No portal docente, Notas e Roteiro viraram as abas
     da área **Avaliações**.
7. **Mural** — professor seleciona várias turmas, só as dele (o servidor já recusa turma que não é dele).
   - Feito: no aviso, "Publicar também em" lista as outras turmas/disciplinas do professor (só as dele, sem a turma
     aberta) e "Marcar todas". `POST /portal-docente/mural/publicar` aceita `alsoTo`: confere cada uma no servidor
     (turma de outro professor = 403 + `NEGADO`, nada publicado) e grava um aviso por turma numa transação; se uma turma já
     tem 3 fixados, nada é publicado e a mensagem diz qual.
8. **Frases prontas** no registro (depois): pesquisar abordagem; sugestões ao digitar, filtradas pelas disciplinas do dia.
   - Abordagem escolhida: banco de frases sem serviço externo (sem IA, nada sai do servidor). Frases da escola (a
     coordenação cuida em `/admin/frases`: cria geral ou de uma disciplina, desativa/reativa) e frases de cada professor
     ("Salvar como minha frase", apaga no próprio painel). Migração 47 (`frase_pronta`, com 12 frases gerais de partida).
   - Feito: `public/assets/js/phraseSuggest.js` no resumo da aula (disciplina da aula) e no diário do dia do Fund. 1
     (disciplinas dos planos do dia; sem plano, as do titular). Ao digitar 3+ letras da frase atual, sugere até 5 (sem
     acento, todas as palavras); tocar troca o trecho pela frase. "Frases prontas" mostra as mais usadas. Ordem: da
     disciplina antes das gerais, as do professor antes das da escola, as mais usadas antes (`App/Tools/PhraseText.php`,
     testes em `tests/PhraseTextTest.php`).
