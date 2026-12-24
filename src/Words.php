<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\Helper\Text;

/**
 * Mise en forme des mots, identique pour les contenus indexés et pour les recherches.
 */
class Words
{
    private const INLINE_TAGS = 'a|abbr|b|cite|code|del|em|i|ins|kbd|mark|q|s|small|span|strong|sub|sup|u|var';

    /**
     * Mots en minuscules, sans accents ni ponctuation, séparés par des espaces.
     */
    public static function fold(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Accents « décomposés » (e + accent combinant), puis les autres
        $text = Text::deaccent((string) preg_replace('/\p{Mn}+/u', '', $text));
        $text = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)));

        // Pluriels que le dictionnaire français sépare de leur singulier : « webmasters », « vidéos », « lois », « jeux »
        return (string) preg_replace('/\b(?:(\w{2,}er|\w{3,}[ou]|(?:emp)?loi)s|((?:en)?jeu|(?:mi)?lieu)x)\b/u', '$1$2', $text);
    }

    /**
     * Débuts de mots d'au moins 5 lettres : « crypto » trouve ainsi un titre contenant « cryptographie ».
     */
    public static function beginnings(string $folded): string
    {
        $beginnings = [];
        foreach (explode(' ', $folded) as $word) {
            for ($length = 5; $length < mb_strlen($word); $length++) {
                $beginnings[] = mb_substr($word, 0, $length);
            }
        }

        return implode(' ', $beginnings);
    }

    /**
     * Texte d'un contenu HTML, avec un espace aux limites de blocs (sinon « un</li><li>deux » donnerait « undeux »).
     */
    public static function fromHtml(?string $html): string
    {
        return strip_tags((string) preg_replace('~<(?!/?(?:' . self::INLINE_TAGS . ')\b)~i', ' <', (string) $html));
    }
}
