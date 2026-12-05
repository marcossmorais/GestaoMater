<?php

namespace App\Models\Admin;

use MF\Model\Model;
use MF\Model\Container;

/**
 * Contadores da caixa de pendências da coordenação (badge do menu lateral, Painel e abas de Pendências).
 */
class Inbox extends Model
{

    const CACHE_SECONDS = 120;


    /**
     * Contadores para o badge do menu lateral: guardados na sessão por 2 minutos para não pesar em toda página.
     * A página de Pendências chama counts() e renova o valor na hora.
     */
    public function cachedCounts(): array
    {
        $cache = $_SESSION['adminInboxCounts'] ?? null;
        if (is_array($cache) && isset($cache['at'], $cache['data']) && time() - (int) $cache['at'] < self::CACHE_SECONDS) {
            return $cache['data'];
        }

        return $this->counts();
    }


    /**
     * @return array{guides: int, certificates: int, occurrences: int, plans: int, gradeRequests: int, total: int}
     */
    public function counts(): array
    {
        $guides = (int) $this->db->query(
            "SELECT COUNT(*) FROM avaliacoes
             WHERE roteiro_enviado_em IS NOT NULL AND roteiro_visto_em IS NULL"
        )->fetchColumn();

        $certificates = (int) $this->db->query(
            "SELECT COUNT(*) FROM atestado_medico
             WHERE enviado_pelo_aluno AND status = 'Pendente'"
        )->fetchColumn();

        $occurrences = (int) $this->db->query(
            "SELECT COUNT(*) FROM solicitacao_ocorrencia
             WHERE situacao = 'pendente'"
        )->fetchColumn();

        $plans = (int) $this->db->query(
            "SELECT COUNT(*) FROM plano_aula p
             INNER JOIN turma_disciplina td ON (p.fk_id_turma_disciplina = td.id_turma_disciplina)
             INNER JOIN turma t ON (td.fk_id_turma = t.id_turma)
             INNER JOIN periodo_letivo pl ON (t.fk_id_periodo_letivo = pl.id_ano_letivo)
             WHERE p.revisao = 'aguardando' AND pl.fk_id_situacao_periodo_letivo = 1"
        )->fetchColumn();

        $gradeRequests = count(Container::getModel('Admin\\Assessments')->pendingGradeRequests());

        $counts = [
            'guides' => $guides,
            'certificates' => $certificates,
            'occurrences' => $occurrences,
            'plans' => $plans,
            'gradeRequests' => $gradeRequests,
            'total' => $guides + $certificates + $occurrences + $plans + $gradeRequests,
        ];

        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['adminInboxCounts'] = ['at' => time(), 'data' => $counts];

        return $counts;
    }
}
