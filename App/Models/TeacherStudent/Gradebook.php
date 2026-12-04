<?php

namespace App\Models\TeacherStudent;

use MF\Model\Model;
use App\Tools\GradeSimulator;

/**
 * Avaliações, roteiro de avaliações e lançamento de notas do portal do docente.
 *
 * Regra do MATER: 4 bimestres, avaliações de 0 a 10, nota do bimestre = média; abaixo de 7 tem recuperação,
 * que substitui a nota do bimestre (ver App/Tools/GradeSimulator.php). Quantas avaliações por bimestre:
 * 3 na regra geral; no Fund. 1 depende da disciplina (avaliacoes_disciplina_etapa, função avaliacoes_exigidas).
 * A tabela legada chama o bimestre de "unidade". Notas antigas com outro valor máximo são normalizadas para 0 a 10.
 */
class Gradebook extends Model
{

    const MAX_GRADE = 10;

    // o que pode valer ponto em uma avaliação; o professor marca um ou mais
    const EXAM_TYPES = [
        'prova' => 'Avaliação escrita',
        'teste' => 'Teste ou simulado',
        'atividade' => 'Atividade em sala',
        'tarefa' => 'Lista ou tarefa',
        'trabalho' => 'Trabalho escrito',
        'apresentacao' => 'Trabalho apresentado',
        'projeto' => 'Projeto',
        'pesquisa' => 'Pesquisa',
        'redacao' => 'Redação',
        'pratica' => 'Prática ou laboratório',
        'participacao' => 'Participação',
        'outro' => 'Outro',
    ];

    // instrumentos avaliativos do Fund. 1 (lista consolidada da escola); códigos próprios para não confundir com os de cima
    const EXAM_TYPES_INICIAIS = [
        'prova_escrita' => 'Avaliação escrita',
        'oral' => 'Avaliação oral',
        'trabalho_pesquisa' => 'Trabalho de pesquisa',
        'seminario' => 'Seminário',
        'simulado' => 'Simulado',
        'projeto_pedagogico' => 'Projeto pedagógico',
        'producao_textual' => 'Produção textual',
        'lista_exercicios' => 'Lista de exercícios',
        'atividade_pratica' => 'Atividade prática',
        'relatorio' => 'Relatório',
        'portfolio' => 'Portfólio',
        'debate' => 'Debate',
        'estudo_caso' => 'Estudo de caso',
        'audiovisual' => 'Produção audiovisual',
        'mapa_conceitual' => 'Mapa conceitual',
        'autoavaliacao' => 'Autoavaliação',
        'atividade_sala' => 'Atividade avaliativa em sala',
    ];


    /**
     * Instrumentos que o professor pode marcar, conforme a etapa da turma
     */
    public static function examTypesFor($stage)
    {
        return $stage === 'iniciais' ? self::EXAM_TYPES_INICIAIS : self::EXAM_TYPES;
    }


    /**
     * Regra da turma_disciplina: etapa da turma e quantas avaliações por bimestre (função avaliacoes_exigidas)
     *
     * @return array ['stage' => 'iniciais'|'medio'|…, 'perBimester' => int, 'examTypes' => [...]] ou null se não existe
     */
    public function disciplineRule($disciplineClassId)
    {

        $stmt = $this->db->prepare(
            "SELECT curso.etapa AS stage, avaliacoes_exigidas(turma_disciplina.id_turma_disciplina) AS required
             FROM turma_disciplina
             INNER JOIN turma ON (turma_disciplina.fk_id_turma = turma.id_turma)
             INNER JOIN curso ON (turma.fk_id_curso = curso.id_curso)
             WHERE turma_disciplina.id_turma_disciplina = :id"
        );

        $stmt->execute([':id' => (int) $disciplineClassId]);
        $row = $stmt->fetch(\PDO::FETCH_OBJ);

        if (!$row) return null;

        return ['stage' => $row->stage, 'perBimester' => (int) $row->required, 'examTypes' => self::examTypesFor($row->stage)];
    }


