<?php

namespace App\Controllers\Admin;

use MF\Controller\Action;
use MF\Model\Container;
use App\Models\Admin\PlanReview;
use App\Models\Teacher\Notification;
use App\Models\TeacherStudent\Lesson;

/**
 * Coordenação: página do professor na observabilidade com o planejamento (semana ou pendentes), o que foi registrado,
 * a sequência de cada turma e as ações de revisão (aprovar, pendência, editar) e de chamada de atenção.
 * Cada ação gera uma notificação para o professor (sininho), não um aviso no mural. Coordenador e Administrador podem tudo.
 */
class AdminTeacherReviewController extends Action
{

    const VIEWS = ['semana', 'aguardando', 'pendencia'];
    const TABS = ['resumo', 'planejamento', 'registros', 'notas', 'notificacoes', 'cadastro'];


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


    private static function validDate($value)
    {
        $d = \DateTime::createFromFormat('!Y-m-d', (string) $value);

        return $d && $d->format('Y-m-d') === $value;
    }


    private static function br($ymd)
    {
        return date('d/m', strtotime($ymd));
    }


    private static function planLink($date)
    {
        return '/portal-docente/diario?data=' . $date;
    }


    public function teacher()
    {
        $Review = Container::getModel('Admin\\PlanReview');
        $teacher = $Review->teacher((int) ($_GET['id'] ?? 0));

        if (!$teacher) {
            header('Location: /admin/observabilidade?aba=professores');
            return;
        }

        $tab = in_array($_GET['aba'] ?? '', self::TABS, true) ? $_GET['aba'] : 'resumo';
        $view = in_array($_GET['ver'] ?? '', self::VIEWS, true) ? $_GET['ver'] : 'semana';
        $base = self::validDate($_GET['semana'] ?? '') ? $_GET['semana'] : date('Y-m-d');
        $monday = date('Y-m-d', strtotime($base . ' -' . ((int) date('N', strtotime($base)) - 1) . ' days'));
        $sunday = date('Y-m-d', strtotime($monday . ' +6 days'));

        $assignments = $Review->assignments($teacher->id);
        $dcs = array_map(function ($a) { return (int) $a->dc; }, $assignments);

        // indicadores e sequência de cada turma (titular do Fund. 1: o dia da turma)
        $indicators = Container::getModel('Admin\\TeacherIndicators')->forTeachers([$teacher->id])[$teacher->id] ?? null;
        $units = $indicators ? $indicators['units'] : [];
        $homeroomClasses = [];
        foreach ($units as $u) if ($u['homeroom']) $homeroomClasses[] = $u['classId'];

        $this->view->teacher = $teacher;
        $this->view->tab = $tab;
        $this->view->view = $view;
        $this->view->monday = $monday;
        $this->view->sunday = $sunday;
        $this->view->assignments = $assignments;
        $this->view->units = $units;
        $this->view->indicators = $indicators;
        $this->view->sequenceEnabled = Container::getModel('TeacherStudent\\PlanSequence')->enabled();
        $this->view->counts = $Review->counts($teacher->id);
        $this->view->plans = [];
        $this->view->records = [];
        $this->view->lessons = [];
        $this->view->notifications = [];
        $this->view->teacherProfile = null;
        $this->view->subjectsThatTeacherTeaches = [];
        $this->view->assignment = null;
        $this->view->activities = Lesson::ACTIVITIES;

        if ($tab === 'planejamento') {
            $this->view->plans = $view === 'semana' ? $Review->plans($teacher->id, $monday, $sunday) : $Review->plans($teacher->id, null, null, $view);
            $this->view->records = $view === 'semana' ? $Review->records($dcs, $homeroomClasses, $monday, $sunday) : [];
        } elseif ($tab === 'registros') {
            $this->view->lessons = $Review->lessonRecords($dcs, $homeroomClasses, $monday, $sunday);
        } elseif ($tab === 'notificacoes') {
            $this->view->notifications = Container::getModel('Teacher\\Notification')->recent($teacher->id, 100);
        } elseif ($tab === 'cadastro') {
            $Teacher = Container::getModel('Teacher\\Teacher');
            $Teacher->__set('teacherId', $teacher->id);
            $profile = $Teacher->dataGeneral();
            $ClassDiscipline = Container::getModel('GeneralManagement\\ClassDiscipline');
            $ClassDiscipline->__set('fk_id_teacher', $teacher->id);

            $this->view->teacherProfile = $profile[0] ?? null;
            $this->view->subjectsThatTeacherTeaches = $ClassDiscipline->subjectsThatTeacherTeaches();
            $this->view->assignment = Container::getModel('Teacher\\TeacherAssignment')->forTeacher($teacher->id);
        }

        $this->render('observability/teacher', 'AdminLayout');
    }


