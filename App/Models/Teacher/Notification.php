<?php

namespace App\Models\Teacher;

use MF\Model\Model;

/**
 * Notificações do professor (sininho), fora do mural (database/45_revisao_planejamento_notificacao.sql).
 * Geradas pela revisão do planejamento e pela chamada de atenção da coordenação.
 */
class Notification extends Model
{

    // tipo => [rótulo, ícone]
    const TYPES = [
        'plano_aprovado' => ['Planejamento aprovado', 'fa-check-circle'],
        'plano_pendencia' => ['Pendência no planejamento', 'fa-exclamation-triangle'],
        'plano_editado' => ['Planejamento editado pela coordenação', 'fa-pen'],
        'atraso_planejamento' => ['Atraso no planejamento', 'fa-clock'],
        'atraso_registro' => ['Atraso no registro de aula', 'fa-clock'],
        'atraso_notas' => ['Atraso no lançamento de notas', 'fa-clock'],
        'atencao' => ['Chamada de atenção', 'fa-bell'],
        'nota_solicitacao' => ['Pedido de alteração de nota', 'fa-marker'],
        'nota_alterada' => ['Nota alterada pela coordenação', 'fa-pen'],
    ];

    // tipos que a coordenação escolhe na chamada de atenção
    const ATTENTION = ['atraso_planejamento', 'atraso_registro', 'atraso_notas', 'atencao'];


    public function create($teacherId, $type, $text, $link = null, $planId = null, $adminId = null, $examId = null)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO notificacao (fk_id_professor, tipo, texto, link, fk_id_plano, fk_id_administrador, fk_id_avaliacao)
             VALUES (:teacher, :type, :text, :link, :plan, :admin, :exam) RETURNING id_notificacao"
        );
        $stmt->execute([
            ':teacher' => (int) $teacherId,
            ':type' => $type,
            ':text' => mb_substr($text, 0, 500),
            ':link' => $link,
            ':plan' => $planId ?: null,
            ':admin' => $adminId ?: null,
            ':exam' => $examId ?: null,
        ]);

        return (int) $stmt->fetchColumn();
    }


    public function unreadCount($teacherId)
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM notificacao WHERE fk_id_professor = :teacher AND lida_em IS NULL");
        $stmt->execute([':teacher' => (int) $teacherId]);

        return (int) $stmt->fetchColumn();
    }


    /**
     * Últimas notificações do professor, com quem enviou
     */
    public function recent($teacherId, $limit = 50)
    {
        $stmt = $this->db->prepare(
            "SELECT n.id_notificacao AS id, n.tipo AS type, n.texto AS text, n.link, n.lida_em IS NOT NULL AS read,
                    TO_CHAR(n.criado_em, 'DD/MM/YYYY HH24:MI') AS created_at, a.nome_administrador AS author
             FROM notificacao n
             LEFT JOIN administrador a ON (a.id_administrador = n.fk_id_administrador)
             WHERE n.fk_id_professor = :teacher
             ORDER BY n.criado_em DESC, n.id_notificacao DESC
             LIMIT " . (int) $limit
        );
        $stmt->execute([':teacher' => (int) $teacherId]);

        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }


    public function markAllRead($teacherId)
    {
        return $this->db->prepare("UPDATE notificacao SET lida_em = CURRENT_TIMESTAMP WHERE fk_id_professor = :teacher AND lida_em IS NULL")
            ->execute([':teacher' => (int) $teacherId]);
    }
}
