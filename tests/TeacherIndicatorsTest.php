<?php
// Testes dos indicadores do professor (etapa 4). Uso: php tests/TeacherIndicatorsTest.php (sai com código 1 se falhar)

require __DIR__ . '/../App/Tools/TeacherIndicators.php';

use App\Tools\TeacherIndicators as Ind;

$fail = 0;
$total = 0;

function check($name, $ok, $got)
{
    global $fail, $total;
    $total++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : ' → ' . json_encode($got)) . PHP_EOL;
    if (!$ok) $fail++;
}

$today = '2027-03-10';
$days = ['2027-03-03', '2027-03-04', '2027-03-08', '2027-03-09', '2027-03-10', '2027-03-11'];

// ---------- unidade
$u = Ind::unit($days, $days, ['2027-03-03', '2027-03-04', '2027-03-08', '2027-03-10'], ['2027-03-03', '2027-03-08'], ['2027-03-03', '2027-03-04', '2027-03-08', '2027-03-09'], $today);
check('planejamento conta até hoje (5 dias, 1 sem plano)', $u['planDue'] === 5 && $u['planDone'] === 4 && $u['planMissing'] === ['2027-03-09'], $u);
check('registro conta só até ontem (4 dias, 2 sem registro)', $u['recordDue'] === 4 && $u['recordMissing'] === ['2027-03-04', '2027-03-09'], $u);
check('chamada conta só até ontem (4 de 4)', $u['callDue'] === 4 && $u['callDone'] === 4 && !$u['callMissing'], $u);
check('dia futuro não conta', !in_array('2027-03-11', array_merge($u['planMissing'], $u['recordMissing'], $u['callMissing']), true), $u);

$calls = Ind::unit(['2027-03-08'], $days, [], [], [], $today);
check('chamada usa os dias desde o início do ano, não os da trava', $calls['callDue'] === 4 && $calls['planDue'] === 1, $calls);

$none = Ind::unit([], [], [], [], [], $today);
check('sem dias: nada devido', $none['planDue'] === 0 && $none['recordDue'] === 0 && $none['callDue'] === 0, $none);

// ---------- notas
$exams = [
    ['date' => '2027-03-01', 'students' => 30, 'graded' => 30, 'lastPost' => '2027-03-05'],  // lançada em 4 dias
    ['date' => '2027-03-02', 'students' => 30, 'graded' => 30, 'lastPost' => '2027-03-12'],  // lançada em 10 dias
    ['date' => '2027-03-03', 'students' => 30, 'graded' => 20, 'lastPost' => '2027-03-04'],  // faltam 10, há 7 dias
    ['date' => '2027-03-20', 'students' => 30, 'graded' => 0, 'lastPost' => null],          // futura
    ['date' => '2027-03-02', 'students' => 0, 'graded' => 0, 'lastPost' => null],           // turma sem alunos
];
$g = Ind::grades($exams, $today);
check('avaliações já feitas (sem a futura e sem turma vazia)', $g['exams'] === 3, $g);
check('notas pendentes e avaliações em aberto', $g['pendingGrades'] === 10 && $g['openExams'] === 1, $g);
check('avaliação em aberto mais antiga em dias', $g['oldestOpenDays'] === 7, $g);
check('tempo médio para lançar só das completas', $g['avgEntryDays'] === 7.0, $g);

$empty = Ind::grades([], $today);
check('sem avaliações: médias nulas', $empty['avgEntryDays'] === null && $empty['oldestOpenDays'] === null && $empty['pendingGrades'] === 0, $empty);

// ---------- total do professor
$t = Ind::total([$u, $calls], $exams, $today);
check('total soma as unidades', $t['planLate'] === 2 && $t['recordLate'] === 3 && $t['callLate'] === 4, $t);
check('porcentagens arredondadas', $t['planShare'] === 67 && $t['callShare'] === 50 && $t['recordShare'] === 40, $t);
check('total traz as notas', $t['pendingGrades'] === 10 && $t['avgEntryDays'] === 7.0, $t);
check('sem dias devidos: porcentagem nula', Ind::total([$none], [], $today)['callShare'] === null, null);

// ---------- cores
check('faixas de porcentagem', Ind::level('share', 95) === 'ok' && Ind::level('share', 75) === 'warn' && Ind::level('share', 50) === 'bad', null);
check('faixas de atraso', Ind::level('late', 0) === 'ok' && Ind::level('late', 3) === 'warn' && Ind::level('late', 4) === 'bad', null);
check('faixas de dias para lançar', Ind::level('days', 7) === 'ok' && Ind::level('days', 14) === 'warn' && Ind::level('days', 15) === 'bad', null);
check('sem dado: sem cor', Ind::level('share', null) === null, null);

echo PHP_EOL . ($total - $fail) . '/' . $total . ' ok' . PHP_EOL;
exit($fail ? 1 : 0);
