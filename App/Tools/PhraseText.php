<?php

namespace App\Tools;

/**
 * Frases prontas do registro de aula (etapa 8 de docs/PLANO_COORDENACAO.md). Regra pura: limpeza do texto e quais
 * frases valem para as disciplinas do registro, em que ordem. Testes em tests/PhraseTextTest.php.
 */
class PhraseText
{

    const MIN = 3;
    const MAX = 300;


    /**
     * Texto da frase sem espaços sobrando; null se curto ou longo demais
     */
    public static function clean($text)
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
        $length = mb_strlen($text);

        return $length >= self::MIN && $length <= self::MAX ? $text : null;
    }


    /**
     * Frases que valem para estas disciplinas (sem disciplina = todas), na ordem das sugestões:
     * as da disciplina antes das gerais, as do professor antes das da escola, as mais usadas antes, depois por texto.
     *
     * @param array $phrases     [['id', 'text', 'disciplineId' => int|null, 'own' => bool, 'uses' => int], …]
     * @param int[] $disciplines disciplinas do registro; vazio = só as gerais
     */
    public static function forDisciplines(array $phrases, array $disciplines)
    {
        $disciplines = array_map('intval', $disciplines);
        $list = array_values(array_filter($phrases, function ($p) use ($disciplines) {
            return $p['disciplineId'] === null || in_array((int) $p['disciplineId'], $disciplines, true);
        }));

        usort($list, function ($a, $b) {
            return [$a['disciplineId'] === null, !$a['own'], -$a['uses'], mb_strtolower($a['text'])]
                <=> [$b['disciplineId'] === null, !$b['own'], -$b['uses'], mb_strtolower($b['text'])];
        });

        return $list;
    }
}
