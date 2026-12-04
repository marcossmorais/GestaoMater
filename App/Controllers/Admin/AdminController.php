<?php

namespace App\Controllers\Admin;

use MF\Controller\Action;
use MF\Model\Container;
use App\Tools\Tools;

class AdminController extends Action
{
    public function index()
    {
        $this->render('index', 'SimpleLayout');
    }

    public function auth()
    {

        // com o Clerk ativo o login por nome + código fica desligado
        if (\App\Auth\Clerk::enabled()) {
            header('Location: /admin');
            return;
        }

        // muitos erros seguidos deste IP: espera a janela passar (App/Tools/RateLimit.php)
        if (\App\Auth\PortalAccount::tooManyFailures('admin')) {
            header('Location: /admin?error=muitas-tentativas');
            return;
        }

        $Admin = Container::getModel('Admin\\Admin');
        $Tool = new Tools();

        $accessCode = is_string($_POST['accessCode'] ?? null) ? $_POST['accessCode'] : '';
        $name = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';

        $Admin->__set('accessCode', preg_replace('/\D/', '', $accessCode) ?: '0');
        $Admin->__set('name', $name);

        $auth = $Admin->login();
        $account_status = $Admin->accountStatus();

        if (count($auth) != 1) {

            \App\Auth\PortalAccount::logFailure('admin', 'dados-incorretos');
            header('Location: /admin?error=dados-incorretos');

        } else {

            if ($account_status[0]->account_status == 1) {

                $adminName = explode(" ", $auth[0]->name);

                \App\Auth\PortalAccount::open('admin', [
                    'id' => $auth[0]->id,
                    'name' => implode(' ', array_slice($adminName, 0, 3)),
                    'profilePhoto' => $auth[0]->profile_photo,
                    'hierarchyFunction' => $auth[0]->hierarchy_function
                ]);

                header('Location: /admin/home');

            } else {

                \App\Auth\PortalAccount::logFailure('admin', 'conta-desativada');
                header("Location: /admin?error=conta-desativada");
            }
        }
    }


    public function adminRegistration()
    {

        if (session_status() === PHP_SESSION_NONE) session_start();

        if($_SESSION['Admin']['hierarchyFunction'] == 1){

        $Admin = Container::getModel('Admin\\Admin');
        $HierarchyFunction = Container::getModel('GeneralManagement\\HierarchyFunction');

        $this->view->availableSex = $Admin->availableSex();
        $this->view->pcd = $Admin->pcd();
        $this->view->bloodType = $Admin->availablebloodType();
        $this->view->listHierarchyFunction = $HierarchyFunction->listStateAdmin();

        $this->render('admin/adminRegistration', 'AdminLayout');

        }else{
            header('Location: /admin/home');
        }
    }


    public function home()
    {
        $today = date('Y-m-d');

        $Student = Container::getModel('Student\\Student');
        $Settings = Container::getModel('Admin\\Settings');
        $SchoolTerm = Container::getModel('GeneralManagement\\SchoolTerm');
        $Dashboard = Container::getModel('Admin\\Dashboard');
        $Observability = Container::getModel('Admin\\Observability');
        $Assessments = Container::getModel('Admin\\Assessments');

        $Exam = Container::getModel('TeacherStudent\\Exam');
        $Note = Container::getModel('TeacherStudent\\Note');
        $Lack = Container::getModel('TeacherStudent\\Lack');
        $ClasseWarning = Container::getModel('GeneralManagement\\ClasseWarning');
        $DisciplineAverage = Container::getModel('TeacherStudent\\DisciplineAverage');
        $Observation = Container::getModel('TeacherStudent\\Observation');

        $exams = $Assessments->exams([]);
        $pendingExams = \App\Models\Admin\Dashboard::pendingExams($exams, $today);

        $periods = $Observability->periods();
        $periodId = $periods ? (int) $periods[0]->id : 0;
        $summary = $periodId
            ? $Observability->summarize($Observability->collect($periodId), $Observability->rule(), null, $Observability->openUnits())
            : ['stages' => [], 'charts' => null, 'classes' => []];

        $riskClasses = $summary['charts']['classes'] ?? [];
        usort($riskClasses, function ($a, $b) {
            return ($b['atRisk'] <=> $a['atRisk']) ?: ($b['students'] <=> $a['students']);
        });

        $this->view->today = $today;
        $this->view->studentTotal = $Student->countActive();
        $this->view->unitControlCurrent = $Settings->unitControlCurrent();
        $this->view->SchoolTermActive = $SchoolTerm->active();
        $this->view->todayAttendance = $Dashboard->todayAttendance($today);
        $this->view->pendingExams = $pendingExams;
        $this->view->attention = $Dashboard->attentionList([], $pendingExams['items'], 6);
        $this->view->agenda = $Dashboard->agenda($today, $exams);
        $this->view->homeCharts = [
            'stages' => array_map(function ($s) {
                return ['key' => $s['key'], 'label' => $s['short'], 'full' => $s['label'], 'attendance' => $s['attendance'], 'students' => $s['students']];
            }, $summary['stages'] ?? []),
            'risk' => array_slice($riskClasses, 0, 8),
        ];

        $this->view->listExam = $Exam->readAll(40);
        $this->view->listNote = $Note->readAll(40);
        $this->view->listLack = $Lack->readAll(40);
        $this->view->listObservation = $Observation->readAll();
        $this->view->listDisciplineAverage = $DisciplineAverage->readAll();
        $this->view->listWarning = $ClasseWarning->readAll();

        $this->render('home', 'AdminLayout');
    }


