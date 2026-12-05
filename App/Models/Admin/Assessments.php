<?php

namespace App\Models\Admin;

use MF\Model\Model;

/**
 * Coordenação: área de avaliações (etapa 6 de docs/PLANO_COORDENACAO.md). Junta o roteiro, o dia da prova e as notas
 * de cada avaliação do período ativo; o histórico das notas vem da auditoria (App/Tools/GradeHistory.php).
 */
class Assessments extends Model
{

    const LABEL = "serie.sigla || ' ' || cedula_turma.cedula";

    const BASE = "
        FROM avaliacoes av
        INNER JOIN turma_disciplina td ON (av.fk_id_turma_disciplina_avaliacao = td.id_turma_disciplina)
        INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
        INNER JOIN professor ON (td.fk_id_professor = professor.id_professor)
        INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
        INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
        INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
        INNER JOIN curso ON (turma.fk_id_curso = curso.id_curso)
        INNER JOIN periodo_letivo pl ON (turma.fk_id_periodo_letivo = pl.id_ano_letivo)";

    const FIELDS = "
        av.id_avaliacao AS id, av.descricao_avaliacao AS description, av.fk_id_unidade_avaliacao AS unity,
        av.valor_avaliacao AS value, av.recuperacao AS recovery, av.recuperacao_final AS final, TO_CHAR(av.data_realizada, 'YYYY-MM-DD') AS date,
        td.id_turma_disciplina AS dc, turma.id_turma AS class_id, serie.sigla || ' ' || cedula_turma.cedula AS class_label,
        disciplina.nome_disciplina AS discipline, professor.id_professor AS teacher_id, professor.nome_professor AS teacher,
        curso.etapa AS stage,
        av.roteiro_enviado_em IS NOT NULL AS guide_sent, av.roteiro_visto_em IS NOT NULL AS guide_seen,
        COALESCE(TRIM(av.roteiro_assuntos), '') <> '' AS has_guide,
        COALESCE((SELECT string_agg(tipo, ',' ORDER BY tipo) FROM avaliacao_tipo WHERE fk_id_avaliacao = av.id_avaliacao), '') AS types,
        (SELECT COUNT(*) FROM matricula m WHERE m.fk_id_turma_matricula = td.fk_id_turma AND m.fk_id_situacao_aluno = 1) AS students,
        (SELECT COUNT(*) FROM nota_avaliacao n INNER JOIN matricula m ON (n.fk_id_matricula_aluno = m.id_matricula AND m.fk_id_situacao_aluno = 1)
          WHERE n.fk_id_avaliacao = av.id_avaliacao) AS graded";


    /**
     * Avaliações do período ativo
     *
     * @param array $f unit (0 = todos), stage, classId, teacherId, q (texto)
     */
    public function exams(array $f)
    {
        $where = ['pl.fk_id_situacao_periodo_letivo = 1'];
        $params = [];

        if (!empty($f['unit'])) { $where[] = 'av.fk_id_unidade_avaliacao = :unit'; $params[':unit'] = (int) $f['unit']; }
        if (!empty($f['stage'])) { $where[] = 'curso.etapa = :stage'; $params[':stage'] = (string) $f['stage']; }
        if (!empty($f['classId'])) { $where[] = 'turma.id_turma = :class'; $params[':class'] = (int) $f['classId']; }
        if (!empty($f['teacherId'])) { $where[] = 'professor.id_professor = :teacher'; $params[':teacher'] = (int) $f['teacherId']; }

        $stmt = $this->db->prepare(
            "SELECT " . self::FIELDS . self::BASE . "
             WHERE " . implode(' AND ', $where) . "
             ORDER BY av.data_realizada DESC, serie.sigla, cedula_turma.cedula, disciplina.nome_disciplina, av.id_avaliacao
             LIMIT 600"
        );
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    /**
     * Avaliações regulares do período ativo já realizadas (até $today) com aluno ativo sem nota, mais antigas primeiro.
     * Sem limite: alimenta o total de notas pendentes do Painel. Recuperação fica de fora (só quem ficou abaixo faz).
     */
    public function dueWithMissingGrades($today)
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM (
                SELECT " . self::FIELDS . self::BASE . "
                WHERE pl.fk_id_situacao_periodo_letivo = 1 AND NOT av.recuperacao AND av.data_realizada::date <= :today
             ) pendentes
             WHERE pendentes.students > pendentes.graded
             ORDER BY pendentes.date, pendentes.id"
        );
        $stmt->execute([':today' => $today]);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    public function exam($examId)
    {
        $stmt = $this->db->prepare(
            "SELECT " . self::FIELDS . ",
                    td.id_turma_disciplina AS discipline_class_id,
                    av.roteiro AS guide_notes, av.roteiro_assuntos AS guide_topics, av.roteiro_material AS guide_material,
                    TO_CHAR(av.roteiro_enviado_em, 'YYYY-MM-DD HH24:MI') AS guide_sent_at
             " . self::BASE . "
             WHERE av.id_avaliacao = :id"
        );
        $stmt->execute([':id' => (int) $examId]);

        return $stmt->fetch(\PDO::FETCH_OBJ) ?: null;
    }


