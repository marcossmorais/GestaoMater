<?php

namespace App\Models\TeacherStudent;

use MF\Model\Model;

/**
 * Frases prontas do registro de aula (database/47_frases_prontas.sql, etapa 8): as da escola (coordenação) e as de cada
 * professor. A ordem e o filtro por disciplina ficam em App/Tools/PhraseText.php.
 */
class Phrase extends Model
{

    /**
     * Frases ativas que o professor pode usar: as da escola e as dele
     *
     * @return array [['id', 'text', 'disciplineId', 'own', 'uses'], …]
     */
    public function forTeacher($teacherId)
    {
        $stmt = $this->db->prepare(
            "SELECT id_frase, texto, fk_id_disciplina, fk_id_professor IS NOT NULL AS own, usos
             FROM frase_pronta
             WHERE ativa AND (fk_id_professor IS NULL OR fk_id_professor = :teacher)"
        );
        $stmt->execute([':teacher' => (int) $teacherId]);

        return array_map(function ($r) {
            return [
                'id' => (int) $r->id_frase, 'text' => $r->texto,
                'disciplineId' => $r->fk_id_disciplina === null ? null : (int) $r->fk_id_disciplina,
                'own' => (bool) $r->own, 'uses' => (int) $r->usos,
            ];
        }, $stmt->fetchAll(\PDO::FETCH_OBJ));
    }


    /**
     * Nova frase do professor (ou da escola, com $teacherId null). Repetida para o mesmo dono e disciplina: devolve null.
     */
    public function create($text, $disciplineId = null, $teacherId = null, $adminId = null)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO frase_pronta (texto, fk_id_disciplina, fk_id_professor, fk_id_administrador)
             VALUES (:text, :discipline, :teacher, :admin)
             ON CONFLICT DO NOTHING
             RETURNING id_frase"
        );
        $stmt->execute([
            ':text' => $text, ':discipline' => $disciplineId ?: null,
            ':teacher' => $teacherId ?: null, ':admin' => $adminId ?: null,
        ]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }


    /** Apaga uma frase do próprio professor */
    public function deleteOwn($id, $teacherId)
    {
        $stmt = $this->db->prepare("DELETE FROM frase_pronta WHERE id_frase = :id AND fk_id_professor = :teacher");
        $stmt->execute([':id' => (int) $id, ':teacher' => (int) $teacherId]);

        return $stmt->rowCount() > 0;
    }


    /** Conta um uso (da escola ou do próprio professor), para as mais usadas aparecerem primeiro */
    public function used($id, $teacherId)
    {
        $stmt = $this->db->prepare(
            "UPDATE frase_pronta SET usos = usos + 1
             WHERE id_frase = :id AND ativa AND (fk_id_professor IS NULL OR fk_id_professor = :teacher)"
        );
        $stmt->execute([':id' => (int) $id, ':teacher' => (int) $teacherId]);

        return $stmt->rowCount() > 0;
    }


    /**
     * Disciplinas do titular na turma (Fund. 1): as do diário do dia quando o dia não tem plano
     *
     * @return int[]
     */
    public function homeroomDisciplines($classId)
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT td.fk_id_disciplina
             FROM turma_disciplina td INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             WHERE td.fk_id_turma = :class AND td.fk_id_professor = turma.fk_id_professor_titular"
        );
        $stmt->execute([':class' => (int) $classId]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }


    // ------------------------------------------------------------------ coordenação

    /** Frases da escola (ativas e inativas), com a disciplina */
    public function school()
    {
        return $this->db->query(
            "SELECT f.id_frase AS id, f.texto AS text, f.ativa AS active, f.usos AS uses, f.fk_id_disciplina AS discipline_id,
                    disciplina.nome_disciplina AS discipline
             FROM frase_pronta f LEFT JOIN disciplina ON (f.fk_id_disciplina = disciplina.id_disciplina)
             WHERE f.fk_id_professor IS NULL
             ORDER BY f.ativa DESC, disciplina.nome_disciplina NULLS FIRST, f.texto"
        )->fetchAll(\PDO::FETCH_OBJ);
    }


    /** Quantas frases os professores criaram para si (só o número, para a coordenação) */
    public function personalCount()
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM frase_pronta WHERE fk_id_professor IS NOT NULL")->fetchColumn();
    }


    public function disciplines()
    {
        return $this->db->query(
            "SELECT id_disciplina AS id, nome_disciplina AS name FROM disciplina ORDER BY nome_disciplina"
        )->fetchAll(\PDO::FETCH_OBJ);
    }


    public function disciplineExists($id)
    {
        $stmt = $this->db->prepare("SELECT 1 FROM disciplina WHERE id_disciplina = :id");
        $stmt->execute([':id' => (int) $id]);

        return (bool) $stmt->fetchColumn();
    }


    public function setSchoolActive($id, $active)
    {
        $stmt = $this->db->prepare("UPDATE frase_pronta SET ativa = :active WHERE id_frase = :id AND fk_id_professor IS NULL");
        $stmt->bindValue(':active', (bool) $active, \PDO::PARAM_BOOL);
        $stmt->bindValue(':id', (int) $id, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }
}