    /**
     * Indicadores pesados do Painel (TeacherIndicators) carregados em paralelo para manter /admin/home < 1s.
     */
    public function homeIndicators()
    {
        $today = date('Y-m-d');
        $Dashboard = Container::getModel('Admin\\Dashboard');
        $TeacherIndicators = Container::getModel('Admin\\TeacherIndicators');
        $Assessments = Container::getModel('Admin\\Assessments');

        $teachers = $TeacherIndicators->forTeachers([], $today);
        $pendingExams = \App\Models\Admin\Dashboard::pendingExams($Assessments->exams([]), $today);

        header('Content-Type: application/json');
        echo json_encode([
            'planning' => \App\Models\Admin\Dashboard::planningOnTime($teachers),
            'attention' => $Dashboard->attentionList($teachers, $pendingExams['items'], 6),
        ], JSON_UNESCAPED_UNICODE);
    }


    /**
     * Busca global do topo do portal Admin (alunos, professores e turmas). Não registra o termo em log (LGPD).
     */
    public function globalSearch()
    {
        $q = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        $result = Container::getModel('Admin\\Search')->find($q);

        header('Content-Type: application/json');
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    }


    public function settings()
    {

        $Settings = Container::getModel('Admin\\Settings');
        $Admin = Container::getModel('Admin\\Admin');
        $HierarchyFunction = Container::getModel('GeneralManagement\\HierarchyFunction');

        if (session_status() === PHP_SESSION_NONE) session_start();

        $Admin->__set('id', $_SESSION['Admin']['id']);

        $this->view->unitControlList = $Settings->unitControlList();
        $this->view->unitControlCurrent = $Settings->unitControlCurrent();
        $this->view->currentStatusRematrium = $Settings->currentStatusRematrium();
        $this->view->registrationControlOptions = $Settings->registrationControlOptions();
        $this->view->planningLock = $Settings->planningLock();
        $this->view->data = $Admin->dataGeneral();
        $this->view->availableSex = $Admin->availableSex();
        $this->view->pcd = $Admin->pcd();
        $this->view->bloodType = $Admin->availablebloodType();
        $this->view->listHierarchyFunction = $HierarchyFunction->listStateAdmin();
        $this->view->modalType = 'data-and-config';
        $this->view->adminCurrentHierarchy = $_SESSION['Admin']['hierarchyFunction'];
        $this->view->accountStates = $Admin->accountStates();

        $this->render('settings', 'SimpleLayout');
    }


