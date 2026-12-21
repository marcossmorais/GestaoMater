<?php

namespace App\Models\TeacherStudent;

use MF\Model\Model;
use MF\Model\Container;
use App\Tools\SchoolDays;
use App\Tools\PlanSequence as Rule;

/**
 * Planejamento e registro de aula em sequência (database/44_planejamento_sequencial.sql, regra em App\Tools\PlanSequence).
 *
 * Unidade da sequência: a turma/disciplina do especialista; para o titular do Fund. 1, o dia da turma com todas as
 * disciplinas dele (basta um plano no dia). O dia letivo sem aula (dia_sem_aula) conta como planejado e registrado.
 * Com a trava desligada em configuracao, a ordem não é cobrada; registrar ainda exige o plano do dia.
 */
class PlanSequence extends Model
{

    private static $settings = null;

    // por requisição: período e dias classificados de cada turma (o painel dos professores monta muitas unidades da
    // mesma turma; o cronograma não muda no meio da requisição)
    private static $terms = [];
    private static $days = [];


    /**
     * @return array [enabled (bool), from (Y-m-d|null)]
     */
    public function settings()
    {
        if (self::$settings === null) {
            $row = $this->db->query(
                "SELECT planejamento_sequencial AS enabled, TO_CHAR(planejamento_sequencial_desde, 'YYYY-MM-DD') AS since FROM configuracao ORDER BY id_configuracao LIMIT 1"
            )->fetch(\PDO::FETCH_OBJ);
            self::$settings = [$row ? (bool) $row->enabled : false, $row ? $row->since : null];
        }

        return self::$settings;
    }


    public function enabled()
    {
        return $this->settings()[0];
    }


    /**
     * Unidade da turma/disciplina (quem é o dono é o professor do vínculo, não quem pergunta)
     */
    public function unitFor($disciplineClassId)
    {
        $stmt = $this->db->prepare(
            "SELECT td.id_turma_disciplina AS dc, td.fk_id_turma AS class_id, td.fk_id_professor AS teacher_id,
                    (curso.etapa = 'iniciais' AND turma.fk_id_professor_titular = td.fk_id_professor) AS homeroom
             FROM turma_disciplina td
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN curso ON (turma.fk_id_curso = curso.id_curso)
             WHERE td.id_turma_disciplina = :dc"
        );
        $stmt->execute([':dc' => (int) $disciplineClassId]);
        $row = $stmt->fetch(\PDO::FETCH_OBJ);

        if (!$row) return null;

        return $row->homeroom ? $this->homeroomUnit($row->class_id, $row->teacher_id) : $this->build($row->class_id, [(int) $row->dc], false);
    }


    /**
     * Unidade do titular da turma do Fund. 1 (diário do dia)
     */
    public function unitForClass($classId)
    {
        $stmt = $this->db->prepare("SELECT fk_id_professor_titular FROM turma WHERE id_turma = :class");
        $stmt->execute([':class' => (int) $classId]);
        $teacherId = (int) $stmt->fetchColumn();

        return $teacherId ? $this->homeroomUnit($classId, $teacherId) : null;
    }