    /**
     * Aprova ou abre pendência num plano (POST JSON: plan, action = aprovar|pendencia, note)
     */
    public function review()
    {
        if (($input = $this->input()) === null) return;

        $Review = Container::getModel('Admin\\PlanReview');
        $plan = $Review->find((int) ($input['plan'] ?? 0));
        if (!$plan) return $this->json(['error' => 'plano-inexistente'], 404);

        $action = (string) ($input['action'] ?? '');
        $note = trim((string) ($input['note'] ?? ''));

        if (!in_array($action, ['aprovar', 'pendencia'], true)) return $this->json(['error' => 'acao-invalida'], 422);
        if ($action === 'pendencia' && ($note === '' || mb_strlen($note) > 500)) return $this->json(['error' => 'nota-obrigatoria'], 422);
        if (mb_strlen($note) > 500) return $this->json(['error' => 'texto-muito-longo'], 422);

        $status = $action === 'aprovar' ? 'aprovado' : 'pendencia';
        $what = "{$plan->label} de " . self::br($plan->date) . " ({$plan->title})";
        $text = $status === 'aprovado'
            ? "Seu planejamento de {$what} foi aprovado." . ($note !== '' ? " {$note}" : '')
            : "Pendência no planejamento de {$what}: {$note}";

        $db = \App\Connection::getDb();
        try {
            $db->beginTransaction();
            $Review->review($plan->id, $status, $note, $this->adminId());
            Container::getModel('Teacher\\Notification')->create($plan->teacher_id, $status === 'aprovado' ? 'plano_aprovado' : 'plano_pendencia', $text, self::planLink($plan->date), $plan->id, $this->adminId());
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Revisão do plano: ' . $e->getMessage());
            return $this->json(['error' => 'falha-ao-salvar'], 500);
        }

        $this->json(['ok' => true, 'status' => $status, 'label' => PlanReview::STATUS[$status][0]]);
    }


    /**
     * Aprova vários planos do mesmo professor de uma vez, com uma notificação só (POST JSON: plans[])
     */
    public function approveMany()
    {
        if (($input = $this->input()) === null) return;

        $Review = Container::getModel('Admin\\PlanReview');
        $ids = array_values(array_unique(array_map('intval', (array) ($input['plans'] ?? []))));
        if (!$ids || count($ids) > 300) return $this->json(['error' => 'nenhum-plano'], 422);

        $plans = array_filter(array_map([$Review, 'find'], $ids));
        $teachers = array_unique(array_map(function ($p) { return (int) $p->teacher_id; }, $plans));
        if (count($plans) !== count($ids) || count($teachers) !== 1) return $this->json(['error' => 'planos-invalidos'], 422);

        $dates = array_map(function ($p) { return $p->date; }, $plans);
        $first = min($dates);
        $last = max($dates);
        $text = count($plans) . ' planejamento' . (count($plans) > 1 ? 's aprovados' : ' aprovado')
            . ($first === $last ? ' de ' . self::br($first) : ' de ' . self::br($first) . ' a ' . self::br($last)) . '.';

        $db = \App\Connection::getDb();
        try {
            $db->beginTransaction();
            foreach ($plans as $plan) $Review->review($plan->id, 'aprovado', null, $this->adminId());
            Container::getModel('Teacher\\Notification')->create(reset($teachers), 'plano_aprovado', $text, self::planLink($first), null, $this->adminId());
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Aprovação em lote: ' . $e->getMessage());
            return $this->json(['error' => 'falha-ao-salvar'], 500);
        }

        $this->json(['ok' => true, 'count' => count($plans)]);
    }


