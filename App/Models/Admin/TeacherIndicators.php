<?php

namespace App\Models\Admin;

use MF\Model\Model;
use MF\Model\Container;
use App\Tools\PlanSequence as Rule;
use App\Tools\TeacherIndicators as Indicators;

/**
 * Indicadores dos professores no ano letivo ativo (chamadas, planejamento, registro e notas), por turma/disciplina
 * e somados. Regras em App\Tools\TeacherIndicators; a sequência vem de TeacherStudent\PlanSequence.
 */
class TeacherIndicators extends Model
{

    const LABEL = "serie.sigla || ' ' || cedula_turma.cedula";


    /**
     * @param int[] $teacherIds vazio = todos
     * @param int[] $classIds vazio = todas as turmas; com filtro, só as disciplinas dessas turmas entram na conta
     * @return array id => [id, name, units => [...], exams => [...], total => [...]] em ordem de nome
     */
    public function forTeachers(array $teacherIds = [], $today = null, array $classIds = [])
    {
        $today = $today ?: date('Y-m-d');

        $where = 'pl.fk_id_situacao_periodo_letivo = 1';
        if ($teacherIds) $where .= ' AND td.fk_id_professor IN (' . implode(',', array_map('intval', $teacherIds)) . ')';
        if ($classIds) $where .= ' AND td.fk_id_turma IN (' . implode(',', array_map('intval', $classIds)) . ')';

        $rows = $this->db->query(
            "SELECT td.id_turma_disciplina AS dc, td.fk_id_turma AS class_id, td.fk_id_professor AS teacher_id,
                    professor.nome_professor AS teacher, professor.foto_perfil_professor AS teacher_photo,
                    COALESCE(professor.email_professor, '') AS teacher_email,
                    " . self::LABEL . " AS class_label, disciplina.nome_disciplina AS discipline,
                    curso.etapa AS stage,
                    (curso.etapa = 'iniciais' AND turma.fk_id_professor_titular = td.fk_id_professor) AS homeroom
             FROM turma_disciplina td
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN periodo_letivo pl ON (turma.fk_id_periodo_letivo = pl.id_ano_letivo)
             INNER JOIN professor ON (td.fk_id_professor = professor.id_professor)
             INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
             INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
             INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
             INNER JOIN curso ON (turma.fk_id_curso = curso.id_curso)
             WHERE $where
             ORDER BY professor.nome_professor, serie.sigla, cedula_turma.cedula, disciplina.nome_disciplina"
        )->fetchAll(\PDO::FETCH_OBJ);

        if (!$rows) return [];

        $exams = $this->exams(array_map(function ($r) { return (int) $r->dc; }, $rows));
        $Sequence = Container::getModel('TeacherStudent\\PlanSequence');

        $teachers = [];
        $seen = [];
        foreach ($rows as $r) {
            $tid = (int) $r->teacher_id;
            if (!isset($teachers[$tid])) {
                $teachers[$tid] = [
                    'id' => $tid,
                    'name' => $r->teacher,
                    'photo' => $r->teacher_photo ?: null,
                    'email' => $r->teacher_email ?: '',
                    'disciplines' => [],
                    'stages' => [],
                    'units' => [],
                    'exams' => [],
                ];
            }

            if ($r->discipline && !in_array($r->discipline, $teachers[$tid]['disciplines'], true)) {
                $teachers[$tid]['disciplines'][] = $r->discipline;
            }
            if ($r->stage && !in_array($r->stage, $teachers[$tid]['stages'], true)) {
                $teachers[$tid]['stages'][] = $r->stage;
            }

            $teachers[$tid]['exams'] = array_merge($teachers[$tid]['exams'], $exams[(int) $r->dc] ?? []);

            $key = $r->homeroom ? 'c' . $r->class_id . '-t' . $tid : 'td' . $r->dc;
            if (isset($seen[$key])) continue;
            $seen[$key] = true;

            $unit = $Sequence->unitFor($r->dc);
            if (!$unit) continue;

            $planned = $Sequence->planned($unit);
            $recorded = $Sequence->recorded($unit);
            $unitExams = [];
            foreach ($unit->dcs as $dc) $unitExams = array_merge($unitExams, $exams[$dc] ?? []);

            $teachers[$tid]['units'][] = [
                'label' => $r->class_label . ' · ' . ($unit->homeroom ? 'dia da turma' : $r->discipline),
                'classId' => (int) $r->class_id,
                'homeroom' => $unit->homeroom,
                'start' => $unit->start,
                'nextPlan' => Rule::firstGap($unit->required, $planned),
                'nextRecord' => Rule::firstGap(array_values(array_filter($unit->required, function ($d) use ($today) { return $d <= $today; })), $recorded),
            ] + Indicators::unit($unit->required, $unit->classDays, $planned, $recorded, $this->called($unit), $today)
              + ['grades' => Indicators::grades($unitExams, $today)];
        }

        foreach ($teachers as &$t) $t['total'] = Indicators::total($t['units'], $t['exams'], $today);
        unset($t);

        return $teachers;
    }


