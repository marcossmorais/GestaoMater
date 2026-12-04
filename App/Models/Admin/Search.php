<?php

namespace App\Models\Admin;

use MF\Model\Model;

/**
 * Busca global do topo do portal Admin: alunos (matrícula ativa), professores e turmas do período ativo.
 * Não grava o termo buscado em log (LGPD).
 */
class Search extends Model
{

    private const ACCENT_FROM = 'áàâãäéèêëíìîïóòôõöúùûüçñ';
    private const ACCENT_TO   = 'aaaaaeeeeiiiiooooouuuucn';


    private static function normExpr(string $sqlExpr): string
    {
        return "translate(lower($sqlExpr), '" . self::ACCENT_FROM . "', '" . self::ACCENT_TO . "')";
    }


    private static function normalizeTerm(string $raw): string
    {
        $clean = mb_strtolower(trim($raw), 'UTF-8');
        $clean = strtr($clean, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);

        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $clean);
    }


    /**
     * @return array{students: array[], teachers: array[], classes: array[]}
     */
    public function find(string $raw): array
    {
        $q = trim($raw);
        if (mb_strlen($q, 'UTF-8') < 2) {
            return ['students' => [], 'teachers' => [], 'classes' => []];
        }

        $q = mb_substr($q, 0, 80, 'UTF-8');
        $pattern = '%' . self::normalizeTerm($q) . '%';

        // Até 5 alunos com matrícula ativa no período letivo ativo
        $stmtStudents = $this->db->prepare(
            "SELECT m.id_matricula AS id, a.nome_aluno AS name,
                    s.sigla || ' ' || ct.cedula || ' · ' || c.sigla AS meta
             FROM matricula m
             INNER JOIN aluno a ON (m.fk_id_aluno = a.id_aluno)
             INNER JOIN turma t ON (m.fk_id_turma_matricula = t.id_turma)
             INNER JOIN periodo_letivo pl ON (t.fk_id_periodo_letivo = pl.id_ano_letivo)
             INNER JOIN serie s ON (t.fk_id_serie = s.id_serie)
             INNER JOIN cedula_turma ct ON (t.fk_id_cedula = ct.id_cedula_turma)
             INNER JOIN curso c ON (t.fk_id_curso = c.id_curso)
             WHERE pl.fk_id_situacao_periodo_letivo = 1
               AND m.fk_id_situacao_aluno = 1
               AND " . self::normExpr('a.nome_aluno') . " LIKE :q ESCAPE '\\'
             ORDER BY a.nome_aluno ASC
             LIMIT 5"
        );
        $stmtStudents->execute([':q' => $pattern]);
        $students = array_map(function ($r) {
            return [
                'id' => (int) $r->id,
                'name' => $r->name,
                'meta' => $r->meta,
                'url' => '/admin/observabilidade/aluno?id=' . (int) $r->id,
            ];
        }, $stmtStudents->fetchAll(\PDO::FETCH_OBJ));

        // Até 5 professores ativos
        $stmtTeachers = $this->db->prepare(
            "SELECT p.id_professor AS id, p.nome_professor AS name, COALESCE(p.email_professor, '') AS meta
             FROM professor p
             WHERE p.fk_id_situacao_conta_professor = 1
               AND " . self::normExpr('p.nome_professor') . " LIKE :q ESCAPE '\\'
             ORDER BY p.nome_professor ASC
             LIMIT 5"
        );
        $stmtTeachers->execute([':q' => $pattern]);
        $teachers = array_map(function ($r) {
            return [
                'id' => (int) $r->id,
                'name' => $r->name,
                'meta' => $r->meta,
                'url' => '/admin/observabilidade/professor?id=' . (int) $r->id,
            ];
        }, $stmtTeachers->fetchAll(\PDO::FETCH_OBJ));

        // Até 5 turmas do período letivo ativo
        $classLabelExpr = "s.sigla || ' ' || ct.cedula || ' · ' || c.sigla || ' · ' || tr.nome_turno";
        $stmtClasses = $this->db->prepare(
            "SELECT t.id_turma AS id, $classLabelExpr AS name, c.nome_curso AS meta
             FROM turma t
             INNER JOIN periodo_letivo pl ON (t.fk_id_periodo_letivo = pl.id_ano_letivo)
             INNER JOIN serie s ON (t.fk_id_serie = s.id_serie)
             INNER JOIN cedula_turma ct ON (t.fk_id_cedula = ct.id_cedula_turma)
             INNER JOIN curso c ON (t.fk_id_curso = c.id_curso)
             INNER JOIN turno tr ON (t.fk_id_turno = tr.id_turno)
             WHERE pl.fk_id_situacao_periodo_letivo = 1
               AND " . self::normExpr($classLabelExpr . " || ' ' || c.nome_curso") . " LIKE :q ESCAPE '\\'
             ORDER BY s.sigla ASC, ct.cedula ASC
             LIMIT 5"
        );
        $stmtClasses->execute([':q' => $pattern]);
        $classes = array_map(function ($r) {
            return [
                'id' => (int) $r->id,
                'name' => $r->name,
                'meta' => $r->meta,
                'url' => '/admin/observabilidade/turma?id=' . (int) $r->id,
            ];
        }, $stmtClasses->fetchAll(\PDO::FETCH_OBJ));

        return [
            'students' => $students,
            'teachers' => $teachers,
            'classes' => $classes,
        ];
    }
}