    /**
     * Avaliações por bimestre de cada disciplina da turma: [id_turma_disciplina => quantidade]
     */
    public function requiredForClass($classId)
    {

        $stmt = $this->db->prepare(
            "SELECT id_turma_disciplina, avaliacoes_exigidas(id_turma_disciplina) FROM turma_disciplina WHERE fk_id_turma = :classId"
        );

        $stmt->execute([':classId' => (int) $classId]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_KEY_PAIR));
    }


    /**
     * Avaliações de uma turma/disciplina, com quantas notas já foram lançadas
     */
    public function exams($disciplineClassId)
    {

        $stmt = $this->db->prepare(
            "SELECT
                avaliacoes.id_avaliacao AS id,
                avaliacoes.descricao_avaliacao AS description,
                avaliacoes.valor_avaliacao AS value,
                avaliacoes.fk_id_unidade_avaliacao AS unity,
                TO_CHAR(avaliacoes.data_realizada, 'YYYY-MM-DD') AS date,
                avaliacoes.roteiro AS guide,
                avaliacoes.roteiro_assuntos AS guide_topics,
                avaliacoes.roteiro_material AS guide_material,
                avaliacoes.recuperacao AS recovery,
                avaliacoes.recuperacao_final AS final,
                COALESCE((SELECT string_agg(tipo, ',' ORDER BY tipo) FROM avaliacao_tipo WHERE fk_id_avaliacao = avaliacoes.id_avaliacao), '') AS types,
                (SELECT COUNT(*) FROM nota_avaliacao WHERE fk_id_avaliacao = avaliacoes.id_avaliacao) AS graded
            FROM avaliacoes
            WHERE avaliacoes.fk_id_turma_disciplina_avaliacao = :disciplineClass
            ORDER BY avaliacoes.fk_id_unidade_avaliacao, avaliacoes.recuperacao, avaliacoes.recuperacao_final, avaliacoes.data_realizada, avaliacoes.id_avaliacao"
        );

        $stmt->execute([':disciplineClass' => (int) $disciplineClassId]);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    public function exam($examId)
    {

        $stmt = $this->db->prepare(
            "SELECT id_avaliacao AS id, fk_id_turma_disciplina_avaliacao AS discipline_class_id,
                    fk_id_unidade_avaliacao AS unity, valor_avaliacao AS value, descricao_avaliacao AS description,
                    recuperacao AS recovery, recuperacao_final AS final
             FROM avaliacoes WHERE id_avaliacao = :id"
        );

        $stmt->execute([':id' => (int) $examId]);

        return $stmt->fetch(\PDO::FETCH_OBJ) ?: null;
    }


    /**
     * Avaliações do bimestre: quantas regulares, se já existe a recuperação do bimestre e a recuperação final
     *
     * @return array ['regular' => int, 'recovery' => bool, 'final' => bool]
     */
    public function examCount($disciplineClassId, $unity)
    {

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FILTER (WHERE NOT recuperacao AND fk_id_unidade_avaliacao = :unity) AS regular,
                    COALESCE(BOOL_OR(recuperacao AND NOT recuperacao_final AND fk_id_unidade_avaliacao = :unity), false) AS recovery,
                    COALESCE(BOOL_OR(recuperacao_final), false) AS final
             FROM avaliacoes
             WHERE fk_id_turma_disciplina_avaliacao = :disciplineClass"
        );

        $stmt->execute([':disciplineClass' => (int) $disciplineClassId, ':unity' => (int) $unity]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return ['regular' => (int) $row['regular'], 'recovery' => (bool) $row['recovery'], 'final' => (bool) $row['final']];
    }


    /**
     * Apaga a avaliação e as notas dela (lançamento errado). As regulares que sobram no bimestre são renumeradas
     * pela data ("1ª avaliação", "2ª avaliação"…). A auditoria registra a avaliação e cada nota apagada (triggers).
     *
     * @return int quantas notas foram apagadas junto
     */
    public function deleteExam($examId)
    {

        $exam = $this->exam($examId);
        if (!$exam) return 0;

        $this->db->beginTransaction();

        try {
            $count = $this->db->prepare("SELECT COUNT(*) FROM nota_avaliacao WHERE fk_id_avaliacao = :id");
            $count->execute([':id' => (int) $examId]);
            $grades = (int) $count->fetchColumn();

            $this->db->prepare("DELETE FROM avaliacoes WHERE id_avaliacao = :id")->execute([':id' => (int) $examId]);

            if (!$exam->recovery) {
                $this->db->prepare(
                    "UPDATE avaliacoes a SET descricao_avaliacao = o.ordem || 'ª avaliação'
                     FROM (SELECT id_avaliacao, ROW_NUMBER() OVER (ORDER BY data_realizada, id_avaliacao) AS ordem
                           FROM avaliacoes
                           WHERE fk_id_turma_disciplina_avaliacao = :disciplineClass AND fk_id_unidade_avaliacao = :unity
                             AND NOT recuperacao) o
                     WHERE a.id_avaliacao = o.id_avaliacao AND a.descricao_avaliacao IS DISTINCT FROM o.ordem || 'ª avaliação'"
                )->execute([':disciplineClass' => (int) $exam->discipline_class_id, ':unity' => (int) $exam->unity]);
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }

        return $grades;
    }


    /**
     * Cria uma avaliação de 0 a 10 (regular, recuperação do bimestre ou recuperação final)
     *
     * @param array $guide ['topics' => assuntos (um por linha), 'material' => material/páginas, 'notes' => observações]
     * @return int id da avaliação
     */
    public function createExam($disciplineClassId, $unity, $description, $date, array $guide, $recovery = false, $final = false)
    {

        $stmt = $this->db->prepare(
            "INSERT INTO avaliacoes (descricao_avaliacao, valor_avaliacao, data_realizada, fk_id_unidade_avaliacao, fk_id_turma_disciplina_avaliacao,
                                     roteiro, roteiro_assuntos, roteiro_material, recuperacao, recuperacao_final)
             VALUES (:description, :value, :date, :unity, :disciplineClass, :notes, :topics, :material, :recovery, :final)
             RETURNING id_avaliacao"
        );

        $stmt->bindValue(':description', $description);
        $stmt->bindValue(':value', self::MAX_GRADE);
        $stmt->bindValue(':date', $date);
        $stmt->bindValue(':unity', (int) $unity, \PDO::PARAM_INT);
        $stmt->bindValue(':disciplineClass', (int) $disciplineClassId, \PDO::PARAM_INT);
        foreach (['notes', 'topics', 'material'] as $key) $stmt->bindValue(":$key", ($guide[$key] ?? '') !== '' ? $guide[$key] : null);
        $stmt->bindValue(':recovery', (bool) ($recovery || $final), \PDO::PARAM_BOOL);
        $stmt->bindValue(':final', (bool) $final, \PDO::PARAM_BOOL);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }


    /**
     * @param array $guide ['topics', 'material', 'notes'] (string vazia apaga)
     */
    public function updateGuide($examId, array $guide)
    {

        $stmt = $this->db->prepare(
            "UPDATE avaliacoes SET roteiro = :notes, roteiro_assuntos = :topics, roteiro_material = :material WHERE id_avaliacao = :id"
        );

        $params = [':id' => (int) $examId];
        foreach (['notes', 'topics', 'material'] as $key) $params[":$key"] = ($guide[$key] ?? '') !== '' ? $guide[$key] : null;

        return $stmt->execute($params);
    }


    /**
     * Grava o roteiro e envia à coordenação: volta a ficar "não visto" a cada alteração
     *
     * @param array $guide ['topics', 'material', 'notes']
     */
    public function sendGuide($examId, array $guide, $teacherId)
    {

        $this->updateGuide($examId, $guide);

        $stmt = $this->db->prepare(
            "UPDATE avaliacoes SET roteiro_enviado_em = CURRENT_TIMESTAMP, roteiro_visto_em = NULL, roteiro_enviado_por = :teacher WHERE id_avaliacao = :id"
        );

        return $stmt->execute([':teacher' => (int) $teacherId, ':id' => (int) $examId]);
    }


    /**
     * Situação de envio dos roteiros de uma disciplina/turma, por avaliação
     *
     * @return array [id da avaliação => ['sentAt' => 'dd/mm/aaaa às hh:mm', 'seen' => bool]]
     */
    public function guideStatus($disciplineClassId)
    {

        $stmt = $this->db->prepare(
            "SELECT id_avaliacao AS id, TO_CHAR(roteiro_enviado_em, 'DD/MM/YYYY \"às\" HH24:MI') AS sent_at, roteiro_visto_em IS NOT NULL AS seen
             FROM avaliacoes
             WHERE fk_id_turma_disciplina_avaliacao = :disciplineClass AND roteiro_enviado_em IS NOT NULL"
        );

        $stmt->execute([':disciplineClass' => (int) $disciplineClassId]);

        $status = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_OBJ) as $row) {
            $status[(int) $row->id] = ['sentAt' => $row->sent_at, 'seen' => (bool) $row->seen];
        }

        return $status;
    }


    /**
     * Roteiros enviados, para o admin: não vistos primeiro; $unity 0 = todos os bimestres
     */
    public function sentGuides($unity = 0)
    {

        $stmt = $this->db->prepare(
            "SELECT avaliacoes.id_avaliacao AS id, avaliacoes.descricao_avaliacao AS description, avaliacoes.fk_id_unidade_avaliacao AS unity,
                    TO_CHAR(avaliacoes.data_realizada, 'DD/MM/YYYY') AS date, avaliacoes.roteiro AS notes,
                    avaliacoes.roteiro_assuntos AS topics, avaliacoes.roteiro_material AS material,
                    TO_CHAR(avaliacoes.roteiro_enviado_em, 'DD/MM/YYYY \"às\" HH24:MI') AS sent_at, avaliacoes.roteiro_visto_em IS NOT NULL AS seen,
                    COALESCE((SELECT string_agg(tipo, ',' ORDER BY tipo) FROM avaliacao_tipo WHERE fk_id_avaliacao = avaliacoes.id_avaliacao), '') AS types,
                    disciplina.nome_disciplina AS discipline, COALESCE(autor.nome_professor, titular.nome_professor) AS teacher,
                    serie.sigla || ' ' || cedula_turma.cedula AS class_label
             FROM avaliacoes
             INNER JOIN turma_disciplina ON (avaliacoes.fk_id_turma_disciplina_avaliacao = turma_disciplina.id_turma_disciplina)
             INNER JOIN disciplina ON (turma_disciplina.fk_id_disciplina = disciplina.id_disciplina)
             INNER JOIN professor titular ON (turma_disciplina.fk_id_professor = titular.id_professor)
             LEFT JOIN professor autor ON (avaliacoes.roteiro_enviado_por = autor.id_professor)
             INNER JOIN turma ON (turma_disciplina.fk_id_turma = turma.id_turma)
             INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
             INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
             WHERE avaliacoes.roteiro_enviado_em IS NOT NULL AND (:unity = 0 OR avaliacoes.fk_id_unidade_avaliacao = :unity)
             ORDER BY (avaliacoes.roteiro_visto_em IS NULL) DESC, avaliacoes.roteiro_enviado_em DESC
             LIMIT 200"
        );

        $stmt->bindValue(':unity', (int) $unity, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    public function markGuideSeen($examId)
    {

        $stmt = $this->db->prepare(
            "UPDATE avaliacoes SET roteiro_visto_em = CURRENT_TIMESTAMP WHERE id_avaliacao = :id AND roteiro_enviado_em IS NOT NULL"
        );

        return $stmt->execute([':id' => (int) $examId]);
    }


    /**
     * Nomes dos tipos a partir da lista gravada ("prova,trabalho" => "Avaliação escrita, Trabalho escrito")
     */
    /** Nome da avaliação no roteiro: "1ª avaliação"…, "Recuperação" ou "Recuperação final" */
    public static function examLabel($exam)
    {
        if (!empty($exam->final)) return 'Recuperação final';
        return $exam->recovery ? 'Recuperação' : $exam->description;
    }

    /**
     * Recuperações que a matéria ainda não marcou no bimestre (para o roteiro mostrar "data a definir"):
     * a do bimestre sempre; no último bimestre, também a final
     *
     * @param array $exams avaliações da matéria no bimestre (com ->recovery e ->final)
     * @return array nomes que faltam
     */
    public static function missingRecoveries(array $exams, $unit, $lastUnit)
    {
        $missing = [];
        $has = function ($final) use ($exams) {
            foreach ($exams as $e) if ($e->recovery && (bool) ($e->final ?? false) === $final) return true;
            return false;
        };
        if (!$has(false)) $missing[] = 'Recuperação';
        if ((int) $unit === (int) $lastUnit && !$has(true)) $missing[] = 'Recuperação final';

        return $missing;
    }

    /** Assuntos do roteiro, um por linha */
    public static function guideTopics($text)
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) $text)), 'strlen'));
    }

    /** Destaques de uma folha de avaliações: próxima data, período e quantas têm assuntos */
    public static function examSummary(array $exams, $today)
    {
        $dates = array_column($exams, 'date');
        $upcoming = array_filter($dates, function ($d) use ($today) { return $d >= $today; });
        $next = $upcoming ? min($upcoming) : null;

        return [
            'next' => $next,
            'nextNames' => array_values(array_unique(array_column(array_filter($exams, function ($e) use ($next) { return $e->date === $next; }), 'discipline'))),
            'first' => $dates ? min($dates) : null,
            'last' => $dates ? max($dates) : null,
            'total' => count($exams),
            'withGuide' => count(array_filter($exams, function ($e) { return (bool) self::guideTopics($e->guide_topics); })),
        ];
    }

    public static function typeLabels($types)
    {
        $labels = self::EXAM_TYPES + self::EXAM_TYPES_INICIAIS;
        return implode(', ', array_map(function ($type) use ($labels) { return $labels[$type] ?? $type; }, array_filter(explode(',', (string) $types))));
    }


    /**
     * Troca os tipos da avaliação (avaliação escrita, trabalho, apresentação…)
     */
    public function saveTypes($examId, array $types)
    {

        $this->db->beginTransaction();

        try {
            $this->db->prepare("DELETE FROM avaliacao_tipo WHERE fk_id_avaliacao = :id")->execute([':id' => (int) $examId]);

            $insert = $this->db->prepare("INSERT INTO avaliacao_tipo (fk_id_avaliacao, tipo) VALUES (:id, :type)");
            foreach ($types as $type) {
                $insert->execute([':id' => (int) $examId, ':type' => $type]);
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }


    /**
     * Alunos ativos da turma da avaliação, com a nota lançada (ou null) e a média do bimestre
     * (na recuperação, mostra quem ficou abaixo da média)
     */
    public function students($examId)
    {

        $stmt = $this->db->prepare(
            "SELECT
                matricula.id_matricula AS enrollment_id,
                aluno.nome_aluno AS name,
                aluno.foto_perfil_aluno AS photo,
                nota_avaliacao.valor_nota AS grade,
                (SELECT AVG(n.valor_nota / NULLIF(a.valor_avaliacao, 0) * 10)
                   FROM avaliacoes a
                   INNER JOIN nota_avaliacao n ON (n.fk_id_avaliacao = a.id_avaliacao AND n.fk_id_matricula_aluno = matricula.id_matricula)
                  WHERE a.fk_id_turma_disciplina_avaliacao = avaliacoes.fk_id_turma_disciplina_avaliacao
                    AND a.fk_id_unidade_avaliacao = avaliacoes.fk_id_unidade_avaliacao AND NOT a.recuperacao) AS bimester_average,
                (SELECT COUNT(*)
                   FROM avaliacoes a
                   INNER JOIN nota_avaliacao n ON (n.fk_id_avaliacao = a.id_avaliacao AND n.fk_id_matricula_aluno = matricula.id_matricula)
                  WHERE a.fk_id_turma_disciplina_avaliacao = avaliacoes.fk_id_turma_disciplina_avaliacao
                    AND a.fk_id_unidade_avaliacao = avaliacoes.fk_id_unidade_avaliacao AND NOT a.recuperacao) AS bimester_graded,
                (SELECT SUM(n.valor_nota / NULLIF(a.valor_avaliacao, 0) * 10)
                   FROM avaliacoes a
                   INNER JOIN nota_avaliacao n ON (n.fk_id_avaliacao = a.id_avaliacao AND n.fk_id_matricula_aluno = matricula.id_matricula)
                  WHERE a.fk_id_turma_disciplina_avaliacao = avaliacoes.fk_id_turma_disciplina_avaliacao
                    AND a.fk_id_unidade_avaliacao = avaliacoes.fk_id_unidade_avaliacao AND NOT a.recuperacao
                    AND a.id_avaliacao <> avaliacoes.id_avaliacao) AS others_sum,
                (SELECT COUNT(*)
                   FROM avaliacoes a
                   INNER JOIN nota_avaliacao n ON (n.fk_id_avaliacao = a.id_avaliacao AND n.fk_id_matricula_aluno = matricula.id_matricula)
                  WHERE a.fk_id_turma_disciplina_avaliacao = avaliacoes.fk_id_turma_disciplina_avaliacao
                    AND a.fk_id_unidade_avaliacao = avaliacoes.fk_id_unidade_avaliacao AND NOT a.recuperacao
                    AND a.id_avaliacao <> avaliacoes.id_avaliacao) AS others_count
            FROM avaliacoes
            INNER JOIN turma_disciplina ON (avaliacoes.fk_id_turma_disciplina_avaliacao = turma_disciplina.id_turma_disciplina)
            INNER JOIN matricula ON (matricula.fk_id_turma_matricula = turma_disciplina.fk_id_turma AND matricula.fk_id_situacao_aluno = 1)
            INNER JOIN aluno ON (matricula.fk_id_aluno = aluno.id_aluno)
            LEFT JOIN nota_avaliacao ON (nota_avaliacao.fk_id_avaliacao = avaliacoes.id_avaliacao AND nota_avaliacao.fk_id_matricula_aluno = matricula.id_matricula)
            WHERE avaliacoes.id_avaliacao = :exam
            ORDER BY aluno.nome_aluno"
        );

        $stmt->execute([':exam' => (int) $examId]);
        $students = $stmt->fetchAll(\PDO::FETCH_OBJ);

        // recuperação final: precisa da média do ano de cada aluno na disciplina
        $exam = $this->exam($examId);
        if ($exam && $exam->final) {
            $annual = $this->annualAverages($exam->discipline_class_id, $this->examRule($exam));
            foreach ($students as $s) $s->annual_average = $annual[(int) $s->enrollment_id] ?? null;
        }

        return $students;
    }


    /**
     * Média do ano de cada aluno numa disciplina (recuperações do bimestre aplicadas); null se algum bimestre não fechou
     *
     * @return array [enrollmentId => float|null]
     */
    public function annualAverages($disciplineClassId, array $rule)
    {

        $stmt = $this->db->prepare("SELECT fk_id_turma FROM turma_disciplina WHERE id_turma_disciplina = :id");
        $stmt->execute([':id' => (int) $disciplineClassId]);
        $classId = (int) $stmt->fetchColumn();

        $units = [];
        foreach ($this->bimesterGrades($classId) as $row) {
            if ((int) $row->discipline_class_id !== (int) $disciplineClassId) continue;
            $units[(int) $row->enrollment_id][(int) $row->unity] = self::applyRule($row, $rule);
        }

        return array_map(function ($list) use ($rule) { return self::annualAverage($list, $rule); }, $units);
    }


    /**
     * Média do ano a partir dos bimestres já com a regra aplicada; null enquanto algum não fechou (ou espera a recuperação)
     *
     * @param array $units [bimestre => saída de GradeSimulator::bimester]
     */
    public static function annualAverage(array $units, array $rule)
    {
        $grades = [];
        for ($u = 1; $u <= $rule['units']; $u++) {
            $unit = $units[$u] ?? null;
            if (!$unit || !$unit['closed'] || $unit['needsRecovery']) return null;
            $grades[$u] = $unit['grade'];
        }

        return GradeSimulator::simulate($grades, $rule['passing'], $rule['units'], $rule['maxPerUnit'])['average'];
    }


    /**
     * Regra de aprovação com o número de avaliações por bimestre desta disciplina (no Fund. 1 varia por disciplina)
     */
    public function examRule($exam)
    {
        $rule = \MF\Model\Container::getModel('Student\\StudentPerformance')->rule();
        $rule['perBimester'] = $this->disciplineRule($exam->discipline_class_id)['perBimester'];

        return $rule;
    }


    /**
     * Na recuperação só lança nota quem fechou o bimestre abaixo da média; na recuperação final, quem fechou o ano
     * abaixo da média; nas demais avaliações, todos
     */
    public static function recoveryEligible($student, $exam, array $rule)
    {
        if (!$exam->recovery) return true;

        if (!empty($exam->final)) {
            $average = $student->annual_average ?? null;
            return GradeSimulator::finalRecovery($average === null ? null : (float) $average, null, $rule['passing'])['eligible'];
        }

        $b = \App\Tools\GradeSimulator::bimester(
            $student->bimester_average === null ? null : (float) $student->bimester_average,
            (int) $student->bimester_graded, $rule['perBimester'], null, $rule['passing']
        );

        return $b['closed'] && $b['average'] < $rule['passing'];
    }


    /**
     * Confere as notas enviadas (professor ou coordenação) contra os alunos da avaliação.
     *
     * @param array $input    [enrollmentId => nota|''|null]
     * @param array $students linhas de students($examId)
     * @return array ['grades' => [enrollmentId => float|null]] ou ['error' => código, 'student' => id]
     */
    public static function validateGrades($exam, array $input, array $students, array $rule)
    {
        $enrolled = [];
        foreach ($students as $s) $enrolled[(int) $s->enrollment_id] = self::recoveryEligible($s, $exam, $rule);

        $grades = [];
        foreach ($input as $enrollment => $grade) {
            $enrollment = (int) $enrollment;
            if (!isset($enrolled[$enrollment])) return ['error' => 'aluno-fora-da-turma'];
            if (!$enrolled[$enrollment] && $grade !== null && $grade !== '') return ['error' => 'sem-recuperacao', 'student' => $enrollment];

            if ($grade === null || $grade === '') {
                $grades[$enrollment] = null;
                continue;
            }

            if (!is_numeric($grade)) return ['error' => 'nota-invalida', 'student' => $enrollment];
            $grade = round((float) $grade, 2);
            if ($grade < 0 || $grade > (float) $exam->value + 0.001) return ['error' => 'nota-acima-do-valor', 'student' => $enrollment];

            $grades[$enrollment] = $grade;
        }

        return ['grades' => $grades];
    }


    /**
     * Grava as notas em lote. null apaga a nota. Use dentro de transação.
     *
     * @param array $grades [enrollmentId => float|null] (já validadas)
     */
    public function saveGrades($examId, array $grades)
    {

        $upsert = $this->db->prepare(
            "INSERT INTO nota_avaliacao (valor_nota, fk_id_avaliacao, fk_id_matricula_aluno)
             VALUES (:grade, :exam, :enrollment)
             ON CONFLICT (fk_id_matricula_aluno, fk_id_avaliacao)
             DO UPDATE SET valor_nota = EXCLUDED.valor_nota, data_postagem = CURRENT_TIMESTAMP
             WHERE nota_avaliacao.valor_nota IS DISTINCT FROM EXCLUDED.valor_nota"
        );

        $delete = $this->db->prepare(
            "DELETE FROM nota_avaliacao WHERE fk_id_avaliacao = :exam AND fk_id_matricula_aluno = :enrollment"
        );

        foreach ($grades as $enrollment => $grade) {
            if ($grade === null) {
                $delete->execute([':exam' => (int) $examId, ':enrollment' => (int) $enrollment]);
            } else {
                $upsert->execute([':grade' => $grade, ':exam' => (int) $examId, ':enrollment' => (int) $enrollment]);
            }
        }
    }


    /**
     * Notas por aluno, disciplina e bimestre (média das avaliações regulares e recuperação), normalizadas de 0 a 10.
     * Com $enrollmentId, só daquele aluno.
     *
     * @return array linhas: enrollment_id, name, discipline_class_id, unity, graded, average, recovery,
     *               final_recovery (nota da recuperação final; vem na linha do último bimestre)
     */
    public function bimesterGrades($classId, $enrollmentId = null)
    {

        $stmt = $this->db->prepare(
            "SELECT
                matricula.id_matricula AS enrollment_id,
                aluno.nome_aluno AS name,
                avaliacoes.fk_id_turma_disciplina_avaliacao AS discipline_class_id,
                avaliacoes.fk_id_unidade_avaliacao AS unity,
                COUNT(nota_avaliacao.id_nota) FILTER (WHERE NOT avaliacoes.recuperacao) AS graded,
                AVG(nota_avaliacao.valor_nota / NULLIF(avaliacoes.valor_avaliacao, 0) * 10) FILTER (WHERE NOT avaliacoes.recuperacao) AS average,
                MAX(nota_avaliacao.valor_nota / NULLIF(avaliacoes.valor_avaliacao, 0) * 10) FILTER (WHERE avaliacoes.recuperacao AND NOT avaliacoes.recuperacao_final) AS recovery,
                MAX(nota_avaliacao.valor_nota / NULLIF(avaliacoes.valor_avaliacao, 0) * 10) FILTER (WHERE avaliacoes.recuperacao_final) AS final_recovery,
                avaliacoes_exigidas(avaliacoes.fk_id_turma_disciplina_avaliacao) AS required
            FROM matricula
            INNER JOIN aluno ON (matricula.fk_id_aluno = aluno.id_aluno)
            INNER JOIN nota_avaliacao ON (nota_avaliacao.fk_id_matricula_aluno = matricula.id_matricula)
            INNER JOIN avaliacoes ON (nota_avaliacao.fk_id_avaliacao = avaliacoes.id_avaliacao)
            INNER JOIN turma_disciplina ON (avaliacoes.fk_id_turma_disciplina_avaliacao = turma_disciplina.id_turma_disciplina)
            WHERE matricula.fk_id_turma_matricula = :classId AND turma_disciplina.fk_id_turma = :classId
            AND matricula.fk_id_situacao_aluno = 1
            " . ($enrollmentId === null ? "" : "AND matricula.id_matricula = :enrollment") . "
            GROUP BY matricula.id_matricula, aluno.nome_aluno, avaliacoes.fk_id_turma_disciplina_avaliacao, avaliacoes.fk_id_unidade_avaliacao"
        );

        $stmt->bindValue(':classId', (int) $classId, \PDO::PARAM_INT);
        if ($enrollmentId !== null) $stmt->bindValue(':enrollment', (int) $enrollmentId, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    /**
     * Aplica a regra do bimestre a uma linha de bimesterGrades() (que já traz quantas avaliações a disciplina exige)
     */
    public static function applyRule($row, array $rule)
    {
        return GradeSimulator::bimester(
            $row->average === null ? null : (float) $row->average,
            (int) $row->graded,
            isset($row->required) ? (int) $row->required : $rule['perBimester'],
            $row->recovery === null ? null : (float) $row->recovery,
            $rule['passing']
        );
    }


    /**
     * Desempenho geral da turma: nota de cada aluno em cada disciplina no bimestre (recuperação aplicada)
     *
     * @return array ['disciplines' => [...], 'students' => [...]]
     */
    public function classOverview($classId, $unity, array $rule)
    {

        $disciplines = $this->db->prepare(
            "SELECT turma_disciplina.id_turma_disciplina AS id, disciplina.nome_disciplina AS name, disciplina.sigla_disciplina AS acronym,
                    professor.nome_professor AS teacher
             FROM turma_disciplina
             INNER JOIN disciplina ON (turma_disciplina.fk_id_disciplina = disciplina.id_disciplina)
             INNER JOIN professor ON (turma_disciplina.fk_id_professor = professor.id_professor)
             WHERE turma_disciplina.fk_id_turma = :classId
             ORDER BY disciplina.nome_disciplina"
        );

        $disciplines->execute([':classId' => (int) $classId]);

        $names = $this->db->prepare(
            "SELECT matricula.id_matricula AS id, aluno.nome_aluno AS name
             FROM matricula INNER JOIN aluno ON (matricula.fk_id_aluno = aluno.id_aluno)
             WHERE matricula.fk_id_turma_matricula = :classId AND matricula.fk_id_situacao_aluno = 1
             ORDER BY aluno.nome_aluno"
        );

        $names->execute([':classId' => (int) $classId]);

        $students = [];
        foreach ($names->fetchAll(\PDO::FETCH_OBJ) as $n) {
            $students[(int) $n->id] = ['id' => (int) $n->id, 'name' => $n->name, 'grades' => []];
        }

        foreach ($this->bimesterGrades($classId) as $row) {
            if ((int) $row->unity !== (int) $unity || !isset($students[(int) $row->enrollment_id])) continue;
            $students[(int) $row->enrollment_id]['grades'][(int) $row->discipline_class_id] = self::applyRule($row, $rule);
        }

        return ['disciplines' => $disciplines->fetchAll(\PDO::FETCH_OBJ), 'students' => array_values($students)];
    }


    /**
     * Ex.: "1ª A · EM · Matutino"
     */
    public function classLabel($classId)
    {

        $stmt = $this->db->prepare(
            "SELECT serie.sigla || ' ' || cedula_turma.cedula || ' · ' || curso.sigla || ' · ' || turno.nome_turno
             FROM turma
             INNER JOIN serie ON (turma.fk_id_serie = serie.id_serie)
             INNER JOIN cedula_turma ON (turma.fk_id_cedula = cedula_turma.id_cedula_turma)
             INNER JOIN curso ON (turma.fk_id_curso = curso.id_curso)
             INNER JOIN turno ON (turma.fk_id_turno = turno.id_turno)
             WHERE turma.id_turma = :id"
        );

        $stmt->execute([':id' => (int) $classId]);

        return $stmt->fetchColumn() ?: '';
    }


    /**
     * Todas as avaliações da turma com data e roteiro, para a folha do portal do aluno: por bimestre e matéria
     */
    public function examSheetForClass($classId)
    {

        $stmt = $this->db->prepare(
            "SELECT avaliacoes.descricao_avaliacao AS description, avaliacoes.fk_id_unidade_avaliacao AS unity,
                    TO_CHAR(avaliacoes.data_realizada, 'YYYY-MM-DD') AS date, avaliacoes.recuperacao AS recovery,
                    avaliacoes.recuperacao_final AS final,
                    avaliacoes.roteiro AS guide, avaliacoes.roteiro_assuntos AS guide_topics, avaliacoes.roteiro_material AS guide_material,
                    disciplina.nome_disciplina AS discipline, professor.nome_professor AS teacher,
                    COALESCE((SELECT string_agg(tipo, ',' ORDER BY tipo) FROM avaliacao_tipo WHERE fk_id_avaliacao = avaliacoes.id_avaliacao), '') AS types
             FROM avaliacoes
             INNER JOIN turma_disciplina ON (avaliacoes.fk_id_turma_disciplina_avaliacao = turma_disciplina.id_turma_disciplina)
             INNER JOIN disciplina ON (turma_disciplina.fk_id_disciplina = disciplina.id_disciplina)
             INNER JOIN professor ON (turma_disciplina.fk_id_professor = professor.id_professor)
             WHERE turma_disciplina.fk_id_turma = :classId
             ORDER BY avaliacoes.fk_id_unidade_avaliacao, disciplina.nome_disciplina, avaliacoes.recuperacao, avaliacoes.recuperacao_final, avaliacoes.descricao_avaliacao, avaliacoes.data_realizada"
        );

        $stmt->execute([':classId' => (int) $classId]);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }
}
