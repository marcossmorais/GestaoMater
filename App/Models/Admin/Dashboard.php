<?php

namespace App\Models\Admin;

use MF\Model\Model;
use MF\Model\Container;
use App\Tools\SchoolDays;

class Dashboard extends Model
{

    /**
     * Totais do painel inicial do admin, em uma única consulta
     *
     * @return object
     */
    public function totals()
    {
        return $this->speedingUp(
            "SELECT
            (SELECT COUNT(*) FROM professor WHERE fk_id_situacao_conta_professor = 1) AS teachers ,
            (SELECT COUNT(*) FROM turma
                INNER JOIN periodo_letivo ON (turma.fk_id_periodo_letivo = periodo_letivo.id_ano_letivo)
                WHERE periodo_letivo.fk_id_situacao_periodo_letivo = 1) AS classes ,
            (SELECT COUNT(*) FROM disciplina) AS disciplines"
        )[0];
    }


    /**
     * Frequência de chamadas hoje: aulas previstas pela grade (e chamada diária do Fund. 1) vs chamadas feitas hoje.
     *
     * @return array{schoolDay: bool, done: int, expected: int, pct: ?int}
     */
    public function todayAttendance(string $today): array
    {
        $Calendar = Container::getModel('GeneralManagement\\SchoolCalendar');
        $events = $Calendar->between($today, $today, 'escola');
        $periods = $Calendar->periodsBetween($today, $today);
        $days = SchoolDays::classify($events, $periods, $today, $today);

        if (empty($days[$today]['school'])) {
            return ['schoolDay' => false, 'done' => 0, 'expected' => 0, 'pct' => null];
        }

        // dia_semana no banco: 2 = segunda .. 6 = sexta (App\Models\GeneralManagement\ClassSchedule::WEEKDAYS)
        $weekday = (int) date('w', strtotime($today)) + 1;

        // Fund. 1: conta 1 chamada diária por turma ativa com alunos ativos
        $stmtF1 = $this->db->prepare(
            "SELECT COUNT(*) AS expected,
                    COUNT(cd.id_chamada_diaria) AS done
             FROM turma t
             INNER JOIN periodo_letivo pl ON (t.fk_id_periodo_letivo = pl.id_ano_letivo)
             INNER JOIN curso c ON (t.fk_id_curso = c.id_curso)
             LEFT JOIN chamada_diaria cd ON (cd.fk_id_turma = t.id_turma AND cd.data_aula = :today)
             WHERE pl.fk_id_situacao_periodo_letivo = 1
               AND c.etapa = 'iniciais'
               AND EXISTS (SELECT 1 FROM matricula m WHERE m.fk_id_turma_matricula = t.id_turma AND m.fk_id_situacao_aluno = 1)"
        );
        $stmtF1->execute([':today' => $today]);
        $f1 = $stmtF1->fetch(\PDO::FETCH_OBJ);

        // Fund. 2 e Médio: disciplinas distintas com aula na grade hoje × chamadas registradas hoje
        $stmtOther = $this->db->prepare(
            "SELECT COUNT(*) AS expected,
                    COUNT(ch.fk_id_turma_disciplina) AS done
             FROM (
                 SELECT DISTINCT gh.fk_id_turma_disciplina
                 FROM grade_horario gh
                 INNER JOIN turma t ON (gh.fk_id_turma = t.id_turma)
                 INNER JOIN periodo_letivo pl ON (t.fk_id_periodo_letivo = pl.id_ano_letivo)
                 INNER JOIN curso c ON (t.fk_id_curso = c.id_curso)
                 WHERE pl.fk_id_situacao_periodo_letivo = 1
                   AND c.etapa <> 'iniciais'
                   AND gh.dia_semana = :weekday
             ) previstas
             LEFT JOIN (
                 SELECT DISTINCT fk_id_turma_disciplina
                 FROM chamada
                 WHERE data_aula = :today
             ) ch ON (ch.fk_id_turma_disciplina = previstas.fk_id_turma_disciplina)"
        );
        $stmtOther->execute([':weekday' => $weekday, ':today' => $today]);
        $other = $stmtOther->fetch(\PDO::FETCH_OBJ);

        $expected = (int) ($f1->expected ?? 0) + (int) ($other->expected ?? 0);
        $done = (int) ($f1->done ?? 0) + (int) ($other->done ?? 0);

        return [
            'schoolDay' => true,
            'done' => $done,
            'expected' => $expected,
            'pct' => $expected > 0 ? (int) round((100 * $done) / $expected) : null,
        ];
    }