    public function adminUpdate()
    {

        $Admin = Container::getModel('Admin\\Admin');
        $Address =  Container::getModel('People\\Address');
        $Telephone = Container::getModel('People\Telephone');

        $Tool = new Tools();

        if (session_status() === PHP_SESSION_NONE) session_start();

        $isPrincipal = (int) ($_SESSION['Admin']['hierarchyFunction'] ?? 0) === 1;
        $ownId = (int) ($_SESSION['Admin']['id'] ?? 0);
        $targetId = (int) ($_POST['adminId'] ?? 0);

        if (!$isPrincipal && $targetId !== $ownId) {
            \App\Tools\Audit::log(\App\Connection::getDb(), 'NEGADO', 'administrador', $targetId ?: null, 'edição de outro administrador');
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Sem permissão para alterar este administrador.']);
            return;
        }

        $Admin->__set('id', $targetId);
        $current = $Admin->dataGeneral()[0] ?? null;
        if (!$current) {
            http_response_code(404);
            return;
        }

        if (\App\Auth\PortalAccount::emailInUse('admin', $_POST['email'] ?? '', $targetId)) {
            http_response_code(422);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Este e-mail já está em uso por outro administrador.']);
            return;
        }

        // endereço e telefone vêm do cadastro do próprio administrador (evita sobrescrever o de outra pessoa)
        $Address->__set('addressId', $current->address_id);
        $Address->__set('district', $_POST['district']);
        $Address->__set('address', $_POST['address']);
        $Address->__set('uf', $_POST['uf']);
        $Address->__set('county', $_POST['county']);
        $Address->__set('zipCode', $Tool->formatElement($_POST['zipCode']));

        $Telephone->__set('telephoneId', $current->telephone_id);
        $Telephone->__set('telephoneNumber', $Tool->formatElement($_POST['telephoneNumber']));

        // só o admin principal muda nível hierárquico ou situação de conta (e ninguém desativa a própria conta aberta)
        $hierarchy = $isPrincipal ? (int) ($_POST['hierarchyFunction'] ?? $current->hierarchy_function_id) : (int) $current->hierarchy_function_id;
        $accountState = ($isPrincipal && $targetId !== $ownId) ? (int) ($_POST['accountState'] ?? $current->account_state_id) : (int) $current->account_state_id;

        $Admin->__set('name', $_POST['name']);
        $Admin->__set('accessCode', $Tool->formatElement($_POST['accessCode']));
        $Admin->__set('birthDate', $_POST['birthDate']);
        $Admin->__set('cpf', $Tool->formatElement($_POST['cpf']));
        $Admin->__set('naturalness', $_POST['naturalness']);
        $Admin->__set('nationality', $_POST['nationality']);
        $Admin->__set('email', $_POST['email']);
        $Admin->__set('fk_id_sex', $_POST['sex']);
        $Admin->__set('fk_id_blood_type', $_POST['bloodType']);
        $Admin->__set('fk_id_pcd', $_POST['pcd']);
        $Admin->__set('fk_id_hierarchy_function', $hierarchy);
        $Admin->__set('id', $targetId);
        $Admin->__set('fk_id_account_state', $accountState);

        $Telephone->update();
        $Address->update();
        $Admin->update();
    }


    public function settingsUpdate()
    {

        if (session_status() === PHP_SESSION_NONE) session_start();

        if ((int) ($_SESSION['Admin']['hierarchyFunction'] ?? 0) !== 1) {
            \App\Tools\Audit::log(\App\Connection::getDb(), 'NEGADO', 'configuracao', 1, 'alteração de configurações gerais');
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Sem permissão para alterar as configurações.']);
            return;
        }

        $Settings = Container::getModel('Admin\\Settings');

        $Settings->__set('fk_id_control_unity', $_POST['controlUnity']);
        $Settings->__set('fk_id_control_rematrug', $_POST['controlRematrug']);

        $Settings->update();

        // trava do planejamento em sequência: liga/desliga e data a partir da qual vale
        if (isset($_POST['planningLock'])) {
            $since = (string) ($_POST['planningSince'] ?? '');
            $valid = \DateTime::createFromFormat('!Y-m-d', $since);
            $Settings->updatePlanningLock($_POST['planningLock'] === '1', $valid && $valid->format('Y-m-d') === $since ? $since : null);
        }
    }


    public function updateAdminProfilePicture()
    {

        if (session_status() === PHP_SESSION_NONE) session_start();

        $isPrincipal = (int) ($_SESSION['Admin']['hierarchyFunction'] ?? 0) === 1;
        $ownId = (int) ($_SESSION['Admin']['id'] ?? 0);
        $targetId = (int) ($_POST['id'] ?? 0);

        if (!$isPrincipal && $targetId !== $ownId) {
            \App\Tools\Audit::log(\App\Connection::getDb(), 'NEGADO', 'administrador', $targetId ?: null, 'foto de outro administrador');
            http_response_code(403);
            echo 'Sem permissão para alterar a foto deste administrador.';
            return;
        }

        $Admin = Container::getModel('Admin\\Admin');
        $Tool = new Tools();
        $dir = '../public/assets/img/adminProfilePhotos/';

        if ($Tool->image($Admin, $dir) !== true) {
            http_response_code(422);
            echo 'Foto inválida: envie JPG, PNG ou WebP de até 5 MB.';
            return;
        }

        $Admin->__set('id', $targetId);

        // a foto antiga sai do disco só depois de a nova estar gravada e salva no banco
        $Tool->removeImage($dir, $Admin->updateProfilePicture());
        if ($targetId === $ownId) {
            $profilePhoto = $Admin->dataGeneral();
            if (!empty($profilePhoto[0])) {
                $_SESSION['Admin']['profilePhoto'] = $profilePhoto[0]->profile_photo;
            }
        }
        
    }


