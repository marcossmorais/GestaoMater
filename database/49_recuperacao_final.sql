-- Mater — Migração 49: recuperação final da disciplina
-- Quem fecha o ano abaixo da média (soma dos 4 bimestres ÷ 4 < 7) faz uma recuperação final por disciplina.
-- Vale a maior nota entre a média do ano e a recuperação final (mesma lógica da recuperação do bimestre;
-- a conta fica em App/Tools/GradeSimulator::finalRecovery).
-- A recuperação final é uma avaliação marcada como recuperacao + recuperacao_final, lançada no último bimestre:
-- assim as telas que separam "regulares" (NOT recuperacao) continuam certas sem mudar.

ALTER TABLE avaliacoes ADD COLUMN IF NOT EXISTS recuperacao_final boolean NOT NULL DEFAULT false;

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'avaliacoes_final_e_recuperacao') THEN
    ALTER TABLE avaliacoes ADD CONSTRAINT avaliacoes_final_e_recuperacao CHECK (NOT recuperacao_final OR recuperacao);
  END IF;
END $$;

-- uma recuperação por bimestre (sem contar a final) e uma final por turma/disciplina
DROP INDEX IF EXISTS avaliacoes_uma_recuperacao_idx;
CREATE UNIQUE INDEX IF NOT EXISTS avaliacoes_uma_recuperacao_bimestre_idx
  ON avaliacoes (fk_id_turma_disciplina_avaliacao, fk_id_unidade_avaliacao) WHERE recuperacao AND NOT recuperacao_final;
CREATE UNIQUE INDEX IF NOT EXISTS avaliacoes_uma_recuperacao_final_idx
  ON avaliacoes (fk_id_turma_disciplina_avaliacao) WHERE recuperacao_final;