    /**
     * Média de "% de planejamento em dia" a partir de TeacherIndicators::forTeachers().
     *
     * @return array{pct: ?int, teachers: int}
     */
    public static function planningOnTime(array $teachers): array
    {
        $pcts = [];
        foreach ($teachers as $t) {
            if (isset($t['total']['planShare']) && $t['total']['planShare'] !== null) {
                $pcts[] = (float) $t['total']['planShare'];
            }
        }

        $count = count($pcts);

        return [
            'pct' => $count ? (int) round(array_sum($pcts) / $count) : null,
            'teachers' => $count,
        ];
    }


    /**
     * Avaliações já aplicadas com aluno sem nota (mesma regra de AdminAssessmentController para situacao=pendentes).
     *
     * @return array{count: int, missingGrades: int, items: object[]}
     */
    public static function pendingExams(array $exams, string $today): array
    {
        $items = [];
        $missingGrades = 0;

        foreach ($exams as $e) {
            $missing = max(0, (int) $e->students - (int) $e->graded);
            if ($e->date <= $today && $missing > 0) {
                $e->missing = $missing;
                $items[] = $e;
                $missingGrades += $missing;
            }
        }

        usort($items, function ($a, $b) {
            return strcmp((string) $a->date, (string) $b->date) ?: ($b->missing <=> $a->missing);
        });

        return [
            'count' => count($items),
            'missingGrades' => $missingGrades,
            'items' => $items,
        ];
    }