    /**
     * Linhas da auditoria das notas destas avaliações (lançar, alterar, apagar), para App/Tools/GradeHistory
     *
     * @return array examId => [linhas]
     */
    public function historyRows(array $examIds)
    {
        $examIds = array_values(array_unique(array_map('intval', $examIds)));
        if (!$examIds) return [];

        $in = implode(',', array_map(function ($i) { return ':e' . $i; }, array_keys($examIds)));
        $stmt = $this->db->prepare(
            "SELECT COALESCE(depois, antes)->>'fk_id_avaliacao' AS exam_id, acao, antes, depois, ator_tipo, ator_nome,
                    TO_CHAR(criado_em AT TIME ZONE current_setting('TimeZone'), 'YYYY-MM-DD HH24:MI:SS') AS criado_em
             FROM auditoria
             WHERE entidade = 'nota_avaliacao' AND acao IN ('INSERT', 'UPDATE', 'DELETE')
               AND (COALESCE(depois, antes)->>'fk_id_avaliacao') IN ($in)
             ORDER BY criado_em"
        );
        foreach ($examIds as $i => $id) $stmt->bindValue(':e' . $i, (string) $id);
        $stmt->execute();

        $byExam = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_OBJ) as $r) $byExam[(int) $r->exam_id][] = $r;

        return $byExam;
    }


    /**
     * Pedidos de alteração feitos ao professor sobre esta avaliação
     */
    public function requests($examId)
    {
        $stmt = $this->db->prepare(
            "SELECT n.id_notificacao AS id, n.texto AS text, TO_CHAR(n.criado_em, 'YYYY-MM-DD HH24:MI:SS') AS created_at,
                    n.lida_em IS NOT NULL AS read, a.nome_administrador AS admin
             FROM notificacao n
             LEFT JOIN administrador a ON (n.fk_id_administrador = a.id_administrador)
             WHERE n.fk_id_avaliacao = :exam AND n.tipo = 'nota_solicitacao'
             ORDER BY n.criado_em DESC"
        );
        $stmt->execute([':exam' => (int) $examId]);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    /**
     * Pedidos de alteração de nota ainda não atendidos pelo professor no período letivo ativo (mais antigos primeiro).
     *
     * @return object[]
     */
    public function pendingGradeRequests(): array
    {
        $rows = $this->db->query(
            "SELECT n.id_notificacao AS id, n.fk_id_avaliacao AS exam_id, n.texto AS text,
                    TO_CHAR(n.criado_em AT TIME ZONE current_setting('TimeZone'), 'YYYY-MM-DD HH24:MI:SS') AS created_at,
                    TO_CHAR(n.criado_em AT TIME ZONE current_setting('TimeZone'), 'DD/MM/YYYY \"às\" HH24:MI') AS created_br,
                    a.nome_administrador AS admin,
                    av.descricao_avaliacao AS description, av.fk_id_unidade_avaliacao AS unity,
                    disciplina.nome_disciplina AS discipline,
                    " . self::LABEL . " AS class_label,
                    professor.nome_professor AS teacher
             FROM notificacao n
             INNER JOIN avaliacoes av ON (n.fk_id_avaliacao = av.id_avaliacao)
             INNER JOIN turma_disciplina td ON (av.fk_id_turma_disciplina_avaliacao = td.id_turma_disciplina)
             INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
             INNER JOIN professor ON (td.fk_id_professor = professor.id_professor)
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
             INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
             INNER JOIN periodo_letivo pl ON (turma.fk_id_periodo_letivo = pl.id_ano_letivo)
             LEFT JOIN administrador a ON (n.fk_id_administrador = a.id_administrador)
             WHERE n.tipo = 'nota_solicitacao' AND n.fk_id_avaliacao IS NOT NULL
               AND pl.fk_id_situacao_periodo_letivo = 1
             ORDER BY n.criado_em ASC"
        )->fetchAll(\PDO::FETCH_OBJ);

        if (!$rows) return [];

        $examIds = array_map(function ($r) { return (int) $r->exam_id; }, $rows);
        $history = $this->historyRows($examIds);

        $pending = [];
        foreach ($rows as $r) {
            $entries = \App\Tools\GradeHistory::entries($history[(int) $r->exam_id] ?? []);
            if (!\App\Tools\GradeHistory::answered($r->created_at, $entries)) {
                $pending[] = $r;
            }
        }

        return $pending;
    }


    /**
     * Turmas e professores do período ativo que têm avaliação (opções dos filtros)
     */
    public function filterOptions()
    {
        $classes = $this->db->query(
            "SELECT DISTINCT turma.id_turma AS id, " . self::LABEL . " AS label, curso.etapa AS stage, serie.sigla, cedula_turma.cedula
             " . self::BASE . " WHERE pl.fk_id_situacao_periodo_letivo = 1
             ORDER BY serie.sigla, cedula_turma.cedula"
        )->fetchAll(\PDO::FETCH_OBJ);

        $teachers = $this->db->query(
            "SELECT DISTINCT professor.id_professor AS id, professor.nome_professor AS name
             " . self::BASE . " WHERE pl.fk_id_situacao_periodo_letivo = 1
             ORDER BY professor.nome_professor"
        )->fetchAll(\PDO::FETCH_OBJ);

        return ['classes' => $classes, 'teachers' => $teachers];
    }
}
