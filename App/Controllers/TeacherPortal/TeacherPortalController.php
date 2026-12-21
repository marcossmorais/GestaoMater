<?php

namespace App\Controllers\TeacherPortal;

use MF\Controller\Action;
use MF\Model\Container;
use App\Tools\Tools;
use App\Tools\Audit;

class TeacherPortalController extends Action
{

    public function index()
    {

        $this->render("index/login", "SimpleLayout", "teacherPortal");
    }


    public function auth()
    {

        // com o Clerk ativo o login por nome + código fica desligado
        if (\App\Auth\Clerk::enabled()) {
            header('Location: /portal-docente');
            return;
        }

        // muitos erros seguidos deste IP: espera a janela passar (App/Tools/RateLimit.php)
        if (\App\Auth\PortalAccount::tooManyFailures('docente')) {
            header('Location: /portal-docente?error=muitas-tentativas');
            return;
        }

        $Teacher = Container::getModel('Teacher\\Teacher');
        $Tool = new Tools();

        $accessCode = is_string($_POST['accessCode'] ?? null) ? $_POST['accessCode'] : '';
        $name = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';

        $Teacher->__set('accessCode', preg_replace('/\D/', '', $accessCode) ?: '0');
        $Teacher->__set('name', $name);

        $auth = $Teacher->login();
        $account_status = $Teacher->accountStatus();

        if (count($auth) != 1) {

            \App\Auth\PortalAccount::logFailure('docente', 'dados-incorretos');
            header('Location: /portal-docente?error=dados-incorretos');
        } else {

            if ($account_status[0]->account_status == 1) {

                \App\Auth\PortalAccount::open('docente', [
                    'id' => $auth[0]->teacher_id,
                    'name' => $auth[0]->teacher_name,
                    'profilePhoto' => $auth[0]->teacher_photo,
                    'hierarchyFunction' => $auth[0]->hierarchy_function
                ]);

                session_cache_expire(60);

                header('Location: /portal-docente/home');
            } else {

                \App\Auth\PortalAccount::logFailure('docente', 'conta-desativada');
                header("Location: /portal-docente?error=conta-desativada");
            }
        }
    }


