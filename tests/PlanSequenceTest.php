<?php
// Testes do planejamento e do registro em sequência. Uso: php tests/PlanSequenceTest.php (sai com código 1 se falhar)

require __DIR__ . '/../App/Tools/SchoolDays.php';
require __DIR__ . '/../App/Tools/PlanSequence.php';

use App\Tools\SchoolDays;
use App\Tools\PlanSequence;

$fail = 0;
$total = 0;

function check($name, $ok, $got)
{
    global $fail, $total;
    $total++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : ' → ' . json_encode($got)) . PHP_EOL;
    if (!$ok) $fail++;
}

// fevereiro de 2027: o ano começa na quarta 03/02; feriado na segunda 08/02
$events = [(object) ['type' => 'feriado', 'start' => '2027-02-08', 'finish' => '2027-02-08', 'class_id' => null]];
$days = SchoolDays::classify($events, [['2027-02-03', '2027-12-17']], '2027-02-01', '2027-02-28');

// ---------- dias exigidos
$every = PlanSequence::requiredDays($days, [], '2027-02-03', '2027-02-12');
check('todo dia letivo, sem fim de semana e sem feriado', $every === ['2027-02-03', '2027-02-04', '2027-02-05', '2027-02-09', '2027-02-10', '2027-02-11', '2027-02-12'], $every);

$tueThu = PlanSequence::requiredDays($days, [2, 4], '2027-02-03', '2027-02-12');
check('especialista de terça e quinta: só os dias com aula na grade', $tueThu === ['2027-02-04', '2027-02-09', '2027-02-11'], $tueThu);

$late = PlanSequence::requiredDays($days, [], '2027-02-10', '2027-02-12');
check('quem entra no meio do ano começa na data da atribuição', $late === ['2027-02-10', '2027-02-11', '2027-02-12'], $late);

// ---------- planejar na ordem
check('primeiro dia sempre pode', PlanSequence::blockerFor($every, [], '2027-02-03') === null, null);
check('pular um dia é bloqueado e diz qual falta', PlanSequence::blockerFor($every, ['2027-02-03'], '2027-02-05') === '2027-02-04', PlanSequence::blockerFor($every, ['2027-02-03'], '2027-02-05'));
check('feriado no meio não precisa de plano', PlanSequence::blockerFor($every, ['2027-02-03', '2027-02-04', '2027-02-05'], '2027-02-09') === null, null);
check('dia fora da grade (reposição) pode depois da sequência em dia', PlanSequence::blockerFor($tueThu, ['2027-02-04'], '2027-02-05') === null, null);
check('próximo dia a planejar', PlanSequence::firstGap($every, ['2027-02-03', '2027-02-04']) === '2027-02-05', PlanSequence::firstGap($every, ['2027-02-03', '2027-02-04']));
check('tudo planejado: sem próximo', PlanSequence::firstGap($tueThu, ['2027-02-04', '2027-02-09', '2027-02-11']) === null, null);

// ---------- excluir / mudar a data sem abrir buraco
check('excluir o último plano pode', !PlanSequence::opensGap($every, ['2027-02-03', '2027-02-04'], '2027-02-05'), null);
check('excluir um plano do meio abre buraco', PlanSequence::opensGap($every, ['2027-02-03', '2027-02-05'], '2027-02-04'), null);
check('dia do meio com outro plano continua coberto', !PlanSequence::opensGap($every, ['2027-02-03', '2027-02-04', '2027-02-05'], '2027-02-04'), null);
check('dia que não é exigido não abre buraco', !PlanSequence::opensGap($tueThu, ['2027-02-04', '2027-02-09'], '2027-02-05'), null);

echo PHP_EOL . ($total - $fail) . "/$total ok" . PHP_EOL;
exit($fail ? 1 : 0);