    /**
     * Coordenação edita o conteúdo do plano (POST JSON: plan, title, bnccCode, bnccSkill, objectives, development,
     * resources, assessment, homework, message?). Data e turma não mudam.
     */
    public function edit()
    {
        if (($input = $this->input()) === null) return;

        $Review = Container::getModel('Admin\\PlanReview');
        $plan = $Review->find((int) ($input['plan'] ?? 0));
        if (!$plan) return $this->json(['error' => 'plano-inexistente'], 404);

        $f = [];
        foreach (['title' => 160, 'bnccSkill' => 1000, 'objectives' => 2000, 'development' => 4000, 'resources' => 1000, 'assessment' => 1000, 'homework' => 1000, 'message' => 300] as $key => $max) {
            $f[$key] = trim((string) ($input[$key] ?? ''));
            if (mb_strlen($f[$key]) > $max) return $this->json(['error' => 'texto-muito-longo'], 422);
        }
        if ($f['title'] === '') return $this->json(['error' => 'titulo-obrigatorio'], 422);

        $f['bnccCode'] = strtoupper(preg_replace('/\s+/', '', (string) ($input['bnccCode'] ?? '')));
        if ($f['bnccCode'] !== '' && !preg_match(Lesson::BNCC_CODE, $f['bnccCode'])) return $this->json(['error' => 'codigo-bncc-invalido'], 422);
        // a mesma regra do professor: uma habilidade da matéria do plano, do ano/segmento da turma
        $Bncc = Container::getModel('TeacherStudent\\Bncc');
        if ($f['bnccCode'] !== '' && !$Bncc->belongsToAny($f['bnccCode'], $Bncc->contexts([$plan->discipline_class_id]))) {
            return $this->json(['error' => 'bncc-de-outra-materia'], 422);
        }

        $text = "A coordenação editou seu planejamento de {$plan->label} de " . self::br($plan->date) . '.' . ($f['message'] !== '' ? " {$f['message']}" : '');

        $db = \App\Connection::getDb();
        try {
            $db->beginTransaction();
            $Review->updateContent($plan->id, $f);
            Container::getModel('Teacher\\Notification')->create($plan->teacher_id, 'plano_editado', $text, self::planLink($plan->date), $plan->id, $this->adminId());
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Edição do plano pela coordenação: ' . $e->getMessage());
            return $this->json(['error' => 'falha-ao-salvar'], 500);
        }

        $this->json(['ok' => true]);
    }


    /**
     * Chamada de atenção: notificação para o professor (POST JSON: teacher, type, text)
     */
    public function notify()
    {
        if (($input = $this->input()) === null) return;

        $Review = Container::getModel('Admin\\PlanReview');
        $teacher = $Review->teacher((int) ($input['teacher'] ?? 0));
        if (!$teacher) return $this->json(['error' => 'professor-inexistente'], 404);

        $type = (string) ($input['type'] ?? '');
        $text = trim((string) ($input['text'] ?? ''));
        if (!in_array($type, Notification::ATTENTION, true)) return $this->json(['error' => 'tipo-invalido'], 422);
        if ($text === '' || mb_strlen($text) > 500) return $this->json(['error' => 'texto-invalido'], 422);

        $link = in_array($type, ['atraso_planejamento', 'atraso_registro'], true) ? '/portal-docente/diario' : ($type === 'atraso_notas' ? '/portal-docente/notas' : null);
        $id = Container::getModel('Teacher\\Notification')->create($teacher->id, $type, $text, $link, null, $this->adminId());

        $this->json(['ok' => true, 'id' => $id]);
    }
}
