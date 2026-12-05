<?php

namespace App\Models\Admin;

use MF\Model\Model;

/**
 * Coordenação: planejamento de um professor com revisão (aprovar, pendência, editar) e o que foi registrado
 * (database/45_revisao_planejamento_notificacao.sql). A trilha das mudanças fica na auditoria do plano_aula.
 */
class PlanReview extends Model
{

    const STATUS = [
        'aguardando' => ['Aguardando revisão', 'm-pill-info'],
        'aprovado' => ['Aprovado', 'm-pill-ok'],
        'pendencia' => ['Pendência', 'm-pill-warn'],
    ];

    const LABEL = "serie.sigla || ' ' || cedula_turma.cedula";


    public function teacher($teacherId)
    {
        $stmt = $this->db->prepare(
            "SELECT id_professor AS id, nome_professor AS name, foto_perfil_professor AS photo FROM professor WHERE id_professor = :id"
        );
        $stmt->execute([':id' => (int) $teacherId]);

        return $stmt->fetch(\PDO::FETCH_OBJ) ?: null;
    }


    /**
     * Turmas/disciplinas do professor no período letivo ativo
     */
    public function assignments($teacherId)
    {
        $stmt = $this->db->prepare(
            "SELECT td.id_turma_disciplina AS dc, turma.id_turma AS class_id, " . self::LABEL . " AS class_label,
                    disciplina.nome_disciplina AS discipline, curso.etapa AS stage
             FROM turma_disciplina td
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
             INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
             INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
             INNER JOIN curso ON (turma.fk_id_curso = curso.id_curso)
             INNER JOIN periodo_letivo pl ON (turma.fk_id_periodo_letivo = pl.id_ano_letivo)
             WHERE td.fk_id_professor = :teacher AND pl.fk_id_situacao_periodo_letivo = 1
             ORDER BY serie.sigla, cedula_turma.cedula, disciplina.nome_disciplina"
        );
        $stmt->execute([':teacher' => (int) $teacherId]);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    /**
     * Planos do professor no período (ou todos os que não estão aprovados), com a aula registrada a partir deles
     *
     * @param string|null $status filtra pela revisão; null = todos
     */
    public function plans($teacherId, $from, $to, $status = null)
    {
        $where = 'p.fk_id_professor = :teacher';
        $params = [':teacher' => (int) $teacherId];

        if ($from) {
            $where .= ' AND p.data_aula BETWEEN :from AND :to';
            $params += [':from' => $from, ':to' => $to];
        }
        if ($status) {
            $where .= ' AND p.revisao = :status';
            $params[':status'] = $status;
        }

        $stmt = $this->db->prepare(
            "SELECT p.id_plano AS id, p.fk_id_turma_disciplina AS dc, TO_CHAR(p.data_aula, 'YYYY-MM-DD') AS date,
                    p.titulo AS title, p.quantidade_aulas AS lessons, p.habilidade_bncc_codigo AS bncc_code, p.habilidade_bncc AS bncc_skill,
                    p.objetivos AS objectives, p.desenvolvimento AS development, p.recursos AS resources, p.avaliacao AS assessment,
                    p.tarefa AS homework, p.revisao AS status, p.revisao_nota AS note,
                    TO_CHAR(p.revisado_em, 'DD/MM HH24:MI') AS reviewed_at, a.nome_administrador AS reviewer,
                    TO_CHAR(p.atualizado_em, 'DD/MM HH24:MI') AS updated_at,
                    " . self::LABEL . " AS class_label, disciplina.nome_disciplina AS discipline,
                    COALESCE((SELECT string_agg(tipo, ',' ORDER BY tipo) FROM plano_aula_atividade WHERE fk_id_plano = p.id_plano), '') AS activities,
                    aula.id_aula AS lesson_id, aula.observacao AS lesson_notes, aula.habilidade_bncc_codigo AS lesson_bncc
             FROM plano_aula p
             INNER JOIN turma_disciplina td ON (p.fk_id_turma_disciplina = td.id_turma_disciplina)
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
             INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
             INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
             LEFT JOIN aula ON (aula.id_aula = p.fk_id_aula)
             LEFT JOIN administrador a ON (a.id_administrador = p.revisado_por)
             WHERE $where
             ORDER BY p.data_aula, serie.sigla, cedula_turma.cedula, p.id_plano
             LIMIT 300"
        );
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    /**
     * Registros do período sem plano ligado: aulas da disciplina e diário do dia do titular
     *
     * @param int[] $disciplineClassIds
     * @param int[] $homeroomClassIds
     */
    public function records(array $disciplineClassIds, array $homeroomClassIds, $from, $to)
    {
        $rows = [];

        if ($disciplineClassIds) {
            $ids = implode(',', array_map('intval', $disciplineClassIds));
            $stmt = $this->db->prepare(
                "SELECT aula.fk_id_turma_disciplina AS dc, NULL::integer AS class_id, TO_CHAR(aula.data_aula, 'YYYY-MM-DD') AS date,
                        aula.observacao AS text, aula.habilidade_bncc_codigo AS bncc
                 FROM aula
                 WHERE aula.fk_id_turma_disciplina IN ($ids) AND aula.data_aula BETWEEN :from AND :to
                   AND NOT EXISTS (SELECT 1 FROM plano_aula p WHERE p.fk_id_aula = aula.id_aula)"
            );
            $stmt->execute([':from' => $from, ':to' => $to]);
            $rows = $stmt->fetchAll(\PDO::FETCH_OBJ);
        }

        if ($homeroomClassIds) {
            $ids = implode(',', array_map('intval', $homeroomClassIds));
            $stmt = $this->db->prepare(
                "SELECT NULL::integer AS dc, fk_id_turma AS class_id, TO_CHAR(data_aula, 'YYYY-MM-DD') AS date, texto AS text,
                        array_to_string(habilidades_bncc, ', ') AS bncc
                 FROM diario_dia WHERE fk_id_turma IN ($ids) AND data_aula BETWEEN :from AND :to"
            );
            $stmt->execute([':from' => $from, ':to' => $to]);
            $rows = array_merge($rows, $stmt->fetchAll(\PDO::FETCH_OBJ));
        }

        return $rows;
    }


    /**
     * Todos os registros do período (aulas da disciplina e diário do dia do titular), com o plano de origem
     *
     * @param int[] $disciplineClassIds
     * @param int[] $homeroomClassIds
     */
    public function lessonRecords(array $disciplineClassIds, array $homeroomClassIds, $from, $to)
    {
        $rows = [];

        if ($disciplineClassIds) {
            $ids = implode(',', array_map('intval', $disciplineClassIds));
            $stmt = $this->db->prepare(
                "SELECT TO_CHAR(aula.data_aula, 'YYYY-MM-DD') AS date, " . self::LABEL . " AS class_label, disciplina.nome_disciplina AS discipline,
                        aula.observacao AS text, aula.habilidade_bncc_codigo AS bncc, aula.motivo_troca AS swap,
                        (SELECT p.titulo FROM plano_aula p WHERE p.fk_id_aula = aula.id_aula ORDER BY p.id_plano LIMIT 1) AS plan_title,
                        TO_CHAR(aula.criado_em, 'DD/MM HH24:MI') AS created_at
                 FROM aula
                 INNER JOIN turma_disciplina td ON (aula.fk_id_turma_disciplina = td.id_turma_disciplina)
                 INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
                 INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
                 INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
                 INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
                 WHERE aula.fk_id_turma_disciplina IN ($ids) AND aula.data_aula BETWEEN :from AND :to
                 ORDER BY aula.data_aula, serie.sigla, cedula_turma.cedula"
            );
            $stmt->execute([':from' => $from, ':to' => $to]);
            $rows = $stmt->fetchAll(\PDO::FETCH_OBJ);
        }

        if ($homeroomClassIds) {
            $ids = implode(',', array_map('intval', $homeroomClassIds));
            $stmt = $this->db->prepare(
                "SELECT TO_CHAR(dd.data_aula, 'YYYY-MM-DD') AS date, " . self::LABEL . " AS class_label, 'Diário do dia' AS discipline,
                        dd.texto AS text, array_to_string(dd.habilidades_bncc, ', ') AS bncc, NULL AS swap, NULL AS plan_title,
                        TO_CHAR(dd.criado_em, 'DD/MM HH24:MI') AS created_at
                 FROM diario_dia dd
                 INNER JOIN turma ON (dd.fk_id_turma = turma.id_turma)
                 INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
                 INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
                 WHERE dd.fk_id_turma IN ($ids) AND dd.data_aula BETWEEN :from AND :to"
            );
            $stmt->execute([':from' => $from, ':to' => $to]);
            $rows = array_merge($rows, $stmt->fetchAll(\PDO::FETCH_OBJ));
        }

        usort($rows, function ($a, $b) { return strcmp($a->date, $b->date) ?: strcmp($a->class_label, $b->class_label); });

        return $rows;
    }


    /**
     * Totais de revisão do professor (no ano letivo ativo)
     */
    public function counts($teacherId)
    {
        $stmt = $this->db->prepare(
            "SELECT p.revisao, COUNT(*) FROM plano_aula p
             INNER JOIN turma_disciplina td ON (p.fk_id_turma_disciplina = td.id_turma_disciplina)
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN periodo_letivo pl ON (turma.fk_id_periodo_letivo = pl.id_ano_letivo)
             WHERE p.fk_id_professor = :teacher AND pl.fk_id_situacao_periodo_letivo = 1
             GROUP BY p.revisao"
        );
        $stmt->execute([':teacher' => (int) $teacherId]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_KEY_PAIR)) + ['aguardando' => 0, 'aprovado' => 0, 'pendencia' => 0];
    }


    /**
     * Planos aguardando revisão no período letivo ativo, agrupados por professor (mais antigos primeiro).
     *
     * @return object[] id, name, waiting, oldest (Y-m-d), oldest_br (DD/MM/YYYY)
     */
    public function waitingByTeacher(): array
    {
        return $this->db->query(
            "SELECT prof.id_professor AS id, prof.nome_professor AS name,
                    COUNT(p.id_plano)::int AS waiting,
                    TO_CHAR(MIN(p.data_aula), 'YYYY-MM-DD') AS oldest,
                    TO_CHAR(MIN(p.data_aula), 'DD/MM/YYYY') AS oldest_br
             FROM plano_aula p
             INNER JOIN professor prof ON (p.fk_id_professor = prof.id_professor)
             INNER JOIN turma_disciplina td ON (p.fk_id_turma_disciplina = td.id_turma_disciplina)
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN periodo_letivo pl ON (turma.fk_id_periodo_letivo = pl.id_ano_letivo)
             WHERE p.revisao = 'aguardando' AND pl.fk_id_situacao_periodo_letivo = 1
             GROUP BY prof.id_professor, prof.nome_professor
             ORDER BY MIN(p.data_aula) ASC, COUNT(p.id_plano) DESC, prof.nome_professor ASC"
        )->fetchAll(\PDO::FETCH_OBJ);
    }


    public function find($planId)
    {
        $stmt = $this->db->prepare(
            "SELECT p.id_plano AS id, p.fk_id_professor AS teacher_id, p.fk_id_turma_disciplina AS discipline_class_id,
                    TO_CHAR(p.data_aula, 'YYYY-MM-DD') AS date, p.titulo AS title,
                    " . self::LABEL . " || ' · ' || disciplina.nome_disciplina AS label
             FROM plano_aula p
             INNER JOIN turma_disciplina td ON (p.fk_id_turma_disciplina = td.id_turma_disciplina)
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
             INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
             INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
             WHERE p.id_plano = :id"
        );
        $stmt->execute([':id' => (int) $planId]);

        return $stmt->fetch(\PDO::FETCH_OBJ) ?: null;
    }


    public function review($planId, $status, $note, $adminId)
    {
        return $this->db->prepare(
            "UPDATE plano_aula SET revisao = :status, revisao_nota = :note, revisado_por = :admin, revisado_em = CURRENT_TIMESTAMP
             WHERE id_plano = :id"
        )->execute([':status' => $status, ':note' => $note ?: null, ':admin' => (int) $adminId, ':id' => (int) $planId]);
    }


    /**
     * Coordenação edita o conteúdo do plano (data e turma não mudam: não mexe na sequência do professor)
     */
    public function updateContent($planId, array $f)
    {
        return $this->db->prepare(
            "UPDATE plano_aula SET titulo = :title, habilidade_bncc_codigo = :bnccCode, habilidade_bncc = :bnccSkill, objetivos = :objectives,
                    desenvolvimento = :development, recursos = :resources, avaliacao = :assessment, tarefa = :homework, atualizado_em = CURRENT_TIMESTAMP
             WHERE id_plano = :id"
        )->execute([
            ':title' => $f['title'],
            ':bnccCode' => $f['bnccCode'] ?: null,
            ':bnccSkill' => $f['bnccSkill'] ?: null,
            ':objectives' => $f['objectives'] ?: null,
            ':development' => $f['development'] ?: null,
            ':resources' => $f['resources'] ?: null,
            ':assessment' => $f['assessment'] ?: null,
            ':homework' => $f['homework'] ?: null,
            ':id' => (int) $planId,
        ]);
    }
}
