<?php

namespace App\Controllers\TeacherPortal;

use MF\Controller\Action;
use MF\Model\Container;
use App\Tools\Audit;
use App\Models\TeacherStudent\Gradebook;

/**
 * Portal do docente: mural da turma, avaliações/roteiro de avaliações, notas e desempenho geral da turma.
 * Toda escrita passa por TeacherAccess (Anos Iniciais = turma inteira; demais = própria disciplina).
 */
class TeacherClassController extends Action
{

    private function teacherId()
    {
        if (!isset($_SESSION)) session_start();

        return (int) $_SESSION['Teacher']['id'];
    }


    private function json($data, $code = 200)
    {
        header('Content-Type: application/json');
        http_response_code($code);
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }


    private function input()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'metodo-invalido'], 405);
            return null;
        }

        return json_decode(file_get_contents('php://input'), true) ?: [];
    }


    /**
     * 403 + linha NEGADO na auditoria
     */
    private function deny($entity, $id, $detail = null)
    {
        Audit::log(\App\Connection::getDb(), 'NEGADO', $entity, $id, $detail);
        $this->json(['error' => 'sem-permissao'], 403);
    }


    private function canEdit($disciplineClassId)
    {
        return Container::getModel('Teacher\\TeacherAccess')->canEdit($this->teacherId(), $disciplineClassId);
    }


    private function openUnits()
    {
        $current = Container::getModel('Admin\\Settings')->unitControlCurrent();
        $max = isset($current[0]) ? max(1, min(4, (int) $current[0]->option_value)) : 1;

        return range(1, $max);
    }


    /**
     * Turmas/disciplinas editáveis (cards de escolha)
     */
    private function loadClasses()
    {
        $this->view->disciplineClasses = Container::getModel('TeacherStudent\\Attendance')->disciplineClassesByTeacher($this->teacherId());
    }


    // ------------------------------------------------------------------ Mural

    public function board()
    {
        $this->loadClasses();
        $this->view->boardTypes = \App\Models\TeacherStudent\ClassBoard::TYPES;
        $this->render('board', 'TeacherPortalLayout', 'teacherPortal');
    }


    /**
     * Feed do mural: ?turma=ID traz a turma (com os avisos gerais da escola para ela); sem turma, as turmas do professor
     */
    public function boardList()
    {
        $classId = (int) ($_GET['turma'] ?? 0);
        $access = Container::getModel('Teacher\\TeacherAccess');
        $teacherId = $this->teacherId();
        $canManage = [];

        if ($classId === 0) {
            $classIds = array_map(function ($c) { return (int) $c->class_id; }, Container::getModel('TeacherStudent\\Attendance')->disciplineClassesByTeacher($teacherId));
            $posts = Container::getModel('TeacherStudent\\ClassBoard')->forClasses($classIds);
            $general = [];
        } else {
            if (!$access->canViewClass($teacherId, $classId)) return $this->json(['error' => 'sem-permissao'], 403);
            $posts = Container::getModel('TeacherStudent\\ClassBoard')->forClass($classId);
            $general = Container::getModel('TeacherStudent\\GeneralBoard')->forClass($classId);
        }

        $this->json(['general' => array_map(function ($p) {
            return ['id' => (int) $p->id, 'text' => $p->text, 'type' => $p->type, 'pinned' => (bool) $p->pinned, 'audience' => $p->audience,
                    'postedAt' => $p->posted_at, 'postedWhen' => $p->posted_when, 'eventDate' => \App\Models\TeacherStudent\ClassBoard::eventDate($p->event_date)];
        }, $general), 'posts' => array_map(function ($p) use ($access, $teacherId, &$canManage) {
            // uma consulta por disciplina da turma, não uma por aviso
            $dc = (int) $p->discipline_class_id;
            $canManage[$dc] = $canManage[$dc] ?? $access->canEdit($teacherId, $dc);

            return [
                'id' => (int) $p->id,
                'text' => $p->text,
                'type' => $p->type,
                'pinned' => (bool) $p->pinned,
                'discipline' => $p->discipline,
                'classId' => (int) ($p->class_id ?? 0),
                'classLabel' => $p->class_label ?? null,
                'teacher' => $p->teacher,
                'teacherPhoto' => $p->teacher_photo ?: null,
                'postedAt' => $p->posted_at,
                'postedWhen' => $p->posted_when,
                'eventDate' => \App\Models\TeacherStudent\ClassBoard::eventDate($p->event_date),
                'readTotal' => (int) $p->read_total,
                'canManage' => $canManage[$dc],
            ];
        }, $posts)]);
    }


    /**
     * Confirma a leitura de um aviso da coordenação para os professores
     */
    public function generalBoardRead()
    {
        if (($input = $this->input()) === null) return;

        if (!Container::getModel('TeacherStudent\\GeneralBoard')->markReadTeacher((int) ($input['id'] ?? 0), $this->teacherId())) {
            return $this->json(['error' => 'aviso-nao-encontrado'], 404);
        }

        $this->json(['status' => 'success']);
    }


    /**
     * Publica o aviso na turma/disciplina e, com "alsoTo", nas outras turmas do professor (etapa 7): um aviso por
     * turma/disciplina, todos ou nenhum. Cada uma precisa ser editável por ele; turma de outro professor = 403 + auditoria.
     */
    public function boardPost()
    {
        if (($input = $this->input()) === null) return;

        $disciplineClassId = (int) ($input['disciplineClass'] ?? 0);
        $text = trim((string) ($input['text'] ?? ''));
        $pinned = !empty($input['pinned']);
        $type = (string) ($input['type'] ?? 'aviso');
        $targets = array_values(array_unique(array_merge([$disciplineClassId], array_map('intval', array_filter((array) ($input['alsoTo'] ?? []), 'is_numeric')))));

        if (count($targets) > 30) return $this->json(['error' => 'turmas-demais'], 422);
        foreach ($targets as $dc) {
            if (!$this->canEdit($dc)) return $this->deny('aviso_turma', $dc);
        }
        if ($text === '' || mb_strlen($text) > 2000) return $this->json(['error' => 'texto-invalido'], 422);
        if (!isset(\App\Models\TeacherStudent\ClassBoard::TYPES[$type])) return $this->json(['error' => 'tipo-invalido'], 422);
        $eventDate = \App\Models\TeacherStudent\ClassBoard::validEventDate($type, $input['eventDate'] ?? '');
        if ($eventDate === false) return $this->json(['error' => 'data-invalida'], 422);

        $Board = Container::getModel('TeacherStudent\\ClassBoard');
        $db = \App\Connection::getDb();
        $ids = [];
        $current = null;

        try {
            $db->beginTransaction();
            foreach ($targets as $dc) {
                $current = $dc;
                $ids[] = $Board->post($dc, $this->teacherId(), $text, $pinned, $type, $eventDate);
            }
            $db->commit();
        } catch (\PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (strpos($e->getMessage(), 'limite-fixados') !== false) return $this->json(['error' => 'limite-fixados', 'disciplineClass' => $current], 422);
            throw $e;
        }

        $this->json(['id' => $ids[0], 'ids' => $ids]);
    }


    public function boardPin()
    {
        if (($input = $this->input()) === null) return;

        $Board = Container::getModel('TeacherStudent\\ClassBoard');
        $post = $Board->find((int) ($input['id'] ?? 0));

        if (!$post || !$this->canEdit($post->discipline_class_id)) return $this->deny('aviso_turma', $input['id'] ?? null);

        try {
            $Board->setPinned($post->id, !empty($input['pinned']));
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'limite-fixados') !== false) return $this->json(['error' => 'limite-fixados'], 422);
            throw $e;
        }

        $this->json(['status' => 'success']);
    }


    public function boardDelete()
    {
        if (($input = $this->input()) === null) return;

        $Board = Container::getModel('TeacherStudent\\ClassBoard');
        $post = $Board->find((int) ($input['id'] ?? 0));

        if (!$post || !$this->canEdit($post->discipline_class_id)) return $this->deny('aviso_turma', $input['id'] ?? null);

        $Board->delete($post->id);
        $this->json(['status' => 'success']);
    }


    // ------------------------------------------------------------------ Avaliações, roteiro e notas

    public function grades()
    {
        $this->loadClasses();
        $this->view->openUnits = $this->openUnits();
        $this->render('grades', 'TeacherPortalLayout', 'teacherPortal');
    }


    public function gradesExams()
    {
        $disciplineClassId = (int) ($_GET['disciplineClass'] ?? 0);

        if (!$this->canEdit($disciplineClassId)) return $this->json(['error' => 'sem-permissao'], 403);

        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');
        $rule = Container::getModel('Student\\StudentPerformance')->rule();
        $own = $Gradebook->disciplineRule($disciplineClassId);
        $units = [];
        foreach ($this->openUnits() as $u) $units[$u] = $Gradebook->examCount($disciplineClassId, $u);
        $status = $Gradebook->guideStatus($disciplineClassId);

        $this->json([
            'exams' => array_map(function ($e) use ($status) {
                return [
                    'id' => (int) $e->id,
                    'description' => $e->description,
                    'value' => (float) $e->value,
                    'unity' => (int) $e->unity,
                    'date' => $e->date,
                    'guide' => $e->guide,
                    'guideTopics' => $e->guide_topics,
                    'guideMaterial' => $e->guide_material,
                    'guideStatus' => $status[(int) $e->id] ?? null,
                    'recovery' => (bool) $e->recovery,
                    'final' => (bool) $e->final,
                    'types' => array_values(array_filter(explode(',', $e->types))),
                    'graded' => (int) $e->graded,
                ];
            }, $Gradebook->exams($disciplineClassId)),
            'openUnits' => $this->openUnits(),
            'units' => $units,
            'perBimester' => $own['perBimester'],
            'examTypes' => $own['examTypes'],
            'passing' => $rule['passing'],
            // a recuperação final entra no último bimestre
            'lastUnit' => $rule['units'],
        ]);
    }


    /**
     * Os tipos marcados existem na lista da etapa da turma? (Fund. 1 tem a lista própria de instrumentos)
     */
    private function validTypes($disciplineClassId, array $types)
    {
        $own = Container::getModel('TeacherStudent\\Gradebook')->disciplineRule($disciplineClassId);
        return $own !== null && !array_diff($types, array_keys($own['examTypes']));
    }


    /**
     * Apaga uma avaliação e as notas dela (lançamento errado). Só quem edita a disciplina, só com o bimestre aberto.
     * A recuperação depende das regulares: se o bimestre já tem recuperação (ou, no último, a recuperação final), ela sai primeiro.
     */
    public function examDelete()
    {
        if (($input = $this->input()) === null) return;

        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');
        $exam = $Gradebook->exam((int) ($input['exam'] ?? 0));

        if (!$exam || !$this->canEdit($exam->discipline_class_id)) return $this->deny('avaliacoes', $input['exam'] ?? null, 'exclusão de avaliação');
        if (!in_array((int) $exam->unity, $this->openUnits(), true)) return $this->json(['error' => 'unidade-fechada'], 422);
        $count = $Gradebook->examCount($exam->discipline_class_id, $exam->unity);
        $last = Container::getModel('Student\StudentPerformance')->rule()['units'];
        if (!$exam->recovery && ($count['recovery'] || ($count['final'] && (int) $exam->unity === $last))) {
            return $this->json(['error' => 'recuperacao-antes'], 422);
        }

        $grades = $Gradebook->deleteExam($exam->id);

        $this->json(['deleted' => (int) $exam->id, 'grades' => $grades]);
    }


    /**
     * Cria avaliação de 0 a 10 (até o limite da disciplina por bimestre), a recuperação do bimestre ou a recuperação final
     * (no último bimestre); com "exam", atualiza só os tipos.
     * O roteiro é escrito na aba Roteiro de Avaliações (guideSave).
     */
    public function examSave()
    {
        if (($input = $this->input()) === null) return;

        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');

        $types = array_values(array_unique(array_filter((array) ($input['types'] ?? []), 'is_string')));

        if (!empty($input['exam'])) {
            $exam = $Gradebook->exam((int) $input['exam']);
            if (!$exam || !$this->canEdit($exam->discipline_class_id)) return $this->deny('avaliacoes', $input['exam']);
            if (!$this->validTypes($exam->discipline_class_id, $types)) return $this->json(['error' => 'tipo-invalido'], 422);

            if (array_key_exists('types', $input)) $Gradebook->saveTypes($exam->id, $types);
            return $this->json(['id' => (int) $exam->id]);
        }

        if ($this->canEdit((int) ($input['disciplineClass'] ?? 0)) && !$this->validTypes((int) $input['disciplineClass'], $types)) {
            return $this->json(['error' => 'tipo-invalido'], 422);
        }

        $id = $this->createExam($input, $types);
        if ($id === null) return;

        $this->json(['id' => $id]);
    }


    /**
     * Nova avaliação da disciplina no bimestre, dentro do limite; em caso de erro, já responde e devolve null
     */
    private function createExam(array $input, array $types)
    {
        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');

        $disciplineClassId = (int) ($input['disciplineClass'] ?? 0);
        if (!$this->canEdit($disciplineClassId)) {
            $this->deny('avaliacoes', $disciplineClassId);
            return null;
        }

        $unity = (int) ($input['unity'] ?? 0);
        $date = trim((string) ($input['date'] ?? ''));
        $final = !empty($input['final']);
        $recovery = !empty($input['recovery']) && !$final;

        $count = $Gradebook->examCount($disciplineClassId, $unity);
        $perBimester = $Gradebook->disciplineRule($disciplineClassId)['perBimester'];
        $lastUnit = Container::getModel('Student\StudentPerformance')->rule()['units'];

        $error = null;
        if (!in_array($unity, $this->openUnits(), true)) $error = ['error' => 'unidade-fechada'];
        elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $error = ['error' => 'data-invalida'];
        elseif ($final && $unity !== $lastUnit) $error = ['error' => 'final-no-ultimo-bimestre'];
        elseif ($final && $count['final']) $error = ['error' => 'recuperacao-final-ja-existe'];
        elseif ($final && $count['regular'] < $perBimester) $error = ['error' => 'recuperacao-antes-das-avaliacoes', 'max' => $perBimester];
        elseif ($recovery && $count['recovery']) $error = ['error' => 'recuperacao-ja-existe'];
        elseif ($recovery && $count['regular'] < $perBimester) $error = ['error' => 'recuperacao-antes-das-avaliacoes', 'max' => $perBimester];
        elseif (!$recovery && !$final && $count['regular'] >= $perBimester) $error = ['error' => 'limite-avaliacoes', 'max' => $perBimester];

        if ($error) {
            $this->json($error, 422);
            return null;
        }

        // nome fixo: "1ª avaliação", "2ª avaliação"…, "Recuperação" ou "Recuperação final"
        $description = $final ? 'Recuperação final' : ($recovery ? 'Recuperação' : ($count['regular'] + 1) . 'ª avaliação');

        $id = $Gradebook->createExam($disciplineClassId, $unity, $description, $date, [], $recovery, $final);
        $Gradebook->saveTypes($id, $types);

        return $id;
    }


    // ------------------------------------------------------------------ Roteiro de avaliações

    public function guides()
    {
        $this->loadClasses();
        $this->view->openUnits = $this->openUnits();
        $this->view->examTypes = \App\Models\TeacherStudent\Gradebook::EXAM_TYPES;
        $this->render('examGuides', 'TeacherPortalLayout', 'teacherPortal');
    }


    /**
     * Grava o roteiro de uma avaliação (existente ou nova) e envia à coordenação
     */
    public function guideSave()
    {
        if (($input = $this->input()) === null) return;

        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');

        // assuntos: um por linha, sem linhas vazias
        $guide = [
            'topics' => implode("\n", array_filter(array_map('trim', preg_split('/\R/', (string) ($input['topics'] ?? ''))), 'strlen')),
            'material' => trim((string) ($input['material'] ?? '')),
            'notes' => trim((string) ($input['notes'] ?? '')),
        ];

        $types = array_values(array_unique(array_filter((array) ($input['types'] ?? []), 'is_string')));

        if (!empty($input['exam'])) {
            $exam = $Gradebook->exam((int) $input['exam']);
            if (!$exam || !$this->canEdit($exam->discipline_class_id)) return $this->deny('avaliacoes', $input['exam']);
            if (!in_array((int) $exam->unity, $this->openUnits(), true)) return $this->json(['error' => 'unidade-fechada'], 422);
        } elseif (!$this->canEdit((int) ($input['disciplineClass'] ?? 0))) {
            return $this->deny('avaliacoes', $input['disciplineClass'] ?? null);
        }

        if ($guide['topics'] === '') return $this->json(['error' => 'assuntos-obrigatorios'], 422);
        if (mb_strlen($guide['topics']) > 2000 || mb_strlen($guide['material']) > 500 || mb_strlen($guide['notes']) > 3000) {
            return $this->json(['error' => 'texto-muito-longo'], 422);
        }
        $disciplineClassId = !empty($input['exam']) ? (int) $exam->discipline_class_id : (int) $input['disciplineClass'];
        if (!$this->validTypes($disciplineClassId, $types)) return $this->json(['error' => 'tipo-invalido'], 422);

        if (!empty($input['exam'])) {
            $id = (int) $exam->id;
            $Gradebook->saveTypes($id, $types);
        } else {
            $id = $this->createExam($input, $types);
            if ($id === null) return;
        }

        $Gradebook->sendGuide($id, $guide, $this->teacherId());

        $this->json(['id' => $id]);
    }


    public function gradesStudents()
    {
        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');
        $exam = $Gradebook->exam((int) ($_GET['exam'] ?? 0));

        if (!$exam || !$this->canEdit($exam->discipline_class_id)) return $this->json(['error' => 'sem-permissao'], 403);

        $rule = $Gradebook->examRule($exam);

        $this->json([
            'exam' => ['id' => (int) $exam->id, 'value' => (float) $exam->value, 'unity' => (int) $exam->unity, 'description' => $exam->description, 'recovery' => (bool) $exam->recovery, 'final' => (bool) $exam->final],
            'editable' => in_array((int) $exam->unity, $this->openUnits(), true),
            'passing' => $rule['passing'],
            'perBimester' => $rule['perBimester'],
            'students' => array_map(function ($s) use ($exam, $rule) {
                $eligible = Gradebook::recoveryEligible($s, $exam, $rule);
                return [
                    'id' => (int) $s->enrollment_id,
                    'name' => $s->name,
                    'photo' => $s->photo,
                    'grade' => $s->grade === null ? null : (float) $s->grade,
                    'bimesterAverage' => $s->bimester_average === null ? null : round((float) $s->bimester_average, 2),
                    'annualAverage' => isset($s->annual_average) ? round((float) $s->annual_average, 2) : null,
                    // demais avaliações do bimestre (para mostrar a média ao vivo e quanto falta)
                    'othersSum' => $s->others_sum === null ? 0 : round((float) $s->others_sum, 2),
                    'othersCount' => (int) $s->others_count,
                    'eligible' => $eligible,
                ];
            }, $Gradebook->students($exam->id)),
        ]);
    }


    public function gradesSave()
    {
        if (($input = $this->input()) === null) return;

        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');
        $exam = $Gradebook->exam((int) ($input['exam'] ?? 0));

        if (!$exam || !$this->canEdit($exam->discipline_class_id)) return $this->deny('nota_avaliacao', $input['exam'] ?? null);
        if (!in_array((int) $exam->unity, $this->openUnits(), true)) return $this->json(['error' => 'unidade-fechada'], 422);

        $checked = Gradebook::validateGrades($exam, (array) ($input['grades'] ?? []), $Gradebook->students($exam->id), $Gradebook->examRule($exam));
        if (isset($checked['error'])) return $this->json($checked, 422);
        $grades = $checked['grades'];

        $db = \App\Connection::getDb();

        try {
            $db->beginTransaction();
            $Gradebook->saveGrades($exam->id, $grades);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Notas: ' . $e->getMessage());
            return $this->json(['error' => 'falha-ao-salvar'], 500);
        }

        $this->json(['saved' => count($grades)]);
    }


    // ------------------------------------------------------------------ Desempenho geral da turma

    /**
     * Professor do EM vê a turma inteira (todas as disciplinas), mas edita só a dele
     */
    public function classOverview()
    {
        $classId = (int) ($_GET['id'] ?? 0);

        if (!Container::getModel('Teacher\\TeacherAccess')->canViewClass($this->teacherId(), $classId)) {
            header('Location: /portal-docente/turmas');
            return;
        }

        $unity = (int) ($_GET['unidade'] ?? 0);
        if ($unity < 1 || $unity > 4) $unity = max($this->openUnits());

        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');

        $this->view->classId = $classId;
        $this->view->unity = $unity;
        $this->view->rule = Container::getModel('Student\\StudentPerformance')->rule();
        $this->view->classLabel = $Gradebook->classLabel($classId);

        // disciplinas do professor nesta turma: as editáveis, as faltas do carômetro e a observação rápida
        $all = Container::getModel('TeacherStudent\\Attendance')->disciplineClassesByTeacher($this->teacherId());
        $own = array_values(array_filter($all, function ($c) use ($classId) { return (int) $c->class_id === $classId; }));
        $ownIds = array_map(function ($c) { return (int) $c->discipline_class_id; }, $own);

        // filtro de turma da barra superior
        $classFilter = [];
        foreach ($all as $c) $classFilter[(int) $c->class_id] = $c->series_acronym . ' ' . $c->ballot . ' · ' . $c->course . ' · ' . $c->shift;

        // Fund. 1: titular (ou substituto no período) faz a chamada diária; especialista faz a chamada normal da sua disciplina
        $Daily = Container::getModel('TeacherStudent\\DailyAttendance');
        // turma em que substitui sem ter disciplina nela também entra no filtro
        foreach ($Daily->homeroomClasses($this->teacherId()) as $h) $classFilter[(int) $h->class_id] ??= $h->label . ' · ' . $h->course . ' · ' . $h->shift;
        $isDaily = $Daily->isDaily($classId);
        $homeroom = $isDaily ? $Daily->homeroomFor($this->teacherId(), $classId) : null;
        $canTakeAttendance = $homeroom !== null || (bool) $own;

        $tab = in_array($_GET['ver'] ?? '', ['alunos', 'notas', 'diario'], true) ? $_GET['ver'] : 'chamada';
        if ($tab === 'chamada' && !$canTakeAttendance) $tab = 'alunos';
        // diário do dia: só o titular do Fund. 1
        if ($tab === 'diario' && !$homeroom) $tab = 'alunos';
        $_SESSION['Teacher']['lastClass'] = $classId;

        // chamada: disciplina pedida na URL, se for do professor nesta turma; senão, a primeira
        $discipline = (int) ($_GET['disciplina'] ?? 0);
        if (!in_array($discipline, $ownIds, true)) {
            $mine = array_values(array_filter($own, function ($c) { return $c->own; }));
            $discipline = (int) (($mine[0] ?? $own[0] ?? null)->discipline_class_id ?? 0);
        }

        $this->view->editable = $ownIds;
        $this->view->isDaily = $isDaily;
        $this->view->canTakeAttendance = $canTakeAttendance;
        $this->view->daily = $homeroom ? [
            'classId' => (int) $homeroom->class_id,
            'label' => $homeroom->label,
            'course' => $homeroom->course,
            'shift' => $homeroom->shift,
            'students' => (int) $homeroom->student_total,
            // substituição: as datas permitidas (null para o titular)
            'from' => $homeroom->substitute_from,
            'until' => $homeroom->substitute_until,
        ] : null;
        $this->view->tab = $tab;
        $this->view->classFilter = $classFilter;
        $this->view->disciplineClasses = $all;
        $this->view->ownDisciplines = $own;
        $this->view->discipline = $discipline;
        $this->view->openUnits = $this->openUnits();
        // só o que a aba mostra
        $this->view->overview = $tab === 'notas' ? $Gradebook->classOverview($classId, $unity, $this->view->rule) : null;
        if ($tab === 'diario') {
            $date = trim((string) ($_GET['data'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date) || $date > date('Y-m-d')) $date = date('Y-m-d');
            if (!$Daily->covers($homeroom, $date)) $date = date('Y-m-d'); // substituto: hoje está sempre no período
            $DailyLog = Container::getModel('TeacherStudent\\DailyLog');
            $this->view->logDate = $date;
            $this->view->log = $DailyLog->find($classId, $date);
            $this->view->recentLogs = $DailyLog->recent($classId);
            // planos do dia nas disciplinas do titular: vêm prontos no diário (etapa 5)
            $this->view->dayPlans = Container::getModel('TeacherStudent\\LessonPlan')->forClassDay($classId, $date);
            $this->view->homeroomDisciplines = Container::getModel('TeacherStudent\\Phrase')->homeroomDisciplines($classId);
            // dias pendentes para registrar: aviso informativo sem travar o diário de hoje
            $Sequence = Container::getModel('TeacherStudent\\PlanSequence');
            $this->view->pendingRecordDates = $homeroom->substitute_from === null
                ? $Sequence->pendingRecordDates($Sequence->unitForClass($classId), date('Y-m-d'))
                : [];
        }
        $this->view->roster = $tab === 'notas' ? [] : Container::getModel('TeacherStudent\\StudentFile')->classRoster($classId, $ownIds, $unity, $homeroom !== null);
        $this->view->quickNotes = \App\Models\TeacherStudent\StudentFile::QUICK_NOTES;
        $this->view->quickDisciplines = array_map(function ($c) {
            return ['id' => (int) $c->discipline_class_id, 'name' => $c->discipline_name, 'subject' => \App\Tools\Subject::css($c->discipline_name)];
        }, $own);

        $this->render('classOverview', 'TeacherPortalLayout', 'teacherPortal');
    }


    // ------------------------------------------------------------------ Desempenho do aluno

    /**
     * Ficha do aluno: todas as disciplinas da turma (leitura) e, nas do professor, cada avaliação e as observações rápidas
     */
    public function studentFile()
    {
        $StudentFile = Container::getModel('TeacherStudent\\StudentFile');
        $student = $StudentFile->enrollment((int) ($_GET['id'] ?? 0));

        if (!$student || !Container::getModel('Teacher\\TeacherAccess')->canViewClass($this->teacherId(), $student->class_id)) {
            Audit::log(\App\Connection::getDb(), 'NEGADO', 'matricula', $_GET['id'] ?? null, 'ficha do aluno');
            header('Location: /portal-docente/turmas');
            return;
        }

        $Performance = Container::getModel('Student\\StudentPerformance');
        $mine = array_values(array_filter(
            array_map(function ($c) { return (int) $c->discipline_class_id; }, Container::getModel('TeacherStudent\\Attendance')->disciplineClassesByTeacher($this->teacherId())),
            function ($id) use ($StudentFile, $student) { return $StudentFile->belongsTo($student->id, $id); }
        ));

        $this->view->student = $student;
        $this->view->classLabel = Container::getModel('TeacherStudent\\Gradebook')->classLabel($student->class_id);
        $this->view->rule = $Performance->rule();
        $this->view->performance = $Performance->byDiscipline($student->id, $student->class_id);
        $this->view->mine = $mine;
        $this->view->exams = $StudentFile->exams($student->id, array_map(function ($p) { return (int) $p['id']; }, $this->view->performance));
        $this->view->examTypes = \App\Models\TeacherStudent\Gradebook::EXAM_TYPES + \App\Models\TeacherStudent\Gradebook::EXAM_TYPES_INICIAIS;
        $this->view->notes = $StudentFile->notes($student->id);
        $this->view->guardians = $StudentFile->guardians($student->student_id);
        $this->view->classAverages = $StudentFile->classAverages($student->class_id, $this->view->rule);
        $Occurrence = Container::getModel('TeacherStudent\\Occurrence');
        $this->view->occurrences = $Occurrence->getSummaryByEnrollment($student->id);
        $this->view->requests = Container::getModel('TeacherStudent\\OccurrenceRequest')->forEnrollment($student->id);
        $this->view->certificates = Container::getModel('Student\\StudentAttendance')->submissions($student->id);

        // índice pedagógico: todas as disciplinas, observações e ocorrências do aluno
        $grades = [];
        $attendance = [];
        foreach ($this->view->performance as $p) {
            foreach ($p['units'] as $unit) if ($unit['grade'] !== null) $grades[] = (float) $unit['grade'];
            if ($p['attendance'] !== null) $attendance[] = (float) $p['attendance'];
        }
        // Fund. 1: a frequência é a do dia (chamada do titular), não por matéria
        $Daily = Container::getModel('TeacherStudent\\DailyAttendance');
        if ($Daily->isDaily($student->class_id)) {
            $dailyAttendance = $Daily->summary($student->id, $student->class_id)['attendance'];
            $attendance = $dailyAttendance === null ? [] : [(float) $dailyAttendance];
        }
        $tones = \App\Tools\PedagogicalIndex::countTones(array_map(function ($n) { return $n->text; }, $this->view->notes));
        $this->view->tones = $tones;
        $this->view->index = \App\Tools\PedagogicalIndex::compute($grades, $attendance, $tones['positive'], $tones['negative'], $Occurrence->severities($student->id));

        $this->view->quickNotes = \App\Models\TeacherStudent\StudentFile::QUICK_NOTES;
        $this->view->unity = max($this->openUnits());

        $this->render('studentFile', 'TeacherPortalLayout', 'teacherPortal');
    }


    /**
     * Observação rápida sobre o aluno, na disciplina do professor
     */
    public function studentNoteSave()
    {
        if (($input = $this->input()) === null) return;

        $enrollmentId = (int) ($input['enrollment'] ?? 0);
        $disciplineClassId = (int) ($input['disciplineClass'] ?? 0);
        $text = trim((string) ($input['text'] ?? ''));

        $StudentFile = Container::getModel('TeacherStudent\\StudentFile');
        if (!$this->canEdit($disciplineClassId) || !$StudentFile->belongsTo($enrollmentId, $disciplineClassId)) {
            return $this->deny('observacao_aluno', $enrollmentId);
        }
        if ($text === '' || mb_strlen($text) > 1000) return $this->json(['error' => 'texto-invalido'], 422);

        $id = $StudentFile->addNote($enrollmentId, $disciplineClassId, max($this->openUnits()), $this->teacherId(), $text);

        $this->json(['id' => $id, 'date' => date('d/m/Y'), 'time' => date('H:i')]);
    }


    /**
     * Pedido de ocorrência (algo mais sério, positivo ou negativo): o admin aceita ou recusa
     */
    public function occurrenceRequest()
    {
        if (($input = $this->input()) === null) return;

        $enrollmentId = (int) ($input['enrollment'] ?? 0);
        $disciplineClassId = (int) ($input['disciplineClass'] ?? 0);

        $StudentFile = Container::getModel('TeacherStudent\\StudentFile');
        if (!$this->canEdit($disciplineClassId) || !$StudentFile->belongsTo($enrollmentId, $disciplineClassId)) {
            return $this->deny('solicitacao_ocorrencia', $enrollmentId);
        }

        $Request = '\\App\\Models\\TeacherStudent\\OccurrenceRequest';
        $category = (string) ($input['category'] ?? '');
        $severity = (string) ($input['severity'] ?? 'Média');
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $date = trim((string) ($input['date'] ?? ''));

        if (!in_array($category, $Request::CATEGORIES, true)) return $this->json(['error' => 'categoria-invalida'], 422);
        if (!in_array($severity, $Request::SEVERITIES, true)) return $this->json(['error' => 'gravidade-invalida'], 422);
        if ($title === '' || $description === '') return $this->json(['error' => 'texto-obrigatorio'], 422);
        if (mb_strlen($title) > 150 || mb_strlen($description) > 2000) return $this->json(['error' => 'texto-muito-longo'], 422);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) return $this->json(['error' => 'data-invalida'], 422);

        $id = Container::getModel('TeacherStudent\\OccurrenceRequest')->create([
            'enrollmentId' => $enrollmentId,
            'disciplineClassId' => $disciplineClassId,
            'teacherId' => $this->teacherId(),
            'category' => $category,
            'title' => $title,
            'description' => $description,
            'severity' => $severity,
            'date' => $date,
        ]);

        $this->json(['id' => $id]);
    }


    /**
     * Atestado ou justificativa de aluno da turma do professor: aceitar abona as faltas do período; recusar pede motivo
     */
    public function certificateAnswer()
    {
        if (($input = $this->input()) === null) return;

        $id = (int) ($input['id'] ?? 0);
        $answer = trim((string) ($input['answer'] ?? ''));

        if (mb_strlen($answer) > 255) return $this->json(['error' => 'texto-muito-longo'], 422);

        $Attendance = Container::getModel('Student\\StudentAttendance');
        $cert = $Attendance->findWithClass($id);

        if (!$cert || !Container::getModel('Teacher\\TeacherAccess')->canViewClass($this->teacherId(), (int) $cert->class_id)) {
            return $this->deny('atestado_medico', $id);
        }

        if (!empty($input['accept'])) {
            $excused = $Attendance->approve($id, $answer);
            if ($excused === null) return $this->json(['error' => 'ja-analisada'], 409);
            return $this->json(['status' => 'success', 'excused' => $excused]);
        }

        if ($answer === '') return $this->json(['error' => 'motivo-obrigatorio'], 422);
        if (!$Attendance->reject($id, $answer)) return $this->json(['error' => 'ja-analisada'], 409);

        $this->json(['status' => 'success']);
    }


    /**
     * Anexo privado de atestado/justificativa: só para professor da turma do aluno
     */
    public function certificateFile()
    {
        $id = (int) ($_GET['id'] ?? 0);
        $Attendance = Container::getModel('Student\\StudentAttendance');
        $cert = $Attendance->findWithClass($id);

        if (!$cert || !Container::getModel('Teacher\\TeacherAccess')->canViewClass($this->teacherId(), (int) $cert->class_id)) {
            Audit::log(\App\Connection::getDb(), 'NEGADO', 'atestado_medico', $id);
            http_response_code(403);
            echo 'Sem permissão.';
            return;
        }

        $file = $Attendance->privateFile($id);
        if (!$file) {
            http_response_code(404);
            echo 'Arquivo não encontrado.';
            return;
        }

        Audit::log(\App\Connection::getDb(), 'DOWNLOAD', 'atestado_medico', $id);
        \App\Models\Student\StudentAttendance::sendFile($file);
    }

}
