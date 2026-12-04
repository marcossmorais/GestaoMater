<?php
// Testes da BNCC por matéria e por segmento (Fund. 1, Fund. 2, Médio). Uso: php tests/BnccTest.php (sai com código 1 se falhar)

require __DIR__ . '/../vendor/MF/Model/Model.php';
require __DIR__ . '/../App/Models/TeacherStudent/Bncc.php';

use App\Models\TeacherStudent\Bncc;

$fail = 0;
$total = 0;

function check($name, $ok, $got = null)
{
    global $fail, $total;
    $total++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    if (!$ok) $fail++;
}

// belongs/search não usam o banco
$b = (new ReflectionClass(Bncc::class))->newInstanceWithoutConstructor();

// Fund. 1 (iniciais): componente da matéria e ano da turma
check('3º ano, Matemática: EF03MA01', $b->belongs('EF03MA01', 'iniciais', 3, 'Matemática'));
check('3º ano, Matemática: habilidade de 1º ao 5º (EF15…) não é de Matemática', !$b->belongs('EF15LP01', 'iniciais', 3, 'Matemática'));
check('3º ano, Português: EF15LP01 (1º ao 5º)', $b->belongs('EF15LP01', 'iniciais', 3, 'Língua Portuguesa'));
check('3º ano, Português: EF35LP01 (3º ao 5º)', $b->belongs('EF35LP01', 'iniciais', 3, 'Língua Portuguesa'));
check('3º ano: EF05MA01 é do 5º ano', !$b->belongs('EF05MA01', 'iniciais', 3, 'Matemática'));
check('3º ano: código do Médio não serve', !$b->belongs('EM13MAT101', 'iniciais', 3, 'Matemática'));
check('Física no Fund. usa Ciências', $b->belongs('EF03CI01', 'iniciais', 3, 'Fisica'));
check('Filosofia no Fund. não tem BNCC', !$b->belongs('EF03CI01', 'iniciais', 3, 'Filosofia') && !$b->search('', 'iniciais', 3, 'Filosofia'));
check('Espanhol no Fund. não tem BNCC (não vira Inglês)', !$b->belongs('EF06LI01', 'finais', 6, 'Língua Espanhola'));
check('disciplina desconhecida não aceita código de outra', !$b->belongs('EF03MA01', 'iniciais', 3, 'Robótica') && !$b->search('', 'iniciais', 3, 'Robótica'));

// Fund. 2 (finais)
check('6º ano, Inglês: EF06LI01', $b->belongs('EF06LI01', 'finais', 6, 'Língua Inglesa'));
check('7º ano: EF67LP01 (6º e 7º)', $b->belongs('EF67LP01', 'finais', 7, 'Língua Portuguesa'));
check('8º ano: EF69AR01 (6º ao 9º)', $b->belongs('EF69AR01', 'finais', 8, 'Artes'));
check('8º ano: EF67LP01 não é do 8º', !$b->belongs('EF67LP01', 'finais', 8, 'Língua Portuguesa'));
check('Educação Física: EF67EF01', $b->belongs('EF67EF01', 'finais', 7, 'Educação Física'));

// Médio: por área, sem separar a série
check('Médio, Matemática: EM13MAT101', $b->belongs('EM13MAT101', 'medio', 1, 'Matemática'));
check('Médio, Biologia: EM13CNT101', $b->belongs('EM13CNT101', 'medio', 2, 'Biologia'));
check('Médio, Sociologia: EM13CHS101', $b->belongs('EM13CHS101', 'medio', 3, 'Sociologia'));
check('Médio, Física: EM13MAT101 é de Matemática', !$b->belongs('EM13MAT101', 'medio', 1, 'Física'));
check('Médio, Espanhol: Linguagens', $b->belongs('EM13LGG101', 'medio', 1, 'Língua Espanhola'));
check('Médio: código do Fund. não serve', !$b->belongs('EF09MA01', 'medio', 1, 'Matemática'));

// diário do dia do Fund. 1: basta ser de uma das matérias do titular
check('lista de matérias: Português ou Matemática', $b->belongs('EF03MA01', 'iniciais', 3, ['Língua Portuguesa', 'Matemática']));
check('lista de matérias: Inglês fora da lista', !$b->belongs('EF05LI01', 'iniciais', 3, ['Língua Portuguesa', 'Matemática']));

// busca: só a matéria e o ano/segmento
$found = $b->search('', 'iniciais', 3, 'Matemática', 500);
check('busca do 3º ano de Matemática só traz MA do 3º ano', $found && !array_filter($found, function ($s) {
    return !preg_match('/^EF(0[3]|[0-3][3-9])MA/', $s['code']) || !(((int) $s['code'][2] ?: (int) $s['code'][3]) <= 3 && (int) $s['code'][3] >= 3);
}), array_slice(array_column($found, 'code'), 0, 5));
$found = $b->search('', 'medio', 1, 'Química', 500);
check('busca do Médio de Química só traz CNT', $found && !array_filter($found, function ($s) { return strpos($s['code'], 'EM13CNT') !== 0; }));

echo PHP_EOL . ($total - $fail) . "/$total ok" . PHP_EOL;
exit($fail ? 1 : 0);
