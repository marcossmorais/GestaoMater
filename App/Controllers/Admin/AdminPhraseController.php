<?php

namespace App\Controllers\Admin;

use MF\Controller\Action;
use MF\Model\Container;
use App\Tools\PhraseText;

/**
 * Coordenação: frases prontas da escola, sugeridas aos professores no registro de aula (etapa 8 de
 * docs/PLANO_COORDENACAO.md). Cria (geral ou de uma disciplina) e desativa/reativa. Coordenador e Administrador podem.
 */
class AdminPhraseController extends Action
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
        $Phrase = Container::getModel('TeacherStudent\\Phrase');

        $this->view->phrases = $Phrase->school();
        $this->view->disciplines = $Phrase->disciplines();
        $this->view->personalCount = $Phrase->personalCount();

        $this->render('phrases', 'AdminLayout');
    }


    public function save()
    {
        if (($input = $this->input()) === null) return;

        $text = PhraseText::clean($input['text'] ?? '');
        if ($text === null) return $this->json(['error' => 'texto-invalido'], 422);

        $Phrase = Container::getModel('TeacherStudent\\Phrase');
        $disciplineId = (int) ($input['disciplineId'] ?? 0) ?: null;
        if ($disciplineId && !$Phrase->disciplineExists($disciplineId)) return $this->json(['error' => 'disciplina-invalida'], 422);

        if (session_status() === PHP_SESSION_NONE) session_start();
        $id = $Phrase->create($text, $disciplineId, null, (int) ($_SESSION['Admin']['id'] ?? 0));
        if ($id === null) return $this->json(['error' => 'frase-repetida'], 422);

        $this->json(['id' => $id]);
    }


    public function toggle()
    {
        if (($input = $this->input()) === null) return;

        if (!Container::getModel('TeacherStudent\\Phrase')->setSchoolActive((int) ($input['id'] ?? 0), !empty($input['active']))) {
            return $this->json(['error' => 'frase-inexistente'], 404);
        }

        $this->json(['status' => 'success']);
    }
}
