<?php

namespace App\Tools;

/**
 * Regra do planejamento e do registro em sequência (docs/PLANO_COORDENACAO.md, etapa 2), sem banco.
 *
 * Dias exigidos: dias letivos (SchoolDays) desde o início da sequência em que a turma/disciplina tem aula na grade;
 * sem grade cadastrada, todo dia letivo. Um dia só pode ser preenchido (planejado ou registrado) quando todos os
 * dias exigidos anteriores já estão preenchidos.
 */
class PlanSequence
{

    /**
     * @param array $days     saída de SchoolDays::classify
     * @param int[] $weekdays dias da semana com aula (1 = segunda); vazio = todo dia letivo
     * @return string[] datas exigidas (Y-m-d), em ordem
     */
    public static function requiredDays(array $days, array $weekdays, $start, $until)
    {
        $required = [];

        foreach ($days as $date => $day) {
            if ($date < $start || $date > $until || !$day['school']) continue;
            if ($weekdays && !in_array((int) date('N', strtotime($date)), $weekdays, true)) continue;
            $required[] = $date;
        }

        sort($required);

        return $required;
    }


    /**
     * Primeiro dia exigido que não está preenchido, ou null
     *
     * @param string[] $required
     * @param string[] $filled
     */
    public static function firstGap(array $required, array $filled)
    {
        $set = array_flip($filled);

        foreach ($required as $date) {
            if (!isset($set[$date])) return $date;
        }

        return null;
    }


    /**
     * Pode preencher $date? null se pode; senão o dia exigido anterior que falta
     */
    public static function blockerFor(array $required, array $filled, $date)
    {
        return self::firstGap(array_values(array_filter($required, function ($d) use ($date) { return $d < $date; })), $filled);
    }


    /**
     * Tirar o preenchimento de $date abre buraco? Abre se o dia é exigido, fica vazio ($filledAfter já sem ele)
     * e há dia preenchido depois dele.
     */
    public static function opensGap(array $required, array $filledAfter, $date)
    {
        if (!in_array($date, $required, true) || in_array($date, $filledAfter, true)) return false;

        foreach ($filledAfter as $d) {
            if ($d > $date) return true;
        }

        return false;
    }
}
