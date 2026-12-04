<?php

namespace App\Controllers\TeacherPortal;

use MF\Controller\Action;
use MF\Model\Container;
use App\Tools\PhraseText;

/**
 * Portal do docente: frases prontas sugeridas no resumo da aula e no diário do dia (etapa 8 de docs/PLANO_COORDENACAO.md).
 * O professor usa as da escola e as dele; cria e apaga só as dele.
 */
class TeacherPhraseController extends Action
{

    const MAX_OWN = 200;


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


    /** Disciplinas em que o professor edita (as dele) */
    private function ownDisciplines()
    {
        $ids = [];
        foreach (Container::getModel('TeacherStudent\\Attendance')->disciplineClassesByTeacher($this->teacherId()) as $c) {
            if ($c->own) $ids[] = (int) $c->discipline_id;
        }

        return array_values(array_unique($ids));
    }


    /**
     * Frases para as disciplinas do registro (?disciplinas=1,2), já na ordem das sugestões
     */
    public function phrases()
    {
        $disciplines = array_slice(array_filter(array_map('intval', explode(',', (string) ($_GET['disciplinas'] ?? '')))), 0, 20);
        $phrases = Container::getModel('TeacherStudent\\Phrase')->forTeacher($this->teacherId());

        $this->json(['phrases' => PhraseText::forDisciplines($phrases, $disciplines)]);
    }


    /**
     * Nova frase do professor (POST JSON: text, disciplineId opcional — só uma disciplina dele)
     */
    public function save()
    {
        if (($input = $this->input()) === null) return;

        $text = PhraseText::clean($input['text'] ?? '');
        if ($text === null) return $this->json(['error' => 'texto-invalido'], 422);

        $disciplineId = (int) ($input['disciplineId'] ?? 0) ?: null;
        if ($disciplineId && !in_array($disciplineId, $this->ownDisciplines(), true)) return $this->json(['error' => 'disciplina-invalida'], 422);

        $Phrase = Container::getModel('TeacherStudent\\Phrase');
        $own = array_filter($Phrase->forTeacher($this->teacherId()), function ($p) { return $p['own']; });
        if (count($own) >= self::MAX_OWN) return $this->json(['error' => 'limite-frases'], 422);

        $id = $Phrase->create($text, $disciplineId, $this->teacherId());
        if ($id === null) return $this->json(['error' => 'frase-repetida'], 422);

        $this->json(['id' => $id, 'text' => $text, 'disciplineId' => $disciplineId]);
    }


    public function delete()
    {
        if (($input = $this->input()) === null) return;

        if (!Container::getModel('TeacherStudent\\Phrase')->deleteOwn((int) ($input['id'] ?? 0), $this->teacherId())) {
            return $this->json(['error' => 'frase-inexistente'], 404);
        }

        $this->json(['status' => 'success']);
    }


    /** Conta um uso da frase (as mais usadas aparecem primeiro) */
    public function used()
    {
        if (($input = $this->input()) === null) return;

        Container::getModel('TeacherStudent\\Phrase')->used((int) ($input['id'] ?? 0), $this->teacherId());

        $this->json(['status' => 'success']);
    }
}
