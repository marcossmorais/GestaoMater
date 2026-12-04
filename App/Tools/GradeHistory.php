<?php

namespace App\Tools;

/**
 * Histórico das notas de uma avaliação a partir da auditoria da nota_avaliacao (etapa 6 de docs/PLANO_COORDENACAO.md).
 * Regra pura, sem banco: recebe as linhas da auditoria e devolve quem lançou, alterou ou apagou cada nota, de quanto
 * para quanto e quando. Testes em tests/GradeHistoryTest.php.
 */
class GradeHistory
{

    const ACTORS = ['admin' => 'Coordenação', 'docente' => 'Professor', 'sistema' => 'Sistema', 'aluno' => 'Aluno'];


    private static function data($json)
    {
        if (is_array($json)) return $json;
        if ($json === null || $json === '') return [];

        return json_decode((string) $json, true) ?: [];
    }


    private static function grade($row)
    {
        return isset($row['valor_nota']) && $row['valor_nota'] !== null ? round((float) $row['valor_nota'], 2) : null;
    }


    /**
     * @param array $rows linhas da auditoria (objetos ou arrays): acao, antes, depois, ator_tipo, ator_nome, criado_em
     * @return array enrollmentId => [[at, action, from, to, actorType, actorLabel, actor], …] do mais novo para o mais antigo
     */
    public static function entries(array $rows)
    {
        $byStudent = [];

        foreach ($rows as $r) {
            $r = (array) $r;
            $before = self::data($r['antes'] ?? null);
            $after = self::data($r['depois'] ?? null);
            $enrollment = (int) ($after['fk_id_matricula_aluno'] ?? $before['fk_id_matricula_aluno'] ?? 0);
            if (!$enrollment) continue;

            $action = ['INSERT' => 'lancou', 'UPDATE' => 'alterou', 'DELETE' => 'apagou'][$r['acao'] ?? ''] ?? null;
            if (!$action) continue;

            $from = $action === 'lancou' ? null : self::grade($before);
            $to = $action === 'apagou' ? null : self::grade($after);
            // UPDATE que não mudou a nota (só a data) não é edição
            if ($action === 'alterou' && $from === $to) continue;

            $type = (string) ($r['ator_tipo'] ?? 'sistema');
            $byStudent[$enrollment][] = [
                'at' => (string) $r['criado_em'],
                'action' => $action,
                'from' => $from,
                'to' => $to,
                'actorType' => $type,
                'actorLabel' => self::ACTORS[$type] ?? $type,
                'actor' => (string) ($r['ator_nome'] ?? ''),
            ];
        }

        foreach ($byStudent as &$list) {
            usort($list, function ($a, $b) { return strcmp($b['at'], $a['at']); });
        }

        return $byStudent;
    }


    /**
     * Resumo da avaliação: quem lançou primeiro e quando, e quantas edições a coordenação fez
     *
     * @param array $entries saída de entries()
     * @return array ['firstBy' => nome|null, 'firstAt' => data|null, 'lastAt' => data|null, 'coordinationEdits' => int]
     */
    public static function summary(array $entries)
    {
        $first = null;
        $last = null;
        $coordination = 0;

        foreach ($entries as $list) {
            foreach ($list as $e) {
                if ($e['action'] === 'lancou' && (!$first || $e['at'] < $first['at'])) $first = $e;
                if (!$last || $e['at'] > $last['at']) $last = $e;
                if ($e['actorType'] === 'admin') $coordination++;
            }
        }

        return [
            'firstBy' => $first ? ($first['actor'] ?: $first['actorLabel']) : null,
            'firstAt' => $first['at'] ?? null,
            'lastAt' => $last['at'] ?? null,
            'coordinationEdits' => $coordination,
        ];
    }


    /**
     * Pedido de alteração atendido? Sim quando o professor mexeu numa nota da avaliação depois do pedido.
     *
     * @param string $requestedAt quando a coordenação pediu
     * @param array  $entries     saída de entries()
     */
    public static function answered($requestedAt, array $entries)
    {
        foreach ($entries as $list) {
            foreach ($list as $e) {
                if ($e['actorType'] === 'docente' && $e['at'] > $requestedAt) return true;
            }
        }

        return false;
    }
}
