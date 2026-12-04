<?php
// Testes da regra de dia letivo e da cor do dia. Uso: php tests/SchoolDaysTest.php (sai com código 1 se falhar)

require __DIR__ . '/../App/Tools/SchoolDays.php';

use App\Tools\SchoolDays;

$fail = 0;
$total = 0;

function check($name, $ok, $got)
{
    global $fail, $total;
    $total++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : ' → ' . json_encode($got)) . PHP_EOL;
    if (!$ok) $fail++;
}

function ev($type, $start, $finish = null, $class = null)
{
    return (object) ['type' => $type, 'start' => $start, 'finish' => $finish ?: $start, 'class_id' => $class];
}

// período letivo de 2027: qua 03/02 a sex 17/12
$periods = [['2027-02-03', '2027-12-17']];
$events = [
    ev('feriado', '2027-04-21'),               // quarta: Tiradentes
    ev('feriado', '2027-05-01'),               // sábado: feriado no fim de semana
    ev('recesso', '2027-07-12', '2027-07-23'),
    ev('prova', '2027-04-05', '2027-04-09'),   // semana de avaliação
    ev('evento', '2027-04-07'),                // evento dentro da semana de avaliação
    ev('reuniao', '2027-03-10'),
    ev('feriado', '2027-03-15', null, 7),      // feriado só da turma 7
];

$days = SchoolDays::classify($events, $periods, '2027-01-25', '2027-12-31');
$days7 = SchoolDays::classify($events, $periods, '2027-01-25', '2027-12-31', 7);

$cases = [
    // [descrição, dias, data, cor esperada, letivo esperado]
    ['antes do ano letivo, dia útil', $days, '2027-02-01', 'fora', false],
    ['início do ano letivo', $days, '2027-02-03', 'inicio', true],
    ['fim do ano letivo', $days, '2027-12-17', 'fim', true],
    ['depois do ano letivo', $days, '2027-12-20', 'fora', false],
    ['segunda comum', $days, '2027-02-08', 'letivo', true],
    ['sábado', $days, '2027-02-06', 'fimdesemana', false],
    ['domingo antes do ano letivo', $days, '2027-01-31', 'fimdesemana', false],
    ['feriado em dia útil', $days, '2027-04-21', 'feriado', false],
    ['feriado no sábado fica vermelho', $days, '2027-05-01', 'feriado', false],
    ['recesso', $days, '2027-07-14', 'recesso', false],
    ['semana de avaliação', $days, '2027-04-06', 'avaliacao', true],
    ['avaliação vence evento no mesmo dia', $days, '2027-04-07', 'avaliacao', true],
    ['reunião é evento e dia letivo', $days, '2027-03-10', 'evento', true],
    ['feriado de uma turma não vale para a escola', $days, '2027-03-15', 'letivo', true],
    ['feriado da turma vale para ela', $days7, '2027-03-15', 'feriado', false],
];

foreach ($cases as [$name, $set, $date, $kind, $school]) {
    $d = $set[$date] ?? null;
    check($name, $d && $d['kind'] === $kind && $d['school'] === $school, $d);
}

$count = count(array_filter($days, function ($d) { return $d['school']; }));
check('conta os dias letivos de 2027 (dias úteis − feriado − recesso)', $count === 217, $count);

echo PHP_EOL . ($total - $fail) . "/$total ok" . PHP_EOL;
exit($fail ? 1 : 0);