    private function homeroomUnit($classId, $teacherId)
    {
        $stmt = $this->db->prepare("SELECT id_turma_disciplina FROM turma_disciplina WHERE fk_id_turma = :class AND fk_id_professor = :teacher ORDER BY id_turma_disciplina");
        $stmt->execute([':class' => (int) $classId, ':teacher' => (int) $teacherId]);
        $dcs = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));

        return $dcs ? $this->build($classId, $dcs, true) : null;
    }


    private function build($classId, array $dcs, $homeroom)
    {
        $ids = implode(',', $dcs);

        $classKey = (int) $classId;
        if (!array_key_exists($classKey, self::$terms)) {
            $stmt = $this->db->prepare(
                "SELECT TO_CHAR(pl.data_inicio, 'YYYY-MM-DD') AS start, TO_CHAR(pl.data_fim, 'YYYY-MM-DD') AS finish
                 FROM turma INNER JOIN periodo_letivo pl ON (pl.id_ano_letivo = turma.fk_id_periodo_letivo)
                 WHERE turma.id_turma = :class"
            );
            $stmt->execute([':class' => $classKey]);
            self::$terms[$classKey] = $stmt->fetch(\PDO::FETCH_OBJ) ?: null;
        }
        $term = self::$terms[$classKey];
        if (!$term) return null;

        $assigned = $this->db->query("SELECT TO_CHAR(MIN(atribuida_em), 'YYYY-MM-DD') FROM turma_disciplina WHERE id_turma_disciplina IN ($ids)")->fetchColumn();
        $since = $this->settings()[1];
        $start = max(array_filter([$term->start, $since, $assigned]));

        $weekdays = $this->db->query("SELECT DISTINCT dia_semana - 1 FROM grade_horario WHERE fk_id_turma_disciplina IN ($ids)")->fetchAll(\PDO::FETCH_COLUMN);

        if (!isset(self::$days[$classKey])) {
            $Calendar = Container::getModel('GeneralManagement\\SchoolCalendar');
            self::$days[$classKey] = SchoolDays::classify($Calendar->between($term->start, $term->finish, $classKey), [[$term->start, $term->finish]], $term->start, $term->finish, $classKey);
        }
        $days = self::$days[$classKey];

        $weekdays = array_map('intval', $weekdays);

        return (object) [
            'class_id' => (int) $classId,
            'dcs' => $dcs,
            'homeroom' => (bool) $homeroom,
            'start' => $start,
            'finish' => $term->finish,
            'required' => Rule::requiredDays($days, $weekdays, $start, $term->finish),
            // dias com aula desde o início do ano (ou da atribuição), sem a data da trava: base das chamadas
            'classDays' => Rule::requiredDays($days, $weekdays, max(array_filter([$term->start, $assigned])), $term->finish),
        ];
    }


    private function noClassFilter($unit)
    {
        return $unit->homeroom ? 'fk_id_turma_disciplina IS NULL' : 'fk_id_turma_disciplina = ' . (int) $unit->dcs[0];
    }


    private function noClassDates($unit, $excludeId = 0)
    {
        $stmt = $this->db->prepare(
            "SELECT TO_CHAR(data_aula, 'YYYY-MM-DD') FROM dia_sem_aula
             WHERE fk_id_turma = :class AND " . $this->noClassFilter($unit) . " AND id_dia_sem_aula <> :exclude"
        );
        $stmt->execute([':class' => $unit->class_id, ':exclude' => (int) $excludeId]);

        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }


    /**
     * Datas planejadas (planos de qualquer disciplina da unidade + dias sem aula)
     */
    public function planned($unit, $excludePlanId = 0, $excludeNoClassId = 0)
    {
        $ids = implode(',', $unit->dcs);
        $stmt = $this->db->prepare("SELECT DISTINCT TO_CHAR(data_aula, 'YYYY-MM-DD') FROM plano_aula WHERE fk_id_turma_disciplina IN ($ids) AND id_plano <> :exclude");
        $stmt->execute([':exclude' => (int) $excludePlanId]);

        return array_values(array_unique(array_merge($stmt->fetchAll(\PDO::FETCH_COLUMN), $this->noClassDates($unit, $excludeNoClassId))));
    }


    /**
     * Datas registradas (diário do dia do titular ou aulas da disciplina + dias sem aula)
     */
    public function recorded($unit, $excludeNoClassId = 0)
    {
        if ($unit->homeroom) {
            $stmt = $this->db->prepare("SELECT TO_CHAR(data_aula, 'YYYY-MM-DD') FROM diario_dia WHERE fk_id_turma = :class");
            $stmt->execute([':class' => $unit->class_id]);
        } else {
            $stmt = $this->db->prepare("SELECT DISTINCT TO_CHAR(data_aula, 'YYYY-MM-DD') FROM aula WHERE fk_id_turma_disciplina = :dc");
            $stmt->execute([':dc' => $unit->dcs[0]]);
        }

        return array_values(array_unique(array_merge($stmt->fetchAll(\PDO::FETCH_COLUMN), $this->noClassDates($unit, $excludeNoClassId))));
    }


    /**
     * Planejar (ou marcar sem aula) em $date: null se pode; senão o dia que falta planejar antes
     */
    public function planBlocker($unit, $date, $excludePlanId = 0)
    {
        if (!$unit || !$this->enabled() || $date < $unit->start) return null;

        return Rule::blockerFor($unit->required, $this->planned($unit, $excludePlanId), $date);
    }


    /**
     * Tirar o plano (ou o dia sem aula) de $date abre buraco na sequência?
     */
    public function removeBlocked($unit, $date, $excludePlanId = 0, $excludeNoClassId = 0)
    {
        if (!$unit || !$this->enabled() || $date < $unit->start) return false;

        return Rule::opensGap($unit->required, $this->planned($unit, $excludePlanId, $excludeNoClassId), $date);
    }


    /**
     * Desfazer o dia sem aula $noClassId em $date deixa buraco nos registros? (o dia sem aula conta como registrado)
     */
    public function removeBreaksRecords($unit, $date, $noClassId)
    {
        if (!$unit || !$this->enabled() || $date < $unit->start) return false;

        return Rule::opensGap($unit->required, $this->recorded($unit, $noClassId), $date);
    }


    /**
     * Registrar a aula de $date: null se pode; senão ['error' => código, 'pending' => data].
     * Aula sem plano nunca é registrada (decisão do colégio), com a trava ligada ou não; a trava só cuida da ordem.
     * Antes do início da sequência (implantação ou atribuição) o registro é livre.
     */
    public function recordBlocker($unit, $date)
    {
        if (!$unit || $date < $unit->start) return null;

        if (!in_array($date, $this->planned($unit), true)) return ['error' => 'sem-planejamento', 'pending' => $date];
        if (!$this->enabled()) return null;

        $gap = Rule::blockerFor($unit->required, $this->recorded($unit), $date);

        return $gap ? ['error' => 'registro-fora-de-ordem', 'pending' => $gap] : null;
    }


    /**
     * Dias exigidos até $until que ainda não têm registro, em ordem cronológica
     *
     * @return string[] datas (Y-m-d)
     */
    public function pendingRecordDates($unit, $until)
    {
        if (!$unit) return [];

        $recorded = array_flip($this->recorded($unit));

        return array_values(array_filter($unit->required, function ($d) use ($until, $recorded) {
            return $d <= $until && !isset($recorded[$d]);
        }));
    }


    /**
     * Próximo dia a planejar e primeiro dia (até hoje) sem registro
     */
    public function status($unit, $today)
    {
        $past = array_values(array_filter($unit->required, function ($d) use ($today) { return $d <= $today; }));

        return [
            'start' => $unit->start,
            'nextPlan' => Rule::firstGap($unit->required, $this->planned($unit)),
            'nextRecord' => Rule::firstGap($past, $this->recorded($unit)),
        ];
    }


    // ---------- Dia sem aula

    public function noClassBetween(array $classIds, $from, $to)
    {
        if (!$classIds) return [];
        $ids = implode(',', array_map('intval', $classIds));

        $stmt = $this->db->prepare(
            "SELECT id_dia_sem_aula AS id, fk_id_turma AS class_id, fk_id_turma_disciplina AS dc, TO_CHAR(data_aula, 'YYYY-MM-DD') AS date, motivo AS reason
             FROM dia_sem_aula WHERE fk_id_turma IN ($ids) AND data_aula BETWEEN :from AND :to ORDER BY data_aula"
        );
        $stmt->execute([':from' => $from, ':to' => $to]);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    public function findNoClass($id)
    {
        $stmt = $this->db->prepare(
            "SELECT id_dia_sem_aula AS id, fk_id_turma AS class_id, fk_id_turma_disciplina AS dc, TO_CHAR(data_aula, 'YYYY-MM-DD') AS date
             FROM dia_sem_aula WHERE id_dia_sem_aula = :id"
        );
        $stmt->execute([':id' => (int) $id]);

        return $stmt->fetch(\PDO::FETCH_OBJ) ?: null;
    }


    public function addNoClass($unit, $teacherId, $date, $reason)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO dia_sem_aula (fk_id_turma, fk_id_turma_disciplina, fk_id_professor, data_aula, motivo)
             VALUES (:class, :dc, :teacher, :date, :reason) RETURNING id_dia_sem_aula"
        );
        $stmt->execute([
            ':class' => $unit->class_id,
            ':dc' => $unit->homeroom ? null : $unit->dcs[0],
            ':teacher' => (int) $teacherId,
            ':date' => $date,
            ':reason' => $reason,
        ]);

        return (int) $stmt->fetchColumn();
    }


    public function deleteNoClass($id)
    {
        return $this->db->prepare("DELETE FROM dia_sem_aula WHERE id_dia_sem_aula = :id")->execute([':id' => (int) $id]);
    }


    /**
     * O dia já tem plano ou aula registrada? (não dá para marcar sem aula)
     */
    public function dayUsed($unit, $date)
    {
        $ids = implode(',', $unit->dcs);
        $stmt = $this->db->prepare(
            "SELECT EXISTS (SELECT 1 FROM plano_aula WHERE fk_id_turma_disciplina IN ($ids) AND data_aula = :date)
                 OR EXISTS (SELECT 1 FROM aula WHERE fk_id_turma_disciplina IN ($ids) AND data_aula = :date)
                 OR (CAST(:homeroom AS boolean) AND EXISTS (SELECT 1 FROM diario_dia WHERE fk_id_turma = :class AND data_aula = :date))"
        );
        $stmt->execute([':date' => $date, ':homeroom' => $unit->homeroom ? 'true' : 'false', ':class' => $unit->class_id]);

        return (bool) $stmt->fetchColumn();
    }
}
