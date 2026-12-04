<?php

namespace App\Models\Admin;

use MF\Model\Model;

/**
 * Contadores da caixa de pendências da coordenação (badge do menu lateral e Painel).
 */
class Inbox extends Model
{

    /**
     * @return array{guides: int, certificates: int, occurrences: int, total: int}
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

        return [
            'guides' => $guides,
            'certificates' => $certificates,
            'occurrences' => $occurrences,
            'total' => $guides + $certificates + $occurrences,
        ];
    }
}