    /**
     * Datas com chamada: diária da turma (titular do Fund. 1) ou da disciplina
     */
    private function called($unit)
    {
        if ($unit->homeroom) {
            $stmt = $this->db->prepare("SELECT TO_CHAR(data_aula, 'YYYY-MM-DD') FROM chamada_diaria WHERE fk_id_turma = :class");
            $stmt->execute([':class' => $unit->class_id]);
        } else {
            $stmt = $this->db->prepare("SELECT DISTINCT TO_CHAR(data_aula, 'YYYY-MM-DD') FROM chamada WHERE fk_id_turma_disciplina = :dc");
            $stmt->execute([':dc' => $unit->dcs[0]]);
        }

        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }


    /**
     * Avaliações regulares por turma/disciplina, com alunos ativos, notas lançadas e o último lançamento
     *
     * @return array dc => [[id, description, unity, date, students, graded, lastPost], ...]
     */
    private function exams(array $dcs)
    {
        $ids = implode(',', array_map('intval', array_unique($dcs)));

        $rows = $this->db->query(
            "SELECT av.id_avaliacao AS id, av.fk_id_turma_disciplina_avaliacao AS dc, av.descricao_avaliacao AS description,
                    av.fk_id_unidade_avaliacao AS unity, TO_CHAR(av.data_realizada, 'YYYY-MM-DD') AS date,
                    (SELECT COUNT(*) FROM matricula m WHERE m.fk_id_turma_matricula = td.fk_id_turma AND m.fk_id_situacao_aluno = 1) AS students,
                    COUNT(n.id_nota) AS graded, TO_CHAR(MAX(n.data_postagem), 'YYYY-MM-DD') AS last_post
             FROM avaliacoes av
             INNER JOIN turma_disciplina td ON (av.fk_id_turma_disciplina_avaliacao = td.id_turma_disciplina)
             LEFT JOIN matricula m2 ON (m2.fk_id_turma_matricula = td.fk_id_turma AND m2.fk_id_situacao_aluno = 1)
             LEFT JOIN nota_avaliacao n ON (n.fk_id_avaliacao = av.id_avaliacao AND n.fk_id_matricula_aluno = m2.id_matricula)
             WHERE NOT av.recuperacao AND av.fk_id_turma_disciplina_avaliacao IN ($ids)
             GROUP BY av.id_avaliacao, td.fk_id_turma
             ORDER BY av.data_realizada"
        )->fetchAll(\PDO::FETCH_OBJ);

        // corrigir a nota muda data_postagem; o primeiro lançamento de cada nota fica na auditoria (INSERT)
        $firstEntry = [];
        if ($rows) {
            $examIds = implode(',', array_map(function ($r) { return (int) $r->id; }, $rows));
            $firstEntry = $this->db->query(
                "SELECT (depois->>'fk_id_avaliacao')::int, TO_CHAR(MAX(criado_em), 'YYYY-MM-DD')
                 FROM auditoria
                 WHERE entidade = 'nota_avaliacao' AND acao = 'INSERT' AND (depois->>'fk_id_avaliacao')::int IN ($examIds)
                 GROUP BY 1"
            )->fetchAll(\PDO::FETCH_KEY_PAIR);
        }

        $byDc = [];
        foreach ($rows as $r) {
            $byDc[(int) $r->dc][] = [
                'id' => (int) $r->id, 'dc' => (int) $r->dc, 'description' => $r->description, 'unity' => (int) $r->unity,
                'date' => $r->date, 'students' => (int) $r->students, 'graded' => (int) $r->graded,
                'lastPost' => $firstEntry[(int) $r->id] ?? $r->last_post,
            ];
        }

        return $byDc;
    }
}
