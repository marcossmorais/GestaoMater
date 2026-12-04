-- Mater — Migração 46: área de avaliações da coordenação (docs/PLANO_COORDENACAO.md, etapa 6).
--
-- A coordenação vê as avaliações (roteiro, dia da prova e notas), pede alteração ao professor ou altera a nota.
-- Quem lançou ou alterou cada nota, de quem e quando já fica na auditoria da nota_avaliacao (migração 10); aqui só
-- entram as notificações novas e o índice para ler o histórico de uma avaliação sem varrer a auditoria inteira.
--
-- notificacao.fk_id_avaliacao: a notificação é sobre uma avaliação (pedido de alteração ou nota alterada pela
-- coordenação); a página da avaliação lista os pedidos feitos.

ALTER TABLE notificacao ADD COLUMN IF NOT EXISTS fk_id_avaliacao integer
  REFERENCES avaliacoes (id_avaliacao) ON UPDATE CASCADE ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS notificacao_avaliacao_idx ON notificacao (fk_id_avaliacao) WHERE fk_id_avaliacao IS NOT NULL;

ALTER TABLE notificacao DROP CONSTRAINT IF EXISTS notificacao_tipo_check;
ALTER TABLE notificacao ADD CONSTRAINT notificacao_tipo_check CHECK (tipo IN ('plano_aprovado', 'plano_pendencia', 'plano_editado',
  'atraso_planejamento', 'atraso_registro', 'atraso_notas', 'atencao', 'nota_solicitacao', 'nota_alterada'));

-- histórico das notas de uma avaliação (INSERT/UPDATE em depois, DELETE em antes)
CREATE INDEX IF NOT EXISTS auditoria_nota_avaliacao_idx ON auditoria (((COALESCE(depois, antes)->>'fk_id_avaliacao')))
  WHERE entidade = 'nota_avaliacao';
