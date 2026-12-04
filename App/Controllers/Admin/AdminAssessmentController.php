<?php

namespace App\Controllers\Admin;

use MF\Controller\Action;
use MF\Model\Container;
use App\Models\TeacherStudent\Gradebook;
use App\Tools\GradeHistory;

/**
 * Coordenação: área de avaliações (etapa 6 de docs/PLANO_COORDENACAO.md). Lista as avaliações do período ativo com o
 * roteiro, o dia da prova e as notas lançadas; na página da avaliação a coordenação vê quem lançou, pede alteração ao
 * professor ou altera a nota. Quem alterou, de quem e quando fica na auditoria da nota (o ícone "i" mostra).
 * Coordenador e Administrador podem tudo.
 */
class AdminAssessmentController extends Action
{

    const SITUATIONS = ['pendentes', 'roteiro-novo', 'sem-roteiro', 'editadas'];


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


    private function adminId()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();

        return (int) ($_SESSION['Admin']['id'] ?? 0);
    }


    private static function teacherLink($exam)
    {
        return '/portal-docente/notas?' . http_build_query(['turma' => (int) $exam->dc, 'avaliacao' => (int) $exam->id]);
    }


    private static function examName($exam)
    {
        return $exam->description . ' de ' . $exam->discipline . ' (' . $exam->class_label . ')';
    }


    public function index()
    {
        $Assessments = Container::getModel('Admin\\Assessments');
        $stages = array_keys(\App\Models\Admin\Observability::STAGES);

        $f = [
            'unit' => in_array((int) ($_GET['bimestre'] ?? 0), [1, 2, 3, 4], true) ? (int) $_GET['bimestre'] : 0,
            'stage' => in_array($_GET['etapa'] ?? '', $stages, true) ? $_GET['etapa'] : '',
            'classId' => (int) ($_GET['turma'] ?? 0),
            'teacherId' => (int) ($_GET['professor'] ?? 0),
            'situation' => in_array($_GET['situacao'] ?? '', self::SITUATIONS, true) ? $_GET['situacao'] : '',
        ];

        $today = date('Y-m-d');
        $exams = $Assessments->exams($f);
        $history = $Assessments->historyRows(array_map(function ($e) { return $e->id; }, $exams));

        $upcoming = [];
        $past = [];
        foreach ($exams as $e) {
            $e->summary = GradeHistory::summary(GradeHistory::entries($history[(int) $e->id] ?? []));
            $e->missing = max(0, (int) $e->students - (int) $e->graded);

            if ($f['situation'] === 'pendentes' && !($e->date <= $today && $e->missing)) continue;
            if ($f['situation'] === 'roteiro-novo' && !($e->guide_sent && !$e->guide_seen)) continue;
            if ($f['situation'] === 'sem-roteiro' && $e->has_guide) continue;
            if ($f['situation'] === 'editadas' && !$e->summary['coordinationEdits']) continue;

            if ($e->date >= $today) $upcoming[] = $e; else $past[] = $e;
        }

        $this->view->filters = $f;
        $this->view->today = $today;
        $this->view->upcoming = array_reverse($upcoming);
        $this->view->past = $past;
        $this->view->options = $Assessments->filterOptions();

        $this->render('assessments/index', 'AdminLayout');
    }


    public function exam()
    {
        $Assessments = Container::getModel('Admin\\Assessments');
        $exam = $Assessments->exam((int) ($_GET['id'] ?? 0));

        if (!$exam) {
            header('Location: /admin/avaliacoes');
            return;
        }

        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');
        $rule = $Gradebook->examRule($exam);
        $entries = GradeHistory::entries($Assessments->historyRows([$exam->id])[(int) $exam->id] ?? []);

        $students = $Gradebook->students($exam->id);
        foreach ($students as $s) $s->eligible = Gradebook::recoveryEligible($s, $exam, $rule);

        $requests = $Assessments->requests($exam->id);
        foreach ($requests as $r) $r->answered = GradeHistory::answered($r->created_at, $entries);

        $this->view->exam = $exam;
        $this->view->students = $students;
        $this->view->history = $entries;
        $this->view->summary = GradeHistory::summary($entries);
        $this->view->requests = $requests;
        $this->view->passing = $rule['passing'];
        $this->view->teacherLink = self::teacherLink($exam);

        $this->render('assessments/exam', 'AdminLayout');
    }


    /**
     * A coordenação altera notas (POST JSON: exam, grades {matrícula: nota|null}, reason). Mesmas regras do professor
     * (valor da avaliação, recuperação só para quem ficou abaixo da média), em qualquer bimestre. O professor é avisado.
     */
    public function gradesSave()
    {
        if (($input = $this->input()) === null) return;

        $exam = Container::getModel('Admin\\Assessments')->exam((int) ($input['exam'] ?? 0));
        if (!$exam) return $this->json(['error' => 'avaliacao-inexistente'], 404);

        $reason = trim((string) ($input['reason'] ?? ''));
        if (mb_strlen($reason) > 300) return $this->json(['error' => 'texto-muito-longo'], 422);

        $Gradebook = Container::getModel('TeacherStudent\\Gradebook');
        $students = $Gradebook->students($exam->id);
        $checked = Gradebook::validateGrades($exam, (array) ($input['grades'] ?? []), $students, $Gradebook->examRule($exam));
        if (isset($checked['error'])) return $this->json($checked, 422);

        // só o que mudou de fato (o professor é avisado de quantas notas)
        $current = [];
        foreach ($students as $s) $current[(int) $s->enrollment_id] = $s->grade === null ? null : round((float) $s->grade, 2);
        $changed = array_filter($checked['grades'], function ($grade, $enrollment) use ($current) {
            return ($current[$enrollment] ?? null) !== $grade;
        }, ARRAY_FILTER_USE_BOTH);

        if (!$changed) return $this->json(['changed' => 0]);

        $db = \App\Connection::getDb();
        try {
            $db->beginTransaction();
            $Gradebook->saveGrades($exam->id, $changed);
            $text = 'A coordenação alterou ' . count($changed) . (count($changed) === 1 ? ' nota' : ' notas') . ' da ' . self::examName($exam) . '.'
                . ($reason !== '' ? ' Motivo: ' . $reason : '');
            Container::getModel('Teacher\\Notification')->create($exam->teacher_id, 'nota_alterada', $text, self::teacherLink($exam), null, $this->adminId(), $exam->id);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Notas (coordenação): ' . $e->getMessage());
            return $this->json(['error' => 'falha-ao-salvar'], 500);
        }

        $this->json(['changed' => count($changed)]);
    }


    /**
     * Pede ao professor que corrija as notas (POST JSON: exam, text). Vai como notificação, ligada à avaliação.
     */
    public function request()
    {
        if (($input = $this->input()) === null) return;

        $exam = Container::getModel('Admin\\Assessments')->exam((int) ($input['exam'] ?? 0));
        if (!$exam) return $this->json(['error' => 'avaliacao-inexistente'], 404);

        $text = trim((string) ($input['text'] ?? ''));
        if ($text === '' || mb_strlen($text) > 400) return $this->json(['error' => 'texto-invalido'], 422);

        $id = Container::getModel('Teacher\\Notification')->create(
            $exam->teacher_id, 'nota_solicitacao', 'Notas da ' . self::examName($exam) . ': ' . $text,
            self::teacherLink($exam), null, $this->adminId(), $exam->id
        );

        $this->json(['id' => $id]);
    }
}
