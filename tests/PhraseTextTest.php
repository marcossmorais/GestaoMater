<?php
// Testes das frases prontas (etapa 8). Uso: php tests/PhraseTextTest.php (sai com código 1 se falhar)

require __DIR__ . '/../App/Tools/PhraseText.php';

use App\Tools\PhraseText as P;

$fail = 0;
$total = 0;

function check($name, $ok, $got)
{
    global $fail, $total;
    $total++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    if (!$ok) $fail++;
}

check('limpa espaços', P::clean("  Revisão   do\nconteúdo. ") === 'Revisão do conteúdo.', P::clean("  Revisão   do\nconteúdo. "));
check('curta demais', P::clean(' ok ') === null, null);
check('longa demais', P::clean(str_repeat('a', 301)) === null, null);
check('300 caracteres passa', P::clean(str_repeat('á', 300)) === str_repeat('á', 300), null);

$p = function ($id, $text, $disc, $own, $uses) { return ['id' => $id, 'text' => $text, 'disciplineId' => $disc, 'own' => $own, 'uses' => $uses]; };
$all = [
    $p(1, 'Geral escola pouco usada', null, false, 1),
    $p(2, 'Geral escola muito usada', null, false, 9),
    $p(3, 'Matemática da escola', 5, false, 0),
    $p(4, 'Minha geral', null, true, 0),
    $p(5, 'História da escola', 7, false, 50),
    $p(6, 'Minha de Matemática', 5, true, 0),
];

$ids = function ($list) { return array_column($list, 'id'); };
$math = P::forDisciplines($all, [5]);
check('só a disciplina do registro e as gerais', !in_array(5, $ids($math), true) && count($math) === 5, $ids($math));
check('disciplina antes das gerais; minha antes da escola; mais usada antes', $ids($math) === [6, 3, 4, 2, 1], $ids($math));
check('sem disciplina: só gerais', $ids(P::forDisciplines($all, [])) === [4, 2, 1], $ids(P::forDisciplines($all, [])));
check('várias disciplinas (Fund. 1)', count(P::forDisciplines($all, [5, 7])) === 6, null);
check('ids como texto também valem', count(P::forDisciplines($all, ['7'])) === 4, null);

echo PHP_EOL . ($total - $fail) . '/' . $total . ' ok' . PHP_EOL;
exit($fail ? 1 : 0);
