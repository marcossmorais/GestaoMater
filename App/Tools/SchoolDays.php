<?php

namespace App\Tools;

/**
 * Classifica cada data pelo cronograma e pelo período letivo. Fonte única de "dia letivo" (docs/PLANO_COORDENACAO.md).
 *
 * Dia letivo: segunda a sexta, dentro de um período letivo, sem feriado nem recesso.
 * O tipo do dia (cor no cronograma) segue a prioridade de KINDS; feriado vale também no sábado e no domingo.
 */
class SchoolDays
{

    // prioridade (maior primeiro) => rótulo da legenda
    const KINDS = [
        'feriado' => 'Feriado',
        'recesso' => 'Recesso',
        'inicio' => 'Início do ano letivo',
        'fim' => 'Fim do ano letivo',
        'avaliacao' => 'Avaliação',
        'evento' => 'Evento',
        'fimdesemana' => 'Sábado e domingo',
        'letivo' => 'Dia letivo',
        'fora' => 'Fora do ano letivo',
    ];

    // tipo do evento_escolar => tipo do dia
    const EVENT_KIND = [
        'feriado' => 'feriado',
        'recesso' => 'recesso',
        'prova' => 'avaliacao',
        'evento' => 'evento',
        'reuniao' => 'evento',
        'outro' => 'evento',
    ];


    /**
     * @param object[] $events   type, start, finish (Y-m-d), class_id (null = escola toda)
     * @param array[]  $periods  [start, finish] (Y-m-d) dos períodos letivos
     * @param int|null $classId  turma considerada; null = só os eventos da escola toda
     * @return array Y-m-d => ['kind' => chave de KINDS, 'school' => bool]
     */
    public static function classify(array $events, array $periods, $from, $to, $classId = null)
    {
        $rank = array_flip(array_keys(self::KINDS));
        $byDay = [];

        foreach ($events as $e) {
            if ($e->class_id !== null && (int) $e->class_id !== (int) $classId) continue;
            $kind = self::EVENT_KIND[$e->type] ?? 'evento';
            for ($d = max($e->start, $from); $d <= min($e->finish, $to); $d = self::next($d)) {
                if (!isset($byDay[$d]) || $rank[$kind] < $rank[$byDay[$d]]) $byDay[$d] = $kind;
            }
        }

        $days = [];

        for ($d = $from; $d <= $to; $d = self::next($d)) {
            $weekend = (int) date('N', strtotime($d)) >= 6;
            $inPeriod = false;
            $kind = 'fora';

            foreach ($periods as [$start, $finish]) {
                if ($d < $start || $d > $finish) continue;
                $inPeriod = true;
                $kind = $d === $start ? 'inicio' : ($d === $finish ? 'fim' : 'letivo');
                break;
            }

            if ($weekend && !in_array($kind, ['inicio', 'fim'], true)) $kind = 'fimdesemana';

            $event = $byDay[$d] ?? null;
            if ($event && $rank[$event] < $rank[$kind]) $kind = $event;

            $days[$d] = [
                'kind' => $kind,
                'school' => $inPeriod && !$weekend && !in_array($event, ['feriado', 'recesso'], true),
            ];
        }

        return $days;
    }


    private static function next($ymd)
    {
        return date('Y-m-d', strtotime($ymd . ' +1 day'));
    }
}
