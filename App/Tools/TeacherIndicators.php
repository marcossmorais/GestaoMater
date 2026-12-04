<?php

namespace App\Tools;

/**
 * Indicadores do professor para a coordenação (etapa 4 de docs/PLANO_COORDENACAO.md). Não é índice: cada número
 * vale por si e a tela mostra todos lado a lado.
 *
 * - Chamadas: dias letivos com aula (pela grade, sem feriado/recesso) até ontem que têm chamada.
 * - Planejamento em dia: dias da sequência até hoje que têm plano (ou "sem aula").
 * - Registro: dias da sequência até ontem que têm registro.
 * - Notas: notas que faltam nas avaliações já feitas e quantos dias o professor leva para lançar.
 */
final class TeacherIndicators
{

    /**
     * Uma unidade da sequência (turma/disciplina do especialista ou dia da turma do titular do Fund. 1)
     *
     * @param string[] $planDays dias com aula desde o início da sequência (Y-m-d, em ordem)
     * @param string[] $callDays dias com aula desde o início do ano ou da atribuição
     * @param string[] $planned  datas com plano ou "sem aula"
     * @param string[] $recorded datas com registro ou "sem aula"
     * @param string[] $called   datas com chamada
     */
    public static function unit(array $planDays, array $callDays, array $planned, array $recorded, array $called, $today)
    {
        $planDue = array_values(array_filter($planDays, function ($d) use ($today) { return $d <= $today; }));
        $recordDue = array_values(array_filter($planDays, function ($d) use ($today) { return $d < $today; }));
        $callDue = array_values(array_filter($callDays, function ($d) use ($today) { return $d < $today; }));

        $planMissing = array_values(array_diff($planDue, $planned));
        $recordMissing = array_values(array_diff($recordDue, $recorded));
        $callMissing = array_values(array_diff($callDue, $called));

        return [
            'planDue' => count($planDue), 'planDone' => count($planDue) - count($planMissing), 'planMissing' => $planMissing,
            'recordDue' => count($recordDue), 'recordDone' => count($recordDue) - count($recordMissing), 'recordMissing' => $recordMissing,
            'callDue' => count($callDue), 'callDone' => count($callDue) - count($callMissing), 'callMissing' => $callMissing,
        ];
    }


    /**
     * Notas das avaliações regulares
     *
     * @param array $exams [['date' => Y-m-d, 'students' => int, 'graded' => int, 'lastPost' => Y-m-d|null], ...]
     */
    public static function grades(array $exams, $today)
    {
        $due = 0;
        $pending = 0;
        $open = 0;
        $oldest = null;
        $entry = [];

        foreach ($exams as $e) {
            if ($e['date'] > $today || (int) $e['students'] === 0) continue;
            $due++;
            $missing = max(0, (int) $e['students'] - (int) $e['graded']);
            if ($missing > 0) {
                $pending += $missing;
                $open++;
                $oldest = max((int) $oldest, self::days($e['date'], $today));
            } elseif ($e['lastPost']) {
                $entry[] = max(0, self::days($e['date'], $e['lastPost']));
            }
        }

        return [
            'exams' => $due,
            'pendingGrades' => $pending,
            'openExams' => $open,
            'oldestOpenDays' => $open ? $oldest : null,
            'avgEntryDays' => $entry ? round(array_sum($entry) / count($entry), 1) : null,
        ];
    }


    /**
     * Soma das unidades e das notas do professor
     *
     * @param array $units saídas de unit()
     * @param array $exams todas as avaliações do professor (formato de grades())
     */
    public static function total(array $units, array $exams, $today)
    {
        $sum = ['planDue' => 0, 'planDone' => 0, 'recordDue' => 0, 'recordDone' => 0, 'callDue' => 0, 'callDone' => 0];
        foreach ($units as $u) {
            foreach ($sum as $k => $v) $sum[$k] += $u[$k];
        }

        return [
            'callShare' => self::share($sum['callDone'], $sum['callDue']),
            'planShare' => self::share($sum['planDone'], $sum['planDue']),
            'recordShare' => self::share($sum['recordDone'], $sum['recordDue']),
            'callLate' => $sum['callDue'] - $sum['callDone'],
            'planLate' => $sum['planDue'] - $sum['planDone'],
            'recordLate' => $sum['recordDue'] - $sum['recordDone'],
        ] + self::grades($exams, $today);
    }


    /**
     * Cor do número: ok, warn, bad (null sem dado)
     *
     * @param string $kind share (porcentagem), late (dias em atraso), days (dias para lançar notas)
     */
    public static function level($kind, $value)
    {
        if ($value === null) return null;

        switch ($kind) {
            case 'share':
                return $value >= 90 ? 'ok' : ($value >= 70 ? 'warn' : 'bad');
            case 'late':
                return $value <= 0 ? 'ok' : ($value <= 3 ? 'warn' : 'bad');
            case 'days':
                return $value <= 7 ? 'ok' : ($value <= 14 ? 'warn' : 'bad');
        }

        return null;
    }


    public static function share($done, $due)
    {
        return $due > 0 ? (int) round(100 * $done / $due) : null;
    }


    private static function days($from, $to)
    {
        return (int) round((strtotime($to) - strtotime($from)) / 86400);
    }
}