    public function profile()
    {

        if (session_status() === PHP_SESSION_NONE) session_start();

        $isPrincipal = (int) ($_SESSION['Admin']['hierarchyFunction'] ?? 0) === 1;
        $ownId = (int) ($_SESSION['Admin']['id'] ?? 0);
        $targetId = (int) ($_GET['id'] ?? 0);

        if (!$isPrincipal && $targetId !== $ownId) {
            \App\Tools\Audit::log(\App\Connection::getDb(), 'NEGADO', 'administrador', $targetId ?: null, 'consulta de perfil de administrador');
            http_response_code(403);
            echo 'Sem permissão para consultar este perfil.';
            return;
        }

        $Admin = Container::getModel('Admin\\Admin');
        $HierarchyFunction = Container::getModel('GeneralManagement\\HierarchyFunction');

        $Admin->__set('id', $targetId);

        $this->view->data = $Admin->dataGeneral();
        $this->view->modalType = 'data';
        $this->view->availableSex = $Admin->availableSex();
        $this->view->pcd = $Admin->pcd();
        $this->view->bloodType = $Admin->availablebloodType();
        $this->view->listHierarchyFunction = $HierarchyFunction->listStateAdmin();
        $this->view->accountStates = $Admin->accountStates();
        $this->view->adminCurrentHierarchy = $_SESSION['Admin']['hierarchyFunction'];

        $this->render('settings', 'SimpleLayout');
    }


    public function adminInsert()
    {

        if (session_status() === PHP_SESSION_NONE) session_start();

        if ((int) ($_SESSION['Admin']['hierarchyFunction'] ?? 0) !== 1) {
            \App\Tools\Audit::log(\App\Connection::getDb(), 'NEGADO', 'administrador', null, 'cadastro de administrador');
            http_response_code(403);
            echo 'Sem permissão para cadastrar administrador.';
            return;
        }

        if (\App\Auth\PortalAccount::emailInUse('admin', $_POST['email'] ?? '')) {
            http_response_code(422);
            echo 'Este e-mail já está em uso por outro administrador.';
            return;
        }

        $Tool = new Tools();

        $Address =  Container::getModel('People\\Address');
        $Telephone = Container::getModel('People\Telephone');
        $Admin = Container::getModel('Admin\\Admin');

        $Address->__set('district', $_POST['district']);
        $Address->__set('address', $_POST['address']);
        $Address->__set('uf', $_POST['uf']);
        $Address->__set('county', $_POST['county']);
        $Address->__set('zipCode', $Tool->formatElement($_POST['zipCode']));

        $Telephone->__set('telephoneNumber', $Tool->formatElement($_POST['telephoneNumber']));
        $Admin->__set('accessCode', $Tool->formatElement($_POST['accessCode']));

        $Admin->__set('name', $_POST['name']);
        $Admin->__set('birthDate', $_POST['birthDate']);
        $Admin->__set('cpf', $Tool->formatElement($_POST['cpf']));
        $Tool->image($Admin, '../public/assets/img/adminProfilePhotos/');
        $Admin->__set('naturalness', $_POST['naturalness']);
        $Admin->__set('nationality', $_POST['nationality']);
        $Admin->__set('email', $_POST['email']);
        $Admin->__set('fk_id_account_state', 1);
        $Admin->__set('fk_id_hierarchy_function', $_POST['hierarchyFunction']);
        $Admin->__set('fk_id_sex', $_POST['sex']);
        $Admin->__set('fk_id_blood_type', $_POST['bloodType']);
        $Admin->__set('fk_id_pcd', $_POST['pcd']);
        $Admin->__set('fk_id_telephone', $Telephone->insert());
        $Admin->__set('fk_id_address', $Address->insert());

        $Admin->insert();

        header('Location: /admin/aluno/cadastro');
    }


    public function adminList()
    {

        if (session_status() === PHP_SESSION_NONE) session_start();

        if($_SESSION['Admin']['hierarchyFunction'] == 1){

            $Admin = Container::getModel('Admin\\Admin');

            $this->view->listAdmin = $Admin->list();

            $this->render('admin/adminList', 'AdminLayout');

        }else{
            header('Location: /admin/home');
        }
    }


    public function exit()
    {

        \App\Auth\PortalAccount::close('admin');

        header('Location: /admin' . (\App\Auth\Clerk::enabled() ? '?logout=1' : ''));
    }
}
