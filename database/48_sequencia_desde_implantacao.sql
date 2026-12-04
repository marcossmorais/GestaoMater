-- Mater — Migração 48: a trava do planejamento em sequência conta a partir da implantação.
--
-- A migração 44 liga a trava (planejamento_sequencial = true) sem data de início, e aí a sequência contaria desde o
-- primeiro dia do ano letivo: num banco que já está em uso, nenhum professor tem plano de todos os dias passados e
-- todos ficariam travados (sem planejar nem registrar a aula de hoje). Aqui a data de início vira o dia em que a
-- migração roda. Depois o admin muda em Configurações (vazio = início do ano letivo).

UPDATE configuracao SET planejamento_sequencial_desde = CURRENT_DATE WHERE planejamento_sequencial_desde IS NULL;
