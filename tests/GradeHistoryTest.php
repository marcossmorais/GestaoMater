<?php
// Testes do histórico das notas (etapa 6). Uso: php tests/GradeHistoryTest.php (sai com código 1 se falhar)

require __DIR__ . '/../App/Tools/GradeHistory.php';

use App\Tools\GradeHistory as H;

$fail = 0;
$total = 0;

function check($name, $ok, $got)
{
    global $fail, $total;
    $total++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : ' → ' . json_encode($got)) . PHP_EOL;
    if (!$ok) $fail++;
}

$row = function ($action, $at, $type, $name, $before, $after) {
    return (object) [
        'acao' => $action, 'criado_em' => $at, 'ator_tipo' => $type, 'ator_nome' => $name,
        'antes' => $before === null ? null : json_encode($before), 'depois' => $after === null ? null : json_encode($after),
    ];
};
$n = function ($enrollment, $grade) { return ['fk_id_matricula_aluno' => $enrollment, 'fk_id_avaliacao' => 7, 'valor_nota' => $grade]; };

$rows = [
    $row('INSERT', '2027-03-05 10:00:00', 'docente', 'Ana', null, $n(1, 7.5)),
    $row('INSERT', '2027-03-04 09:00:00', 'docente', 'Ana', null, $n(2, 6)),
    $row('UPDATE', '2027-03-06 08:00:00', 'admin', 'Coord. Bia', $n(1, 7.5), $n(1, 8)),
    $row('UPDATE', '2027-03-06 09:00:00', 'docente', 'Ana', $n(2, 6), $n(2, 6)),          // só a data mudou
    $row('DELETE', '2027-03-07 08:00:00', 'docente', 'Ana', $n(2, 6), null),
    $row('NEGADO', '2027-03-07 09:00:00', 'docente', 'Ana', null, null),
];

$e = H::entries($rows);
check('agrupa por aluno', count($e) === 2 && count($e[1]) === 2 && count($e[2]) === 2, $e);
check('mais novo primeiro', $e[1][0]['at'] === '2027-03-06 08:00:00' && $e[1][1]['action'] === 'lancou', $e[1]);
check('alteração da coordenação: de 7.5 para 8, com o nome', $e[1][0]['action'] === 'alterou' && $e[1][0]['from'] === 7.5 && $e[1][0]['to'] === 8.0 && $e[1][0]['actorLabel'] === 'Coordenação' && $e[1][0]['actor'] === 'Coord. Bia', $e[1][0]);
check('lançamento: sem valor anterior', $e[1][1]['from'] === null && $e[1][1]['to'] === 7.5, $e[1][1]);
check('apagar: sem valor novo', $e[2][0]['action'] === 'apagou' && $e[2][0]['from'] === 6.0 && $e[2][0]['to'] === null, $e[2][0]);
check('UPDATE sem mudar a nota não entra', !array_filter($e[2], function ($x) { return $x['at'] === '2027-03-06 09:00:00'; }), $e[2]);
check('aceita antes/depois já decodificados', H::entries([(array) ['acao' => 'INSERT', 'criado_em' => 'x', 'ator_tipo' => 'docente', 'ator_nome' => 'A', 'antes' => null, 'depois' => $n(9, 5)]])[9][0]['to'] === 5.0, null);

$s = H::summary($e);
check('primeiro lançamento: quem e quando', $s['firstBy'] === 'Ana' && $s['firstAt'] === '2027-03-04 09:00:00', $s);
check('última mudança', $s['lastAt'] === '2027-03-07 08:00:00', $s);
check('conta edições da coordenação', $s['coordinationEdits'] === 1, $s);
check('sem histórico: vazio', H::summary([]) === ['firstBy' => null, 'firstAt' => null, 'lastAt' => null, 'coordinationEdits' => 0], H::summary([]));

check('pedido atendido quando o professor mexe depois', H::answered('2027-03-06 12:00:00', $e) === true, null);
check('pedido aberto se só a coordenação mexeu depois', H::answered('2027-03-07 08:30:00', $e) === false, null);

echo PHP_EOL . ($total - $fail) . '/' . $total . ' ok' . PHP_EOL;
exit($fail ? 1 : 0);
