<?php

namespace App\Models\TeacherStudent;

use MF\Model\Model;

/**
 * Busca de habilidades da BNCC para o diário de aula (lista em App/Data/bncc-habilidades.tsv, ver App/Data/README.md).
 * Filtra pela etapa/série da turma e pelo componente da disciplina; o professor pode buscar por código ou palavra.
 */
class Bncc extends Model
{

    // disciplina → componente (Ensino Fundamental) e áreas/componentes (Ensino Médio, códigos EM13xxx)
    const COMPONENTS = [
        'lingua portuguesa' => ['EF' => ['LP'], 'EM' => ['LP', 'LGG']],
        'matematica' => ['EF' => ['MA'], 'EM' => ['MAT']],
        'historia' => ['EF' => ['HI'], 'EM' => ['CHS']],
        'geografia' => ['EF' => ['GE'], 'EM' => ['CHS']],
        'filosofia' => ['EF' => [], 'EM' => ['CHS']],
        'sociologia' => ['EF' => [], 'EM' => ['CHS']],
        'fisica' => ['EF' => ['CI'], 'EM' => ['CNT']],
        'quimica' => ['EF' => ['CI'], 'EM' => ['CNT']],
        'biologia' => ['EF' => ['CI'], 'EM' => ['CNT']],
        'ciencias' => ['EF' => ['CI'], 'EM' => ['CNT']],
        'artes' => ['EF' => ['AR'], 'EM' => ['LGG']],
        'arte' => ['EF' => ['AR'], 'EM' => ['LGG']],
        'educacao fisica' => ['EF' => ['EF'], 'EM' => ['LGG']],
        'lingua inglesa' => ['EF' => ['LI'], 'EM' => ['LGG']],
        'ensino religioso' => ['EF' => ['ER'], 'EM' => []],
        // sem componente próprio na BNCC do Fundamental; no Médio entram na área de Linguagens
        'lingua espanhola' => ['EF' => [], 'EM' => ['LGG']],
        'espanhol' => ['EF' => [], 'EM' => ['LGG']],
        'redacao' => ['EF' => ['LP'], 'EM' => ['LP']],
        'literatura' => ['EF' => ['LP'], 'EM' => ['LP', 'LGG']],
    ];


    private static function normalize($text)
    {
        $text = mb_strtolower(trim((string) $text));
        return strtr($text, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
    }


    private static function all()
    {
        static $rows = null;
        if ($rows === null) {
            $rows = [];
            foreach (file(__DIR__ . '/../../Data/bncc-habilidades.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                // rtrim: o checkout no Windows pode trazer o arquivo com CRLF
                [$code, $text] = explode("\t", rtrim($line, "\r"), 2) + [1 => ''];
                $rows[] = [$code, $text];
            }
        }
        return $rows;
    }


    /**
     * Componentes da BNCC das disciplinas (nome ou lista de nomes) no segmento da turma. Disciplina sem componente
     * (fora da lista ou sem BNCC no segmento, como Filosofia no Fundamental) = nenhum código.
     *
     * @param string|string[] $disciplines
     */
    public static function components($stage, $disciplines)
    {
        $key = $stage === 'medio' ? 'EM' : 'EF';
        $components = [];
        foreach ((array) $disciplines as $d) $components = array_merge($components, self::COMPONENTS[self::normalize($d)][$key] ?? []);

        return array_values(array_unique($components));
    }


    /**
     * O código vale para a turma e a disciplina? EF06MA01 = 6º ano; EF67LP01 = 6º e 7º; EF15LP01 = 1º ao 5º;
     * EM13… = Ensino Médio (a BNCC do Médio não separa por série)
     */
    private static function fits($code, $stage, $series, array $components)
    {
        if (!$components) return false;

        if ($stage === 'medio') {
            if (strpos($code, 'EM13') !== 0) return false;
            return in_array(preg_replace('/\d+$/', '', substr($code, 4)), $components, true);
        }

        if (strpos($code, 'EF') !== 0) return false;
        $from = (int) $code[2];
        $to = (int) $code[3];
        if ($from === 0) $from = $to;
        if ($series && ($series < $from || $series > $to)) return false;

        return in_array(preg_replace('/\d+$/', '', substr($code, 4)), $components, true);
    }


    /**
     * O código é desta disciplina e desta turma? Uma habilidade por matéria; com uma lista de disciplinas (diário do
     * dia do Fund. 1), basta ser de uma delas.
     *
     * @param string|string[] $discipline
     */
    public function belongs($code, $stage, $series, $discipline)
    {
        return self::fits((string) $code, $stage, (int) $series, self::components($stage, $discipline));
    }


    /**
     * Segmento, série e disciplina de turmas/disciplinas (para conferir o código no servidor)
     *
     * @param int[] $disciplineClassIds
     * @return object[] stage, series_acronym, discipline_name
     */
    public function contexts(array $disciplineClassIds)
    {
        $ids = array_filter(array_map('intval', $disciplineClassIds));
        if (!$ids) return [];

        return $this->db->query(
            "SELECT curso.etapa AS stage, serie.sigla AS series_acronym, disciplina.nome_disciplina AS discipline_name
             FROM turma_disciplina td
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN curso ON (turma.fk_id_curso = curso.id_curso)
             INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
             INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
             WHERE td.id_turma_disciplina IN (" . implode(',', $ids) . ")"
        )->fetchAll(\PDO::FETCH_OBJ);
    }


    /**
     * O código serve para alguma das turmas/disciplinas informadas? (uma aula registrada para várias matérias do
     * Fund. 1 leva um código só, de uma delas)
     *
     * @param object[] $contexts linhas com stage, series_acronym, discipline_name
     */
    public function belongsToAny($code, array $contexts)
    {
        foreach ($contexts as $c) {
            if ($this->belongs($code, $c->stage, (int) $c->series_acronym, $c->discipline_name)) return true;
        }

        return false;
    }


    /**
     * Disciplinas do titular na turma do Fund. 1 (o diário do dia só aceita habilidades delas)
     *
     * @return string[]
     */
    public function homeroomDisciplineNames($classId)
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT disciplina.nome_disciplina
             FROM turma_disciplina td
             INNER JOIN turma ON (td.fk_id_turma = turma.id_turma)
             INNER JOIN disciplina ON (td.fk_id_disciplina = disciplina.id_disciplina)
             WHERE td.fk_id_turma = :class AND td.fk_id_professor = turma.fk_id_professor_titular"
        );
        $stmt->execute([':class' => (int) $classId]);

        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }


    /**
     * @param string $stage      curso.etapa da turma ('iniciais', 'medio'…)
     * @param int    $series     série/ano da turma (Anos Iniciais: 1 a 5)
     * @param string|string[] $discipline nome da disciplina (ou as do titular, no diário do dia)
     * @return array [['code' => …, 'text' => …], …] até $limit
     */
    public function search($query, $stage, $series, $discipline, $limit = 20)
    {
        $components = self::components($stage, $discipline);
        if (!$components) return [];
        $query = self::normalize($query);
        $words = array_filter(preg_split('/\s+/', $query));
        $codeQuery = strtoupper(str_replace(' ', '', $query));

        $result = [];
        foreach (self::all() as [$code, $text]) {
            if (!self::fits($code, $stage, (int) $series, $components)) continue;

            if ($words && strpos($code, $codeQuery) !== 0) {
                $haystack = self::normalize($text);
                foreach ($words as $w) {
                    if (strpos($haystack, $w) === false) continue 2;
                }
            }

            $result[] = ['code' => $code, 'text' => $text];
            if (count($result) >= $limit) break;
        }

        return $result;
    }
}
