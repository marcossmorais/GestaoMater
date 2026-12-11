<?php

namespace App\Models\TeacherStudent;

use MF\Model\Model;

/**
 * Mural da turma (aviso_turma). O professor publica por disciplina; o aluno vê todos os da turma,
 * fixados primeiro (até 3 por turma, garantido em database/13_mural_roteiro.sql) e confirma a leitura.
 */
class ClassBoard extends Model
{

    const MAX_PINNED = 3;

    // tipos de aviso: cor (CSS is-type-*) e ícone nos murais
    const TYPES = [
        'aviso' => ['label' => 'Aviso', 'icon' => 'fa-bullhorn'],
        'prova' => ['label' => 'Avaliação', 'icon' => 'fa-file-alt'],
        'tarefa' => ['label' => 'Tarefa', 'icon' => 'fa-tasks'],
        'material' => ['label' => 'Material', 'icon' => 'fa-book'],
        'evento' => ['label' => 'Evento', 'icon' => 'fa-calendar-day'],
        'urgente' => ['label' => 'Urgente', 'icon' => 'fa-exclamation-circle'],
    ];


    /** Tipos com data (quadradinho de calendário no card): avaliação e evento */
    const WITH_DATE = ['prova', 'evento'];

    const WEEKDAYS = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];
    const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];


    /**
     * Hora da postagem como no feed: "Hoje às 17:13", "Ontem às 08:02", "09/09 às 16:00" (ano só se for outro)
     */
    public static function whenSql($column)
    {
        return "CASE WHEN $column::date = CURRENT_DATE THEN 'Hoje às ' || TO_CHAR($column, 'HH24:MI')
                     WHEN $column::date = CURRENT_DATE - 1 THEN 'Ontem às ' || TO_CHAR($column, 'HH24:MI')
                     WHEN EXTRACT(YEAR FROM $column) = EXTRACT(YEAR FROM CURRENT_DATE) THEN TO_CHAR($column, 'DD/MM') || ' às ' || TO_CHAR($column, 'HH24:MI')
                     ELSE TO_CHAR($column, 'DD/MM/YYYY') || ' às ' || TO_CHAR($column, 'HH24:MI') END";
    }


    /**
     * Data da avaliação/evento para o quadradinho: ['weekday' => 'TER', 'day' => 9, 'month' => 'SET', 'long' => 'Terça-feira, 9 de setembro']
     */
    public static function eventDate($ymd)
    {
        $date = is_string($ymd) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd) : false;
        if (!$date) return null;

        $weekday = self::WEEKDAYS[(int) $date->format('w')];
        $month = self::MONTHS[(int) $date->format('n') - 1];
        $long = $weekday . ', ' . (int) $date->format('j') . ' de ' . $month . ($date->format('Y') !== date('Y') ? ' de ' . $date->format('Y') : '');

        return [
            'weekday' => mb_strtoupper(mb_substr($weekday, 0, 3)),
            'day' => (int) $date->format('j'),
            'month' => mb_strtoupper(mb_substr($month, 0, 3)),
            'long' => $long,
        ];
    }


    /**
     * Data enviada pelo formulário (Y-m-d) só para avaliação/evento; o resto fica sem data
     */
    public static function validEventDate($type, $value)
    {
        if (!in_array($type, self::WITH_DATE, true) || !is_string($value) || $value === '') return null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : false;
    }


    /**
     * Feed do mural do professor: avisos de várias turmas, do mais novo para o mais antigo (fixados não sobem aqui;
     * o feed é cronológico e o selo "Fixado" aparece no post)
     *
     * @param int[] $classIds turmas que o professor vê (já conferidas por quem chama)
     */
    public function forClasses(array $classIds, $limit = 80)
    {

        $ids = array_values(array_unique(array_filter(array_map('intval', $classIds))));
        if (!$ids) return [];

        $stmt = $this->db->prepare(
            "SELECT
                aviso_turma.id_aviso_turma AS id,
                aviso_turma.aviso AS text,
                aviso_turma.fixado AS pinned,
                aviso_turma.tipo AS type,
                aviso_turma.fk_id_turma_disciplina AS discipline_class_id,
                turma_disciplina.fk_id_turma AS class_id,
                serie.sigla || ' ' || cedula_turma.cedula AS class_label,
                TO_CHAR(aviso_turma.data_postagem, 'DD/MM/YYYY HH24:MI') AS posted_at,
                " . self::whenSql('aviso_turma.data_postagem') . " AS posted_when,
                TO_CHAR(aviso_turma.data_evento, 'YYYY-MM-DD') AS event_date,
                disciplina.nome_disciplina AS discipline,
                COALESCE(autor.nome_professor, titular.nome_professor) AS teacher,
                COALESCE(autor.foto_perfil_professor, titular.foto_perfil_professor) AS teacher_photo,
                (SELECT COUNT(*) FROM aviso_leitura WHERE fk_id_aviso_turma = aviso_turma.id_aviso_turma) AS read_total
            FROM aviso_turma
            INNER JOIN turma_disciplina ON (aviso_turma.fk_id_turma_disciplina = turma_disciplina.id_turma_disciplina)
            INNER JOIN turma ON (turma_disciplina.fk_id_turma = turma.id_turma)
            INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
            INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
            INNER JOIN disciplina ON (turma_disciplina.fk_id_disciplina = disciplina.id_disciplina)
            INNER JOIN professor titular ON (turma_disciplina.fk_id_professor = titular.id_professor)
            LEFT JOIN professor autor ON (aviso_turma.fk_id_professor = autor.id_professor)
            WHERE turma_disciplina.fk_id_turma IN (" . implode(',', $ids) . ")
            ORDER BY aviso_turma.data_postagem DESC, aviso_turma.id_aviso_turma DESC
            LIMIT :limit"
        );

        $stmt->bindValue(':limit', (int) $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    /**
     * Avisos da turma, fixados primeiro. Com $enrollmentId, indica se o aluno já leu.
     */
    public function forClass($classId, $enrollmentId = null)
    {

        $stmt = $this->db->prepare(
            "SELECT
                aviso_turma.id_aviso_turma AS id,
                aviso_turma.aviso AS text,
                aviso_turma.fixado AS pinned,
                aviso_turma.tipo AS type,
                aviso_turma.fk_id_turma_disciplina AS discipline_class_id,
                TO_CHAR(aviso_turma.data_postagem, 'DD/MM/YYYY HH24:MI') AS posted_at,
                " . self::whenSql('aviso_turma.data_postagem') . " AS posted_when,
                TO_CHAR(aviso_turma.data_evento, 'YYYY-MM-DD') AS event_date,
                disciplina.nome_disciplina AS discipline,
                COALESCE(autor.nome_professor, titular.nome_professor) AS teacher,
                COALESCE(autor.foto_perfil_professor, titular.foto_perfil_professor) AS teacher_photo,
                (SELECT COUNT(*) FROM aviso_leitura WHERE fk_id_aviso_turma = aviso_turma.id_aviso_turma) AS read_total,
                EXISTS (
                    SELECT 1 FROM aviso_leitura
                    WHERE fk_id_aviso_turma = aviso_turma.id_aviso_turma AND fk_id_matricula = :enrollment
                ) AS read_by_me

            FROM aviso_turma

            INNER JOIN turma_disciplina ON (aviso_turma.fk_id_turma_disciplina = turma_disciplina.id_turma_disciplina)
            INNER JOIN disciplina ON (turma_disciplina.fk_id_disciplina = disciplina.id_disciplina)
            INNER JOIN professor titular ON (turma_disciplina.fk_id_professor = titular.id_professor)
            LEFT JOIN professor autor ON (aviso_turma.fk_id_professor = autor.id_professor)

            WHERE turma_disciplina.fk_id_turma = :classId

            ORDER BY aviso_turma.fixado DESC, aviso_turma.data_postagem DESC, aviso_turma.id_aviso_turma DESC
            LIMIT 50"
        );

        $stmt->bindValue(':classId', (int) $classId, \PDO::PARAM_INT);
        $stmt->bindValue(':enrollment', (int) $enrollmentId, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    public function find($id)
    {

        $stmt = $this->db->prepare(
            "SELECT aviso_turma.id_aviso_turma AS id, aviso_turma.fk_id_turma_disciplina AS discipline_class_id,
                    aviso_turma.fixado AS pinned, turma_disciplina.fk_id_turma AS class_id
             FROM aviso_turma
             INNER JOIN turma_disciplina ON (aviso_turma.fk_id_turma_disciplina = turma_disciplina.id_turma_disciplina)
             WHERE aviso_turma.id_aviso_turma = :id"
        );

        $stmt->execute([':id' => (int) $id]);

        return $stmt->fetch(\PDO::FETCH_OBJ) ?: null;
    }


    /**
     * @return int id do aviso
     */
    public function post($disciplineClassId, $teacherId, $text, $pinned, $type = 'aviso', $eventDate = null)
    {

        $stmt = $this->db->prepare(
            "INSERT INTO aviso_turma (aviso, fk_id_turma_disciplina, fk_id_professor, fixado, tipo, data_evento)
             VALUES (:text, :disciplineClass, :teacher, :pinned, :type, :eventDate)
             RETURNING id_aviso_turma"
        );

        $stmt->bindValue(':text', $text);
        $stmt->bindValue(':disciplineClass', (int) $disciplineClassId, \PDO::PARAM_INT);
        $stmt->bindValue(':teacher', (int) $teacherId, \PDO::PARAM_INT);
        $stmt->bindValue(':pinned', (bool) $pinned, \PDO::PARAM_BOOL);
        $stmt->bindValue(':type', $type);
        $stmt->bindValue(':eventDate', $eventDate ?: null, $eventDate ? \PDO::PARAM_STR : \PDO::PARAM_NULL);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }


    public function setPinned($id, $pinned)
    {

        $stmt = $this->db->prepare("UPDATE aviso_turma SET fixado = :pinned WHERE id_aviso_turma = :id");
        $stmt->bindValue(':pinned', (bool) $pinned, \PDO::PARAM_BOOL);
        $stmt->bindValue(':id', (int) $id, \PDO::PARAM_INT);

        return $stmt->execute();
    }


    public function delete($id)
    {

        $stmt = $this->db->prepare("DELETE FROM aviso_turma WHERE id_aviso_turma = :id");

        return $stmt->execute([':id' => (int) $id]);
    }


    /**
     * Confirma a leitura do aviso pelo aluno. Só vale para avisos da turma dele.
     *
     * @return bool
     */
    public function markRead($id, $enrollmentId, $classId)
    {

        $stmt = $this->db->prepare(
            "INSERT INTO aviso_leitura (fk_id_aviso_turma, fk_id_matricula)
             SELECT aviso_turma.id_aviso_turma, :enrollment
             FROM aviso_turma
             INNER JOIN turma_disciplina ON (aviso_turma.fk_id_turma_disciplina = turma_disciplina.id_turma_disciplina)
             WHERE aviso_turma.id_aviso_turma = :id AND turma_disciplina.fk_id_turma = :classId
             ON CONFLICT DO NOTHING
             RETURNING 1"
        );

        $stmt->execute([':id' => (int) $id, ':enrollment' => (int) $enrollmentId, ':classId' => (int) $classId]);

        return $stmt->fetchColumn() !== false || $this->belongsToClass($id, $classId);
    }


    private function belongsToClass($id, $classId)
    {

        $stmt = $this->db->prepare(
            "SELECT 1 FROM aviso_turma
             INNER JOIN turma_disciplina ON (aviso_turma.fk_id_turma_disciplina = turma_disciplina.id_turma_disciplina)
             WHERE aviso_turma.id_aviso_turma = :id AND turma_disciplina.fk_id_turma = :classId"
        );

        $stmt->execute([':id' => (int) $id, ':classId' => (int) $classId]);

        return (bool) $stmt->fetchColumn();
    }
}
