<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\Helper\Text;

/**
 * Mots cherchés, et leur traduction en expressions régulières PostgreSQL
 * qui ignorent les accents.
 */
class Query
{
    /**
     * Bornes : chaque mot ajoute des expressions régulières évaluées sur tous les billets,
     * une requête anonyme ne doit pas pouvoir monopoliser la base.
     */
    private const MAX_LENGTH = 200;
    private const MAX_WORDS  = 8;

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
            self::fold(mb_substr(html_entity_decode($search, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, self::MAX_LENGTH)),
            -1,
            PREG_SPLIT_NO_EMPTY
        ) ?: [];
        // « l'IA » : la lettre élidée ne doit pas être exigée
        $words = array_values(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 2)) ?: $words;
        $long = array_values(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 3));

        $this->short = $long === [];
        $this->words = array_slice(array_values(array_unique($this->short ? $words : $long)), 0, self::MAX_WORDS);
    }

    private static function fold(string $text): string
    {
        $text = (string) preg_replace('/\p{Mn}+/u', '', $text);

        return Text::deaccent(mb_strtolower($text));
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
