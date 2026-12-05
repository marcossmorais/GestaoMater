-- Mural como feed: data opcional da avaliação ou do evento, mostrada no quadradinho de calendário do aviso
-- (aviso da turma e aviso geral da coordenação; o "Notificar no mural" do cronograma grava a data do evento)

ALTER TABLE aviso_turma ADD COLUMN IF NOT EXISTS data_evento date;
ALTER TABLE aviso_geral ADD COLUMN IF NOT EXISTS data_evento date;