    public function home()
    {

        $Settings = Container::getModel('Admin\\Settings');
        $SchoolTerm = Container::getModel('GeneralManagement\\SchoolTerm');
        $Attendance = Container::getModel('TeacherStudent\\Attendance');
        $Dashboard = Container::getModel('Teacher\\TeacherDashboard');

        if (!isset($_SESSION)) session_start();

        $teacherId = (int) $_SESSION['Teacher']['id'];
        $openUnits = $this->openUnits($Settings);
        $disciplineClasses = $Attendance->disciplineClassesByTeacher($teacherId);
        $rule = Container::getModel('Student\\StudentPerformance')->rule();

        // aulas de hoje; sem aula hoje (fim de semana, folga), mostra o próximo dia com aulas
        $today = (new \DateTime('now', new \DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
        $lessonsDate = $today;
        $lessons = $Dashboard->lessonsOn($teacherId, $today);
        for ($i = 1; !$lessons && $i <= 7; $i++) {
            $lessonsDate = date('Y-m-d', strtotime("$today +$i day"));
            $lessons = $Dashboard->lessonsOn($teacherId, $lessonsDate);
        }

        $this->view->SchoolTermActive = $SchoolTerm->active();
        $this->view->openUnits = $openUnits;
        $this->view->disciplineClasses = $disciplineClasses;
        $this->view->today = $today;
        $this->view->lessonsDate = $lessonsDate;
        $this->view->lessons = $lessons;
        $dcIds = array_map(function ($c) { return (int) $c->discipline_class_id; }, $disciplineClasses);
        $pending = $Dashboard->pending($dcIds, $openUnits, $teacherId);

        // Fund. 1: turmas em que é titular ou substituto hoje
        $homeroomRows = Container::getModel('TeacherStudent\\DailyAttendance')->homeroomClasses($teacherId);
        $homerooms = [];
        foreach ($homeroomRows as $h) {
            $homerooms[(int) $h->class_id] = $h->label . ' · ' . $h->course . ' · ' . $h->shift;
        }
        $pending['daily'] = Container::getModel('TeacherStudent\\DailyLog')->missing(array_keys($homerooms));

        // Frequência (chamada de hoje pendente): diária do titular + por disciplina (especialista / Fund. 2 / EM)
        $pending['attendance'] = [];
        if ((int) date('N', strtotime($today)) <= 5) {
            foreach ($homeroomRows as $h) {
                if ($h->done_today_at === null) {
                    $pending['attendance'][] = (object) [
                        'kind' => 'daily',
                        'class_id' => (int) $h->class_id,
                        'label' => $h->label . ' · ' . $h->course . ' · ' . $h->shift,
                        'detail' => 'Chamada diária de hoje ainda não registrada',
                        'url' => '/portal-docente/turma?id=' . (int) $h->class_id . '&ver=chamada',
                    ];
                }
            }
            if ($lessonsDate === $today) {
                $seenAtt = [];
                foreach ($lessons as $l) {
                    $dcId = (int) $l->discipline_class_id;
                    if ($l->attendance_at || isset($homerooms[(int) $l->class_id]) || isset($seenAtt[$dcId])) continue;
                    $seenAtt[$dcId] = true;
                    $pending['attendance'][] = (object) [
                        'kind' => 'discipline',
                        'discipline_class_id' => $dcId,
                        'label' => $l->label . ' · ' . $l->discipline,
                        'detail' => 'Aula de hoje (' . $l->start . '–' . $l->finish . ') sem chamada',
                        'url' => '/portal-docente/chamada?turma=' . $dcId,
                    ];
                }
            }
        }

        // Trava de planejamento sequencial (dias travados/em atraso até hoje) + dias atrasados do diário do dia
        $pending['locked'] = [];
        $Sequence = Container::getModel('TeacherStudent\\PlanSequence');
        if ($Sequence->enabled()) {
            $dailyIndex = [];
            foreach ($pending['daily'] as $d) $dailyIndex[(int) $d->class_id . ':' . $d->date] = true;

            foreach ($homeroomRows as $h) {
                $unit = $Sequence->unitForClass((int) $h->class_id);
                if (!$unit) continue;
                $st = $Sequence->status($unit, $today);
                if ($st['nextPlan'] && $st['nextPlan'] <= $today) {
                    $pending['locked'][] = (object) [
                        'kind' => 'homeroom',
                        'class_id' => (int) $h->class_id,
                        'label' => $h->label . ' · ' . $h->course . ' · ' . $h->shift,
                        'date' => $st['nextPlan'],
                        'url' => '/portal-docente/diario?data=' . $st['nextPlan'],
                    ];
                }
                foreach ($Sequence->pendingRecordDates($unit, $today) as $missingDate) {
                    if ($missingDate >= $today) continue;
                    $key = (int) $h->class_id . ':' . $missingDate;
                    if (isset($dailyIndex[$key])) continue;
                    $dailyIndex[$key] = true;
                    $pending['daily'][] = (object) ['class_id' => (int) $h->class_id, 'date' => $missingDate];
                }
            }
            usort($pending['daily'], function ($a, $b) { return strcmp($b->date, $a->date); });

            foreach ($disciplineClasses as $dc) {
                if (!empty($dc->is_homeroom)) continue;
                $unit = $Sequence->unitFor((int) $dc->discipline_class_id);
                if (!$unit) continue;
                $st = $Sequence->status($unit, $today);
                if ($st['nextPlan'] && $st['nextPlan'] <= $today) {
                    $pending['locked'][] = (object) [
                        'kind' => 'discipline',
                        'discipline_class_id' => (int) $dc->discipline_class_id,
                        'label' => $dc->series_acronym . ' ' . $dc->ballot . ' · ' . $dc->discipline_name,
                        'date' => $st['nextPlan'],
                        'url' => '/portal-docente/diario?turma=' . (int) $dc->discipline_class_id . '&data=' . $st['nextPlan'],
                    ];
                }
            }
        }

        // Atestados e justificativas pendentes dos alunos das turmas do professor
        $allClassIds = array_values(array_unique(array_merge(
            array_keys($homerooms),
            array_map(function ($c) { return (int) $c->class_id; }, $disciplineClasses)
        )));
        $pending['certificates'] = Container::getModel('Student\\StudentAttendance')->pendingForClasses($allClassIds);

        $this->view->pending = $pending;
        $this->view->homerooms = $homerooms;
        $this->view->atRisk = $Dashboard->atRisk($disciplineClasses, max($openUnits), $rule);
        $this->view->topAbsences = $Dashboard->topAbsences($disciplineClasses, max($openUnits));
        $this->view->charts = $Dashboard->charts($disciplineClasses, max($openUnits), $rule, $this->view->atRisk);
        $this->view->activity = $Dashboard->activity($dcIds);
        $this->view->rule = $rule;
        // avisos da coordenação para os professores: fixados, não lidos e últimos lidos (mantém o preview do mural na home)
        $allNotices = Container::getModel('TeacherStudent\\GeneralBoard')->forTeacher($teacherId);
        $activeNotices = array_values(array_filter($allNotices, function ($n) { return $n->pinned || !$n->read_by_me; }));
        if (count($activeNotices) < 2) {
            $seenNotices = array_flip(array_map(function ($n) { return (int) $n->id; }, $activeNotices));
            foreach ($allNotices as $n) {
                if (isset($seenNotices[(int) $n->id])) continue;
                $activeNotices[] = $n;
                if (count($activeNotices) >= 3) break;
            }
        }
        $this->view->notices = $activeNotices;

        $this->render('home', 'TeacherPortalLayout', 'teacherPortal');
    }


    /**
     * Turmas e chamada são a mesma tela: abre direto na última turma vista ou na aula de agora
     */
    public function teacherClasses()
    {

        if (!isset($_SESSION)) session_start();

        $teacherId = (int) $_SESSION['Teacher']['id'];
        $classes = Container::getModel('TeacherStudent\\Attendance')->disciplineClassesByTeacher($teacherId);
        // Fund. 1: turma do titular ou da substituição de hoje, mesmo sem disciplina dele nela
        $homerooms = Container::getModel('TeacherStudent\\DailyAttendance')->homeroomClasses($teacherId);

        if ($classes || $homerooms) {
            $classIds = array_values(array_unique(array_merge(
                array_map(function ($c) { return (int) $c->class_id; }, $homerooms),
                array_map(function ($c) { return (int) $c->class_id; }, $classes)
            )));
            $classId = (int) ($_SESSION['Teacher']['lastClass'] ?? 0);

            if (!in_array($classId, $classIds, true)) {
                $classId = $classIds[0];
                foreach (Container::getModel('Teacher\\TeacherDashboard')->lessonsOn($teacherId, date('Y-m-d')) as $lesson) {
                    if ($lesson->finish >= date('H:i') && in_array((int) $lesson->class_id, $classIds, true)) {
                        $classId = (int) $lesson->class_id;
                        break;
                    }
                }
            }

            // Turmas abre sempre na chamada
            header('Location: /portal-docente/turma?id=' . $classId . '&ver=chamada');
            return;
        }

        $this->view->teacherClasses = [];

        $this->render('management/pages/listClass', 'TeacherPortalLayout', 'teacherPortal');
    }


    public function seekTeacherClasses()
    {

        $Classe = Container::getModel('GeneralManagement\\Classe');
        $Teacher = Container::getModel('Teacher\\Teacher');

        $Classe->__set('fk_id_course', $_GET['course']);
        $Classe->__set('fk_id_shift', $_GET['shift']);
        $Classe->__set('fk_id_series', $_GET['series']);
        $Classe->__set('fk_id_series', $_GET['series']);

        if (!isset($_SESSION)) session_start();

        $Teacher->__set('teacherId', $_SESSION['Teacher']['id']);

        $this->view->teacherClasses = $Teacher->seekTeacherClasses($Classe);

        $this->render('management/components/classListing', 'SimpleLayout', 'teacherPortal');
    }


    public function settings()
    {

        $Teacher = Container::getModel('Teacher\\Teacher');

        if (!isset($_SESSION)) session_start();

        $Teacher->__set('teacherId', $_SESSION['Teacher']['id']);

        $this->view->Data = $Teacher->dataGeneral();
        $this->view->availableSex = $Teacher->availableSex();
        $this->view->pcd = $Teacher->pcd();
        $this->view->bloodType = $Teacher->availablebloodType();

        $this->render('settings', 'TeacherPortalLayout', 'teacherPortal');
    }


    public function updateTeacherPortal()
    {

        $Teacher = Container::getModel('Teacher\\Teacher');
        $Address =  Container::getModel('People\\Address');
        $Telephone = Container::getModel('People\Telephone');

        if (!isset($_SESSION)) session_start();

        // endereço e telefone são sempre os do próprio professor (antes vinham do navegador)
        $Teacher->__set('teacherId', $_SESSION['Teacher']['id']);
        $own = $Teacher->dataGeneral()[0] ?? null;
        if (!$own) {
            http_response_code(404);
            return;
        }
        // tudo validado no servidor: esses dados aparecem nas telas do admin
        $input = \App\Tools\ProfileInput::validate($_POST);
        if (isset($input['error'])) {
            http_response_code(422);
            header('Content-Type: application/json');
            echo json_encode(['error' => $input['error']]);
            return;
        }
        $data = $input['data'];

        // com Clerk ativo o e-mail é a identidade de login: só a secretaria altera; em qualquer modo, não permite duplicar
        if (\App\Auth\Clerk::enabled() && \App\Auth\PortalAccount::normalizeEmail($data['email']) !== \App\Auth\PortalAccount::normalizeEmail($own->email)) {
            Audit::log(\App\Connection::getDb(), 'NEGADO', 'professor', $own->id, 'alteração de e-mail de login');
            http_response_code(422);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Para alterar o e-mail de acesso, procure a secretaria.']);
            return;
        }

        if (\App\Auth\PortalAccount::emailInUse('docente', $data['email'], (int) $own->id)) {
            http_response_code(422);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Este e-mail já está em uso por outro professor.']);
            return;
        }

        $Address->__set('addressId', $own->address_id);
        $Address->__set('district', $data['district']);
        $Address->__set('address', $data['address']);
        $Address->__set('uf', $data['uf']);
        $Address->__set('county', $data['county']);
        $Address->__set('zipCode', $data['zipCode']);

        $Telephone->__set('telephoneId', $own->telephone_id);
        $Telephone->__set('telephoneNumber', $data['telephoneNumber']);

        $Teacher->__set('email', $data['email']);
        $Teacher->__set('accessCode', $data['accessCode']);
        $Teacher->__set('fk_id_blood_type', $data['bloodType']);
        $Teacher->__set('fk_id_pcd', $data['pcd']);
        $Teacher->__set('teacherId', $_SESSION['Teacher']['id']);

        $Telephone->update();
        $Address->update();
        $Teacher->updatePath();
    }


    public function studentBasedFinalAverage()
    {

        $Teacher = Container::getModel('Teacher\\Teacher');

        if (!isset($_SESSION)) session_start();

        $Teacher->__set('teacherId', $_SESSION['Teacher']['id']);

        echo json_encode($Teacher->studentBasedFinalAverage());
    }


    /**
     * Chamada rápida: todos começam presentes e o professor marca só quem faltou
     */
    /**
     * A chamada agora é uma aba da turma; mantém os links antigos (?turma=ID da turma/disciplina)
     */
    public function attendance()
    {

        if (!isset($_SESSION)) session_start();

        $disciplineClass = Container::getModel('TeacherStudent\\Attendance')->findForTeacher((int) ($_GET['turma'] ?? 0), $_SESSION['Teacher']['id']);

        header('Location: ' . ($disciplineClass
            ? '/portal-docente/turma?id=' . (int) $disciplineClass->class_id . '&ver=chamada&disciplina=' . (int) $disciplineClass->discipline_class_id
            : '/portal-docente/turmas?ver=chamada'));
    }


    /**
     * JSON com os alunos da turma/disciplina e as faltas já lançadas na unidade
     */
    public function attendanceStudents()
    {

        header('Content-Type: application/json');

        $Attendance = Container::getModel('TeacherStudent\\Attendance');
        $Settings = Container::getModel('Admin\\Settings');

        if (!isset($_SESSION)) session_start();

        $disciplineClassId = (int) ($_GET['disciplineClass'] ?? 0);
        $unity = (int) ($_GET['unity'] ?? 0);
        $date = trim($_GET['date'] ?? '') ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $openUnits = $this->openUnits($Settings);

        $disciplineClass = $Attendance->findForTeacher($disciplineClassId, $_SESSION['Teacher']['id']);

        if (!$disciplineClass) {
            http_response_code(403);
            echo json_encode(['error' => 'sem-permissao']);
            return;
        }

        // Fund. 1: o titular (ou substituto) usa a chamada diária; especialistas fazem chamada normal da própria disciplina
        if ($disciplineClass->stage === \App\Models\TeacherStudent\DailyAttendance::STAGE
            && Container::getModel('TeacherStudent\\DailyAttendance')->homeroomFor($_SESSION['Teacher']['id'], $disciplineClass->class_id) !== null) {
            http_response_code(422);
            echo json_encode(['error' => 'chamada-diaria']);
            return;
        }

        if (!in_array($unity, $openUnits, true)) $unity = max($openUnits);

        $MedicalCertificate = Container::getModel('TeacherStudent\\MedicalCertificate');
        $activeCertificates = $MedicalCertificate->getActiveCertificatesForClassAndDate($disciplineClass->class_id, $date);

        // chamada da disciplina já feita nesta data: abre com as faltas salvas, para corrigir
        $saved = $Attendance->savedAt($disciplineClassId, $date);
        $savedAbsent = $saved ? array_flip($saved->absent) : [];
        $savedHere = $saved && $saved->unity === $unity;

        $students = array_map(function ($s) use ($activeCertificates, $savedAbsent, $savedHere, $saved) {
            $cert = $activeCertificates[(int) $s->enrollment_id] ?? null;
            $absentOnDate = isset($savedAbsent[(int) $s->enrollment_id]);
            return [
                'id' => (int) $s->enrollment_id,
                'name' => $s->name,
                'photo' => $s->photo,
                // sem as faltas desta chamada: a tela soma de novo as que ficarem marcadas
                'totalLack' => max(0, (int) $s->total_lack - ($savedHere && $absentOnDate ? $saved->lessons : 0)),
                'absentOnDate' => $absentOnDate,
                'hasCertificate' => $cert !== null,
                'certificateReason' => $cert ? $cert->motivo : null,
                'certificateDoctor' => $cert ? $cert->medico_nome : null,
                'certificateDates' => $cert ? ($cert->data_inicio_fmt . ' até ' . $cert->data_fim_fmt) : null,
            ];
        }, $Attendance->students($disciplineClassId, $unity));

        echo json_encode([
            'unity' => $unity,
            'date' => $date,
            'doneTodayAt' => $saved ? $saved->saved_at : null,
            'saved' => $saved ? [
                'unity' => $saved->unity,
                'lessons' => $saved->lessons,
                'absent' => $saved->absent,
                'corrected' => $saved->corrected,
            ] : null,
            'students' => $students,
        ]);
    }


    /**
     * Salva a chamada (POST JSON: disciplineClass, unity, date, lessons, absent[], disciplineClasses[]?)
     *
     * disciplineClasses: nos Anos Iniciais, o polivalente marca em quais disciplinas da mesma turma a chamada vale.
     */
    public function attendanceSave()
    {

        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'metodo-invalido']);
            return;
        }