    /**
     * Itens pendentes mais antigos da caixa (atestados, pedidos de ocorrência e roteiros não vistos).
     *
     * @return array[]
     */
    public function inboxAttentionItems(int $limit = 6): array
    {
        $items = [];

        $certs = $this->db->query(
            "SELECT am.id_atestado AS id, TO_CHAR(am.criado_em, 'YYYY-MM-DD') AS sort_date,
                    TO_CHAR(am.criado_em, 'DD/MM') AS label_date,
                    a.nome_aluno AS student, s.sigla || ' ' || ct.cedula AS class_label
             FROM atestado_medico am
             INNER JOIN matricula m ON (am.fk_id_matricula = m.id_matricula)
             INNER JOIN aluno a ON (m.fk_id_aluno = a.id_aluno)
             INNER JOIN turma t ON (m.fk_id_turma_matricula = t.id_turma)
             INNER JOIN serie s ON (t.fk_id_serie = s.id_serie)
             INNER JOIN cedula_turma ct ON (t.fk_id_cedula = ct.id_cedula_turma)
             WHERE am.enviado_pelo_aluno AND am.status = 'Pendente'
             ORDER BY am.criado_em ASC
             LIMIT " . (int) $limit
        )->fetchAll(\PDO::FETCH_OBJ);

        foreach ($certs as $c) {
            $items[] = [
                'sortDate' => $c->sort_date ?: '9999-12-31',
                'delay' => 0,
                'tag' => 'Atestado',
                'tone' => 'warn',
                'title' => $c->student . ' (' . $c->class_label . ')',
                'meta' => 'Enviado em ' . $c->label_date,
                'url' => '/admin/pedagogico?ver=atestados',
            ];
        }

        $reqs = $this->db->query(
            "SELECT so.id_solicitacao AS id, TO_CHAR(so.criado_em, 'YYYY-MM-DD') AS sort_date,
                    TO_CHAR(so.criado_em, 'DD/MM') AS label_date,
                    a.nome_aluno AS student, p.nome_professor AS teacher
             FROM solicitacao_ocorrencia so
             INNER JOIN matricula m ON (so.fk_id_matricula = m.id_matricula)
             INNER JOIN aluno a ON (m.fk_id_aluno = a.id_aluno)
             INNER JOIN professor p ON (so.fk_id_professor = p.id_professor)
             WHERE so.situacao = 'pendente'
             ORDER BY so.criado_em ASC
             LIMIT " . (int) $limit
        )->fetchAll(\PDO::FETCH_OBJ);

        foreach ($reqs as $r) {
            $items[] = [
                'sortDate' => $r->sort_date ?: '9999-12-31',
                'delay' => 0,
                'tag' => 'Pedido de ocorrência',
                'tone' => 'warn',
                'title' => $r->student,
                'meta' => 'Por ' . $r->teacher . ' em ' . $r->label_date,
                'url' => '/admin/pedagogico?ver=ocorrencias',
            ];
        }

        $guides = $this->db->query(
            "SELECT av.id_avaliacao AS id, TO_CHAR(av.roteiro_enviado_em, 'YYYY-MM-DD') AS sort_date,
                    TO_CHAR(av.roteiro_enviado_em, 'DD/MM') AS label_date,
                    av.descricao_avaliacao AS description, d.nome_disciplina AS discipline,
                    s.sigla || ' ' || ct.cedula AS class_label
             FROM avaliacoes av
             INNER JOIN turma_disciplina td ON (av.fk_id_turma_disciplina_avaliacao = td.id_turma_disciplina)
             INNER JOIN disciplina d ON (td.fk_id_disciplina = d.id_disciplina)
             INNER JOIN turma t ON (td.fk_id_turma = t.id_turma)
             INNER JOIN serie s ON (t.fk_id_serie = s.id_serie)
             INNER JOIN cedula_turma ct ON (t.fk_id_cedula = ct.id_cedula_turma)
             WHERE av.roteiro_enviado_em IS NOT NULL AND av.roteiro_visto_em IS NULL
             ORDER BY av.roteiro_enviado_em ASC
             LIMIT " . (int) $limit
        )->fetchAll(\PDO::FETCH_OBJ);

        foreach ($guides as $g) {
            $items[] = [
                'sortDate' => $g->sort_date ?: '9999-12-31',
                'delay' => 0,
                'tag' => 'Roteiro novo',
                'tone' => 'info',
                'title' => $g->description . ' · ' . $g->discipline . ' (' . $g->class_label . ')',
                'meta' => 'Enviado em ' . $g->label_date,
                'url' => '/admin/avaliacoes/avaliacao?id=' . (int) $g->id,
            ];
        }

        return $items;
    }


