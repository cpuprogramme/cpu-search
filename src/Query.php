<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

/**
 * Mots cherchés, et leur traduction en expressions régulières PostgreSQL
 * qui ignorent les accents.
 */
class Query
{
    private const ACCENTS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'ð' => 'd',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'œ' => 'oe', 'š' => 's',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ž' => 'z',
    ];

    /** Lettre sans accent => toutes ses variantes */
    private const VARIANTS = [
        'a' => '[aàáâãäå]', 'c' => '[cç]', 'd' => '[dð]', 'e' => '[eèéêë]', 'i' => '[iìíîï]', 'n' => '[nñ]',
        'o' => '[oòóôõöø]', 's' => '[sš]', 'u' => '[uùúûü]', 'y' => '[yýÿ]', 'z' => '[zž]',
    ];

    /** Accents « décomposés » (e + accent combinant) */
    private const COMBINING = '[\u0300-\u036f]*';

    /** @var string[] */
    public readonly array $words;

    /**
     * Uniquement des mots de moins de 3 lettres (« IA », « Go ») : Dotclear ne les
     * indexe pas, on les cherche donc comme mots entiers, dans les noms seulement.
     */
    public readonly bool $short;

    public function __construct(string $search)
    {
        $words = preg_split(
            '/[^\p{L}\p{N}]+/u',
            self::fold(html_entity_decode($search, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            -1,
            PREG_SPLIT_NO_EMPTY
        ) ?: [];
        // « l'IA » : la lettre élidée ne doit pas être exigée
        $words = array_values(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 2)) ?: $words;
        $long = array_values(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 3));

        $this->short = $long === [];
        $this->words = $this->short ? $words : $long;
    }

    private static function fold(string $text): string
    {
        $text = (string) preg_replace('/\p{Mn}+/u', '', $text);

        return strtr(mb_strtolower($text), self::ACCENTS);
    }

    /**
     * Expression pour un mot. Il ne contient que des lettres et des chiffres :
     * aucun caractère spécial à protéger.
     *
     * @param bool $combining Accepte aussi les accents décomposés (plus lent, pour les textes courts)
     */
    public function pattern(string $word, bool $combining): string
    {
        $parts = preg_split('/(oe|ae)|/u', $word, -1, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $regex = '';
        foreach ($parts as $part) {
            $regex .= match ($part) {
                'oe'    => '(oe|œ)',
                'ae'    => '(ae|æ)',
                default => self::VARIANTS[$part] ?? $part,
            };
            if ($combining) {
                $regex .= self::COMBINING;
            }
        }

        return $this->short ? '(^|[^[:alnum:]])' . $regex . '($|[^[:alnum:]])' : $regex;
    }
}
