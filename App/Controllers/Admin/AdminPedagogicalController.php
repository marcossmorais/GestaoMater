<?php

namespace App\Controllers\Admin;

use MF\Controller\Action;
use MF\Model\Container;

/**
 * Admin: o que chega dos professores. Roteiros de avaliação enviados e solicitações de ocorrência.
 */
class AdminPedagogicalController extends Action
{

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


    public function index()
    {
        $tab = in_array($_GET['ver'] ?? '', ['ocorrencias', 'atestados', 'planos', 'notas'], true) ? $_GET['ver'] : 'ocorrencias';

        $this->view->tab = $tab;
        $this->view->counts = Container::getModel('Admin\\Inbox')->counts();
        $this->view->requests = $tab === 'ocorrencias' ? Container::getModel('TeacherStudent\\OccurrenceRequest')->queue() : [];
        $this->view->certificates = $tab === 'atestados' ? Container::getModel('Student\\StudentAttendance')->queue() : [];
        $this->view->waitingPlans = $tab === 'planos' ? Container::getModel('Admin\\PlanReview')->waitingByTeacher() : [];
        $this->view->gradeRequests = $tab === 'notas' ? Container::getModel('Admin\\Assessments')->pendingGradeRequests() : [];

        $this->render('pedagogical', 'AdminLayout');
    }


    public function guideSeen()
    {
        if (($input = $this->input()) === null) return;

        Container::getModel('TeacherStudent\\Gradebook')->markGuideSeen((int) ($input['id'] ?? 0));

        $this->json(['status' => 'success']);
    }


    /**
     * Atestado ou justificativa do aluno: aceitar abona as faltas do período; recusar pede o motivo
     */
    public function certificateAnswer()
    {
        if (($input = $this->input()) === null) return;

        $id = (int) ($input['id'] ?? 0);
        $answer = trim((string) ($input['answer'] ?? ''));

        if (mb_strlen($answer) > 255) return $this->json(['error' => 'texto-muito-longo'], 422);

        $Attendance = Container::getModel('Student\\StudentAttendance');

        if (!empty($input['accept'])) {
            $done = $Attendance->approve($id, $answer) !== null;
        } else {
            if ($answer === '') return $this->json(['error' => 'motivo-obrigatorio'], 422);
            $done = $Attendance->reject($id, $answer);
        }

        if (!$done) return $this->json(['error' => 'ja-analisada'], 409);

        $this->json(['status' => 'success']);
    }


    public function certificateFile()
    {
        $id = (int) ($_GET['id'] ?? 0);
        $file = Container::getModel('Student\\StudentAttendance')->privateFile($id);

        if (!$file) {
            http_response_code(404);
            echo 'Arquivo não encontrado.';
            return;
        }

        \App\Tools\Audit::log(\App\Connection::getDb(), 'DOWNLOAD', 'atestado_medico', $id);
        \App\Models\Student\StudentAttendance::sendFile($file);
    }


    public function requestAnswer()
    {
        if (($input = $this->input()) === null) return;

        $id = (int) ($input['id'] ?? 0);
        $answer = trim((string) ($input['answer'] ?? ''));

        if (mb_strlen($answer) > 255) return $this->json(['error' => 'texto-muito-longo'], 422);

        $Request = Container::getModel('TeacherStudent\\OccurrenceRequest');

        if (!empty($input['accept'])) {
            $done = $Request->accept($id, $answer, !empty($input['visible']), !empty($input['requireAck'])) !== null;
        } else {
            if ($answer === '') return $this->json(['error' => 'motivo-obrigatorio'], 422);
            $done = $Request->reject($id, $answer);
        }

        if (!$done) return $this->json(['error' => 'ja-analisada'], 409);

        $this->json(['status' => 'success']);
    }
}