        $Attendance = Container::getModel('TeacherStudent\\Attendance');
        $Settings = Container::getModel('Admin\\Settings');

        if (!isset($_SESSION)) session_start();

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $teacherId = (int) $_SESSION['Teacher']['id'];
        $disciplineClassId = (int) ($input['disciplineClass'] ?? 0);
        $unity = (int) ($input['unity'] ?? 0);
        $lessons = (int) ($input['lessons'] ?? 1);
        $date = is_string($input['date'] ?? null) ? trim($input['date']) : '';
        if ($date === '') $date = date('Y-m-d');

        $absent = array_values(array_unique(array_map('intval', (array) ($input['absent'] ?? []))));

        $targets = $this->editableTargets($Attendance, $teacherId, $disciplineClassId, $input['disciplineClasses'] ?? [], 'chamada');
        if ($targets === null) return;

        $disciplineClass = $targets[0];

        // Fund. 1: o titular (ou substituto) usa a chamada diária; especialistas lançam normalmente na própria disciplina
        if ($disciplineClass->stage === \App\Models\TeacherStudent\DailyAttendance::STAGE
            && Container::getModel('TeacherStudent\\DailyAttendance')->homeroomFor($teacherId, $disciplineClass->class_id) !== null) {
            http_response_code(422);
            echo json_encode(['error' => 'chamada-diaria']);
            return;
        }