    /**
     * Monta "Precisa da sua atenção": até 6 itens, mais antigos primeiro, somando pendências da caixa,
     * atrasos de planejamento/registro dos professores e avaliações com notas atrasadas.
     *
     * @return array[]
     */
    public function attentionList(array $teachers, array $pendingExams, int $limit = 6): array
    {
        $items = $this->inboxAttentionItems($limit);

        foreach ($teachers as $t) {
            $planLate = (int) ($t['total']['planLate'] ?? 0);
            $recordLate = (int) ($t['total']['recordLate'] ?? 0);
            if ($planLate <= 0 && $recordLate <= 0) continue;

            $oldest = null;
            foreach ($t['units'] as $u) {
                if ($planLate > 0 && !empty($u['nextPlan'])) {
                    if ($oldest === null || $u['nextPlan'] < $oldest) $oldest = $u['nextPlan'];
                }
                if ($recordLate > 0 && !empty($u['nextRecord'])) {
                    if ($oldest === null || $u['nextRecord'] < $oldest) $oldest = $u['nextRecord'];
                }
            }

            $parts = [];
            if ($planLate > 0) $parts[] = $planLate . ($planLate === 1 ? ' dia sem plano' : ' dias sem plano');
            if ($recordLate > 0) $parts[] = $recordLate . ($recordLate === 1 ? ' aula sem registro' : ' aulas sem registro');

            $tab = $planLate > 0 ? 'planejamento' : 'registros';
            $items[] = [
                'sortDate' => $oldest ?: date('Y-m-d'),
                'delay' => $planLate + $recordLate,
                'tag' => $planLate > 0 ? 'Planejamento' : 'Registro',
                'tone' => ($planLate + $recordLate) >= 5 ? 'bad' : 'warn',
                'title' => $t['name'],
                'meta' => implode(' · ', $parts) . ($oldest ? ' (desde ' . date('d/m', strtotime($oldest)) . ')' : ''),
                'url' => '/admin/observabilidade/professor?id=' . (int) $t['id'] . '&aba=' . $tab,
            ];
        }

        foreach (array_slice($pendingExams, 0, $limit) as $e) {
            $missing = (int) ($e->missing ?? 0);
            $items[] = [
                'sortDate' => $e->date ?: '9999-12-31',
                'delay' => $missing,
                'tag' => 'Notas pendentes',
                'tone' => 'bad',
                'title' => $e->description . ' · ' . $e->discipline . ' (' . $e->class_label . ')',
                'meta' => $missing . ($missing === 1 ? ' aluno sem nota' : ' alunos sem nota') . ' · aplicada em ' . date('d/m', strtotime($e->date)),
                'url' => '/admin/avaliacoes/avaliacao?id=' . (int) $e->id,
            ];
        }

        usort($items, function ($a, $b) {
            return strcmp($a['sortDate'], $b['sortDate']) ?: ($b['delay'] <=> $a['delay']);
        });

        return array_slice($items, 0, $limit);
    }


    /**
     * Mini-calendário do mês atual (cores do SchoolDays::classify) e lista dos próximos 14 dias
     * (eventos do cronograma + avaliações marcadas).
     */
    public function agenda(string $today, array $exams): array
    {
        $monthStart = date('Y-m-01', strtotime($today));
        $monthEnd = date('Y-m-t', strtotime($today));
        $until = date('Y-m-d', strtotime($today . ' +14 days'));
        $rangeEnd = max($monthEnd, $until);

        $Calendar = Container::getModel('GeneralManagement\\SchoolCalendar');
        $events = $Calendar->between($monthStart, $rangeEnd);
        $periods = $Calendar->periodsBetween($monthStart, $rangeEnd);
        $days = SchoolDays::classify($events, $periods, $monthStart, $monthEnd);

        $upcoming = [];
        foreach ($events as $e) {
            if ($e->finish < $today || $e->start > $until) continue;
            $typeMeta = \App\Models\GeneralManagement\SchoolCalendar::TYPES[$e->type] ?? ['label' => 'Evento', 'icon' => 'fa-calendar-day'];
            $upcoming[] = [
                'date' => max($e->start, $today),
                'when' => $e->start === $e->finish
                    ? date('d/m', strtotime($e->start))
                    : date('d/m', strtotime($e->start)) . ' a ' . date('d/m', strtotime($e->finish)),
                'title' => $e->title,
                'meta' => $typeMeta['label'] . ' · ' . ($e->class_label ?: 'Toda a escola'),
                'kind' => $e->type,
                'url' => '/admin/cronograma?visao=dia&data=' . $e->start,
            ];
        }

        foreach ($exams as $ex) {
            if ($ex->date < $today || $ex->date > $until) continue;
            $upcoming[] = [
                'date' => $ex->date,
                'when' => date('d/m', strtotime($ex->date)),
                'title' => $ex->description . ' · ' . $ex->discipline,
                'meta' => 'Avaliação · ' . $ex->class_label,
                'kind' => 'prova',
                'url' => '/admin/avaliacoes/avaliacao?id=' . (int) $ex->id,
            ];
        }

        usort($upcoming, function ($a, $b) {
            return strcmp($a['date'], $b['date']) ?: strcmp($a['title'], $b['title']);
        });

        return [
            'today' => $today,
            'monthStart' => $monthStart,
            'monthEnd' => $monthEnd,
            'days' => $days,
            'upcoming' => array_slice($upcoming, 0, 12),
        ];
    }
}