        if (!in_array($unity, $this->openUnits($Settings), true)) {
            http_response_code(422);
            echo json_encode(['error' => 'unidade-fechada']);
            return;
        }

        if ($lessons < 1 || $lessons > 6) {
            http_response_code(422);
            echo json_encode(['error' => 'quantidade-aulas-invalida']);
            return;
        }

        // data da aula: até hoje e dentro do período letivo da turma (antes, data inválida virava hoje sem avisar)
        $dateError = self::lessonDateError($date, date('Y-m-d'), $Attendance->termRange($disciplineClass->class_id));
        if ($dateError) {
            http_response_code(422);
            echo json_encode(['error' => $dateError]);
            return;
        }

        // só aceita matrículas que são realmente da turma
        $enrolled = array_map(function ($s) { return (int) $s->enrollment_id; }, $Attendance->students($disciplineClassId, $unity));

        if (array_diff($absent, $enrolled)) {
            http_response_code(422);
            echo json_encode(['error' => 'aluno-fora-da-turma']);
            return;
        }

        $db = \App\Connection::getDb();
        $corrected = false;

        try {
            $db->beginTransaction();
            foreach ($targets as $target) {
                $saved = $Attendance->save($target->discipline_class_id, $unity, $teacherId, $lessons, $absent, count($enrolled) - count($absent), $date);
                if ((int) $target->discipline_class_id === $disciplineClassId) {
                    $id = $saved['id'];
                    $corrected = $saved['corrected'];
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Chamada: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'falha-ao-salvar']);
            return;
        }

        echo json_encode([
            'id' => $id,
            'present' => count($enrolled) - count($absent),
            'absent' => count($absent),
            'lessons' => $lessons,
            'disciplines' => array_map(function ($t) { return $t->discipline_name; }, $targets),
            'unity' => $unity,
            'date' => $date,
            'formattedDate' => date('d/m/Y', strtotime($date)),
            'savedAt' => date('H:i'),
            'corrected' => $corrected,
        ]);
    }


    /**
     * Data da aula da chamada por disciplina: null se vale, ou o código do erro.
     * Válida = YYYY-MM-DD real, até hoje e, se a turma tem período letivo, dentro dele.
     *
     * @param object|null $term start/finish (YYYY-MM-DD)
     */
    public static function lessonDateError($date, $today, $term)
    {

        $parts = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m) ? [(int) $m[2], (int) $m[3], (int) $m[1]] : null;

        if (!$parts || !checkdate($parts[0], $parts[1], $parts[2]) || $date > $today) return 'data-invalida';

        if ($term && ($date < $term->start || $date > $term->finish)) return 'data-fora-do-periodo';

        return null;
    }


    /**
     * Turmas/disciplinas em que o lançamento vale (a principal primeiro). Todas precisam ser editáveis pelo professor;
     * mais de uma só nos Anos Iniciais e na mesma turma. Se negar, responde 403, audita e retorna null.
     *
     * @return array|null
     */
    private function editableTargets($Attendance, $teacherId, $disciplineClassId, $extraIds, $entity)
    {

        $ids = array_values(array_unique(array_merge([(int) $disciplineClassId], array_map('intval', (array) $extraIds))));

        $main = $Attendance->findForTeacher($disciplineClassId, $teacherId);
        $targets = [];

        foreach ($ids as $id) {
            $row = $Attendance->findForTeacher($id, $teacherId);
            if (!$row || !$main || $row->class_id !== $main->class_id) {
                $targets = null;
                break;
            }
            $targets[] = $row;
        }

        if (!$main || $targets === null || (count($targets) > 1 && $main->stage !== 'iniciais')) {
            Audit::log(\App\Connection::getDb(), 'NEGADO', $entity, $disciplineClassId, ['disciplineClasses' => $ids]);
            http_response_code(403);
            echo json_encode(['error' => 'sem-permissao']);
            return null;
        }

        return $targets;
    }


    /**
     * Fund. 1: data válida (YYYY-MM-DD, até hoje), ou hoje
     */
    private function attendanceDate($value)
    {
        $date = trim((string) $value);
        return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) && $date <= date('Y-m-d')) ? $date : date('Y-m-d');
    }


    /**
     * Fund. 1: JSON com os alunos da turma, os dias de falta no bimestre e quem já faltou na data (só o titular)
     */
    public function dailyAttendanceStudents()
    {

        header('Content-Type: application/json');

        if (!isset($_SESSION)) session_start();

        $Daily = Container::getModel('TeacherStudent\\DailyAttendance');
        $classId = (int) ($_GET['classId'] ?? 0);
        $date = $this->attendanceDate($_GET['date'] ?? '');
        $openUnits = $this->openUnits(Container::getModel('Admin\\Settings'));
        $unity = (int) ($_GET['unity'] ?? 0);
        if (!in_array($unity, $openUnits, true)) $unity = max($openUnits);

        $class = $Daily->homeroomFor($_SESSION['Teacher']['id'], $classId);
        if (!$class) {
            http_response_code(403);
            echo json_encode(['error' => 'sem-permissao']);
            return;
        }

        // substituto: só nas datas do período
        if (!$Daily->covers($class, $date)) {
            http_response_code(403);
            echo json_encode(['error' => 'fora-da-substituicao', 'from' => $class->substitute_from, 'until' => $class->substitute_until]);
            return;
        }

        $certificates = Container::getModel('TeacherStudent\\MedicalCertificate')->getActiveCertificatesForClassAndDate($classId, $date);

        $students = array_map(function ($s) use ($certificates) {
            $cert = $certificates[(int) $s->enrollment_id] ?? null;
            return [
                'id' => (int) $s->enrollment_id,
                'name' => $s->name,
                'photo' => $s->photo,
                'totalLack' => (int) $s->absent_days,
                'absentOnDate' => (bool) $s->absent_on_date,
                'hasCertificate' => $cert !== null,
                'certificateReason' => $cert ? $cert->motivo : null,
                'certificateDoctor' => $cert ? $cert->medico_nome : null,
                'certificateDates' => $cert ? ($cert->data_inicio_fmt . ' até ' . $cert->data_fim_fmt) : null,
            ];
        }, $Daily->students($classId, $unity, $date));

        echo json_encode([
            'unity' => $unity,
            'date' => $date,
            'doneTodayAt' => $Daily->doneAt($classId, $date),
            'students' => $students,
        ]);
    }


    /**
     * Fund. 1: grava a chamada do dia (POST JSON: classId, unity, date, absent[]). Só o titular; de novo no mesmo dia corrige.
     */
    public function dailyAttendanceSave()
    {

        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'metodo-invalido']);
            return;
        }

        if (!isset($_SESSION)) session_start();

        $Daily = Container::getModel('TeacherStudent\\DailyAttendance');
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $teacherId = (int) $_SESSION['Teacher']['id'];
        $classId = (int) ($input['classId'] ?? 0);
        $unity = (int) ($input['unity'] ?? 0);
        $date = $this->attendanceDate($input['date'] ?? '');
        $absent = array_values(array_unique(array_map('intval', (array) ($input['absent'] ?? []))));

        $class = $Daily->homeroomFor($teacherId, $classId);
        if (!$class) {
            Audit::log(\App\Connection::getDb(), 'NEGADO', 'chamada_diaria', $classId, ['data' => $date]);
            http_response_code(403);
            echo json_encode(['error' => 'sem-permissao']);
            return;
        }

        // substituto: só nas datas do período
        if (!$Daily->covers($class, $date)) {
            Audit::log(\App\Connection::getDb(), 'NEGADO', 'chamada_diaria', $classId, ['data' => $date, 'motivo' => 'fora da substituição']);
            http_response_code(403);
            echo json_encode(['error' => 'fora-da-substituicao', 'from' => $class->substitute_from, 'until' => $class->substitute_until]);
            return;
        }

        if (!in_array($unity, $this->openUnits(Container::getModel('Admin\\Settings')), true)) {
            http_response_code(422);
            echo json_encode(['error' => 'unidade-fechada']);
            return;
        }

        // só aceita matrículas que são realmente da turma
        $enrolled = array_map(function ($s) { return (int) $s->enrollment_id; }, $Daily->students($classId, $unity, $date));

        if (array_diff($absent, $enrolled)) {
            http_response_code(422);
            echo json_encode(['error' => 'aluno-fora-da-turma']);
            return;
        }

        $corrected = $Daily->doneAt($classId, $date) !== null;

        try {
            $id = $Daily->save($classId, $unity, $teacherId, $absent, count($enrolled) - count($absent), $date);
        } catch (\Throwable $e) {
            error_log('Chamada diária: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'falha-ao-salvar']);
            return;
        }

        echo json_encode([
            'id' => $id,
            'daily' => true,
            'corrected' => $corrected,
            'present' => count($enrolled) - count($absent),
            'absent' => count($absent),
            'lessons' => 1,
            'disciplines' => [],
            'unity' => $unity,
            'date' => $date,
            'formattedDate' => date('d/m/Y', strtotime($date)),
            'savedAt' => date('H:i'),
        ]);
    }


    /**
     * Diário de aula: habilidade BNCC, observação, atividades e exceções
     */
    /**
     * Fund. 1: grava o diário do dia da turma (POST JSON: classId, date, text, codes[]). Só o titular; de novo no mesmo dia corrige.
     */
    public function dailyLogSave()
    {

        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'metodo-invalido']);
            return;
        }

        if (!isset($_SESSION)) session_start();

        $DailyLog = Container::getModel('TeacherStudent\\DailyLog');
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $teacherId = (int) $_SESSION['Teacher']['id'];
        $classId = (int) ($input['classId'] ?? 0);
        $date = trim((string) ($input['date'] ?? ''));

        $Daily = Container::getModel('TeacherStudent\\DailyAttendance');
        $class = $Daily->homeroomFor($teacherId, $classId);
        if (!$class) {
            Audit::log(\App\Connection::getDb(), 'NEGADO', 'diario_dia', $classId, ['data' => $date]);
            http_response_code(403);
            echo json_encode(['error' => 'sem-permissao']);
            return;
        }

        // substituto: só nas datas do período
        if (!$Daily->covers($class, $date)) {
            Audit::log(\App\Connection::getDb(), 'NEGADO', 'diario_dia', $classId, ['data' => $date, 'motivo' => 'fora da substituição']);
            http_response_code(403);
            echo json_encode(['error' => 'fora-da-substituicao', 'from' => $class->substitute_from, 'until' => $class->substitute_until]);
            return;
        }

        $fail = function ($error) {
            http_response_code(422);
            echo json_encode(['error' => $error]);
        };

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date) || $date > date('Y-m-d')) return $fail('data-invalida');

        // Fund. 1: o diário do dia não bloqueia o salvamento (os dias pendentes aparecem no aviso da tela)

        $text = trim(str_replace("\r\n", "\n", (string) ($input['text'] ?? '')));
        if ($text === '') return $fail('diario-vazio');
        if (mb_strlen($text) > \App\Models\TeacherStudent\DailyLog::MAX_TEXT) return $fail('texto-muito-longo');

        $codes = [];
        foreach ((array) ($input['codes'] ?? []) as $code) {
            $code = strtoupper(preg_replace('/\s+/', '', (string) $code));
            if (!preg_match(\App\Models\TeacherStudent\Lesson::BNCC_CODE, $code)) return $fail('codigo-bncc-invalido');
            $codes[$code] = $code;
        }
        if (count($codes) > \App\Models\TeacherStudent\DailyLog::MAX_CODES) return $fail('codigos-demais');
        // cada habilidade tem de ser de uma disciplina do titular, do ano da turma
        $Bncc = Container::getModel('TeacherStudent\\Bncc');
        $homeroomDisciplines = $Bncc->homeroomDisciplineNames($classId);
        foreach ($codes as $code) {
            if (!$Bncc->belongs($code, \App\Models\TeacherStudent\DailyAttendance::STAGE, (int) $class->series_acronym, $homeroomDisciplines)) return $fail('bncc-de-outra-materia');
        }

        $corrected = $DailyLog->find($classId, $date) !== null;

        try {
            $id = $DailyLog->save($classId, $teacherId, $date, $text, array_values($codes));
        } catch (\Throwable $e) {
            error_log('Diário do dia: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'falha-ao-salvar']);
            return;
        }

        echo json_encode(['id' => $id, 'date' => $date, 'corrected' => $corrected]);
    }


    /**
     * Fund. 1: busca BNCC do diário do dia, em todos os componentes do ano da turma (só o titular)
     */
    public function dailyLogBncc()
    {

        header('Content-Type: application/json');

        if (!isset($_SESSION)) session_start();

        $class = Container::getModel('TeacherStudent\\DailyAttendance')->homeroomFor($_SESSION['Teacher']['id'], (int) ($_GET['turma'] ?? 0));

        if (!$class) {
            http_response_code(403);
            echo json_encode(['error' => 'sem-permissao']);
            return;
        }

        $query = mb_substr((string) ($_GET['q'] ?? ''), 0, 80);
        // só as habilidades das disciplinas do titular, do ano da turma
        $Bncc = Container::getModel('TeacherStudent\\Bncc');
        $skills = $Bncc->search($query, \App\Models\TeacherStudent\DailyAttendance::STAGE, (int) $class->series_acronym, $Bncc->homeroomDisciplineNames($class->class_id));

        echo json_encode(['skills' => $skills], JSON_UNESCAPED_UNICODE);
    }


    /**
     * Notificações da coordenação (revisão do planejamento, chamada de atenção); abrir a página marca todas como lidas
     */
    public function notifications()
    {

        if (!isset($_SESSION)) session_start();

        $Notification = Container::getModel('Teacher\\Notification');
        $teacherId = (int) $_SESSION['Teacher']['id'];

        $this->view->notifications = $Notification->recent($teacherId, 100);
        $Notification->markAllRead($teacherId);

        $this->render('notifications', 'TeacherPortalLayout', 'teacherPortal');
    }


    public function lessons()
    {

        $Attendance = Container::getModel('TeacherStudent\\Attendance');
        $Lesson = Container::getModel('TeacherStudent\\Lesson');

        if (!isset($_SESSION)) session_start();

        $classes = $Attendance->disciplineClassesByTeacher($_SESSION['Teacher']['id']);

        $this->view->disciplineClasses = $classes;
        $this->view->activities = \App\Models\TeacherStudent\Lesson::ACTIVITIES;
        $this->view->teachers = $Lesson->teachers();
        $this->view->classDisciplines = $Lesson->classDisciplines(array_unique(array_map(function ($c) { return $c->class_id; }, $classes)));
        $this->view->pageTab = ($_GET['aba'] ?? '') === 'horario' ? 'horario' : 'planejamento';
        // Fund. 1: o titular registra o diário do dia na página da turma
        $this->view->homerooms = Container::getModel('TeacherStudent\\DailyAttendance')->homeroomClasses((int) $_SESSION['Teacher']['id']);

        // quadro de horários semanal do professor: agrupado por dia (2=Segunda ... 6=Sexta)
        $schedule = Container::getModel('GeneralManagement\\ClassSchedule')->getScheduleByTeacher((int) $_SESSION['Teacher']['id']);
        $scheduleByDay = array_fill(2, 5, []);
        foreach ($schedule as $slot) $scheduleByDay[$slot->dia_semana][] = $slot;

        $this->view->scheduleByDay = $scheduleByDay;
        $this->view->totalClasses = count($schedule);
        $this->view->dayNames = \App\Models\GeneralManagement\ClassSchedule::dayNames();
        $this->view->shortDayNames = \App\Models\GeneralManagement\ClassSchedule::shortDayNames();

        // Previsão da semana no Horário: avaliações marcadas e eventos do cronograma escolar (escola + turmas do professor)
        $tz = new \DateTimeZone('America/Sao_Paulo');
        $now = new \DateTime('now', $tz);
        $wd = (int) $now->format('N');
        $monday = (clone $now)->modify($wd > 5 ? 'next monday' : 'monday this week');
        $weekFrom = $monday->format('Y-m-d');
        $weekTo = (clone $monday)->modify('+4 day')->format('Y-m-d');

        $weekExamsByDay = array_fill(2, 5, []);
        $weekEventsByDay = array_fill(2, 5, []);

        $dcMap = [];
        $teacherClassIds = [];
        foreach ($classes as $c) {
            $dcMap[(int) $c->discipline_class_id] = $c;
            $teacherClassIds[(int) $c->class_id] = true;
        }
        foreach ($this->view->homerooms as $h) {
            $teacherClassIds[(int) $h->class_id] = true;
        }

        if ($dcMap) {
            foreach (Container::getModel('TeacherStudent\\LessonPlan')->examsBetween(array_keys($dcMap), $weekFrom, $weekTo) as $ex) {
                $dayIso = (int) date('N', strtotime($ex->date));
                if ($dayIso < 1 || $dayIso > 5) continue;
                $dc = $dcMap[(int) $ex->discipline_class_id] ?? null;
                $ex->discipline = $dc ? $dc->discipline_name : '';
                $ex->class_label = $dc ? ($dc->series_acronym . ' ' . $dc->ballot) : '';
                $weekExamsByDay[$dayIso + 1][] = $ex;
            }
        }

        foreach (Container::getModel('GeneralManagement\\SchoolCalendar')->between($weekFrom, $weekTo) as $ev) {
            if ($ev->class_id !== null && !isset($teacherClassIds[(int) $ev->class_id])) continue;
            for ($d = 2; $d <= 6; $d++) {
                $dayStr = (clone $monday)->modify('+' . ($d - 2) . ' day')->format('Y-m-d');
                if ($dayStr >= $ev->start && $dayStr <= $ev->finish) {
                    $weekEventsByDay[$d][] = $ev;
                }
            }
        }

        $this->view->weekExamsByDay = $weekExamsByDay;
        $this->view->weekEventsByDay = $weekEventsByDay;

        $this->render('lessons', 'TeacherPortalLayout', 'teacherPortal');
    }


    /**
     * Salva a aula (POST JSON: disciplineClass, disciplineClasses[]?, date, bnccCode, bnccSkill, notes, activities[],
     * substitute?, taughtDisciplineClass?, reason?, plan?)
     */
    public function lessonSave()
    {

        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'metodo-invalido']);
            return;
        }

        $Attendance = Container::getModel('TeacherStudent\\Attendance');
        $Lesson = Container::getModel('TeacherStudent\\Lesson');

        if (!isset($_SESSION)) session_start();

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $teacherId = (int) $_SESSION['Teacher']['id'];

        $targets = $this->editableTargets($Attendance, $teacherId, (int) ($input['disciplineClass'] ?? 0), $input['disciplineClasses'] ?? [], 'aula');
        if ($targets === null) return;

        $fail = function ($error) {
            http_response_code(422);
            echo json_encode(['error' => $error]);
        };

        $date = trim($input['date'] ?? '') ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) return $fail('data-invalida');

        // sequência: só registra dia planejado, na ordem
        $Sequence = Container::getModel('TeacherStudent\\PlanSequence');
        foreach ($targets as $target) {
            if ($this->recordBlocked($Sequence->unitFor($target->discipline_class_id), $date)) return;
        }

        $bnccCode = strtoupper(preg_replace('/\s+/', '', (string) ($input['bnccCode'] ?? '')));
        if ($bnccCode !== '' && !preg_match(\App\Models\TeacherStudent\Lesson::BNCC_CODE, $bnccCode)) return $fail('codigo-bncc-invalido');
        // a habilidade é da disciplina (de uma delas, se a aula vale para várias) e do ano/segmento da turma
        if ($bnccCode !== '' && !Container::getModel('TeacherStudent\\Bncc')->belongsToAny($bnccCode, $targets)) return $fail('bncc-de-outra-materia');

        $bnccSkill = trim((string) ($input['bnccSkill'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        if (mb_strlen($bnccSkill) > 1000 || mb_strlen($notes) > 2000) return $fail('texto-muito-longo');

        $activities = array_values(array_unique(array_filter((array) ($input['activities'] ?? []), 'is_string')));
        if (array_diff($activities, array_keys(\App\Models\TeacherStudent\Lesson::ACTIVITIES))) return $fail('atividade-invalida');

        if ($bnccCode === '' && $bnccSkill === '' && $notes === '' && !$activities) return $fail('aula-vazia');

        // exceções: substituto e/ou matéria trocada, sempre com motivo
        $substituteId = (int) ($input['substitute'] ?? 0);
        $taughtId = (int) ($input['taughtDisciplineClass'] ?? 0);
        $reason = trim((string) ($input['reason'] ?? ''));

        if ($substituteId && ($substituteId === $teacherId || !$Lesson->teacherExists($substituteId))) return $fail('substituto-invalido');

        if ($taughtId) {
            $taught = $Lesson->disciplineClass($taughtId);
            if (!$taught || $taught->class_id !== $targets[0]->class_id || $taughtId === (int) $targets[0]->discipline_class_id) return $fail('materia-invalida');
        }

        if (($substituteId || $taughtId) && ($reason === '' || mb_strlen($reason) > 255)) return $fail('motivo-obrigatorio');

        $db = \App\Connection::getDb();
        $ids = [];

        try {
            $db->beginTransaction();
            foreach ($targets as $target) {
                $ids[] = $Lesson->save([
                    'disciplineClassId' => $target->discipline_class_id,
                    'teacherId' => $teacherId,
                    'attendanceId' => $Lesson->attendanceFor($target->discipline_class_id, $date, $teacherId),
                    'date' => $date,
                    'bnccCode' => $bnccCode,
                    'bnccSkill' => $bnccSkill,
                    'notes' => $notes,
                    'activities' => $activities,
                    'substituteId' => $substituteId,
                    'taughtDisciplineClassId' => $taughtId,
                    'reason' => $reason,
                ]);
            }
            // aula dada a partir de um plano do próprio professor, na mesma turma/disciplina; sem plano escolhido (vindo
            // da chamada), liga ao plano do dia. Só liga: o conteúdo do plano não muda com o registro.
            $Plan = Container::getModel('TeacherStudent\\LessonPlan');
            $plan = $Plan->find((int) ($input['plan'] ?? 0));
            if ($plan && (int) $plan->teacher_id === $teacherId && (int) $plan->discipline_class_id === (int) $targets[0]->discipline_class_id) {
                $Plan->markGiven($plan->id, $ids[0]);
            } elseif (!$plan && ($open = $Plan->openFor($teacherId, $targets[0]->discipline_class_id, $date))) {
                $Plan->markGiven($open, $ids[0]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Diário: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'falha-ao-salvar']);
            return;
        }

        echo json_encode([
            'ids' => $ids,
            'disciplines' => array_map(function ($t) { return $t->discipline_name; }, $targets),
            'formattedDate' => date('d/m/Y', strtotime($date)),
            'isoDate' => $date,
        ]);
    }


    /**
     * Regra da sequência para registrar a aula; se bloquear, responde 422 com o dia pendente e retorna true
     */
    private function recordBlocked($unit, $date)
    {
        $blocked = Container::getModel('TeacherStudent\\PlanSequence')->recordBlocker($unit, $date);
        if (!$blocked) return false;

        http_response_code(422);
        echo json_encode($blocked);
        return true;
    }


    /**
     * Unidades abertas para lançamento conforme a configuração (1 = só a 1ª, 2 = 1ª e 2ª, 3 = todas)
     *
     * @return int[]
     */
    /**
     * Habilidades da BNCC para a turma/disciplina do diário (?turma=ID&q=texto ou código)
     */
    public function bnccSearch()
    {
        header('Content-Type: application/json');

        if (!isset($_SESSION)) session_start();

        $id = (int) ($_GET['turma'] ?? 0);
        $class = null;
        foreach (Container::getModel('TeacherStudent\\Attendance')->disciplineClassesByTeacher($_SESSION['Teacher']['id']) as $c) {
            if ((int) $c->discipline_class_id === $id) $class = $c;
        }

        if (!$class) {
            http_response_code(403);
            echo json_encode(['error' => 'sem-permissao']);
            return;
        }

        $query = mb_substr((string) ($_GET['q'] ?? ''), 0, 80);
        $skills = Container::getModel('TeacherStudent\\Bncc')->search($query, $class->stage, (int) $class->series_acronym, $class->discipline_name);

        echo json_encode(['skills' => $skills], JSON_UNESCAPED_UNICODE);
    }


    private function openUnits($Settings)
    {

        $current = $Settings->unitControlCurrent();
        $max = isset($current[0]) ? max(1, min(4, (int) $current[0]->option_value)) : 1;

        return range(1, $max);
    }


    /**
     * O horário agora é uma aba de Planejamento e Horário; links antigos seguem funcionando
     */
    public function schedule()
    {
        header('Location: /portal-docente/diario?aba=horario');
    }


    public function exit()
    {

        \App\Auth\PortalAccount::close('docente');

        header('Location: /portal-docente' . (\App\Auth\Clerk::enabled() ? '?logout=1' : ''));
    }
}
