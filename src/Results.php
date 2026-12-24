<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use ArrayObject;
use Dotclear\App;
use Dotclear\Database\MetaRecord;
use Generator;

/**
 * Résultats de la recherche en cours.
 *
 * Chaque résultat pose le contexte habituel de Dotclear (posts, categories ou meta) :
 * les balises Entry…, Category…, Serie… et Tag… s'utilisent donc normalement dans son gabarit.
 */
class Results
{
    /** @var list<array{kind: Kind, ref: string, field: string}> */
    private static array $all = [];

    /** @var array{kind: Kind, ref: string, field: string}|null */
    private static ?array $current = null;

    /**
     * Cherche dans l'index, et épargne à Dotclear sa propre recherche.
     *
     * @param ArrayObject<string, mixed> $params
     */
    public static function load(ArrayObject $params): string
    {
        Index::refresh();
        self::$all = Index::search((string) $params['search']);

        unset($params['search']);
        $params['post_id'] = 0;

        return '';
    }

    public static function count(): string
    {
        if (App::url()->isType('search')) {
            App::frontend()->search_count = count(self::$all);
        }

        return '';
    }

    /**
     * Parcourt les résultats de la page demandée.
     */
    public static function page(): Generator
    {
        $size  = (int) App::frontend()->context()->nb_entry_per_page;
        $items = array_slice(self::$all, max(0, App::frontend()->getPageNumber() - 1) * $size, $size);

        $ids   = array_column(array_filter($items, fn (array $item): bool => self::isPost($item['kind'])), 'ref');
        $posts = $ids === [] ? MetaRecord::newFromArray([]) : App::blog()->getPosts(['post_id' => $ids, 'post_type' => ['post', 'page']]);
        $rows  = [];
        while ($posts->fetch()) {
            $rows[$posts->post_id] = (int) $posts->index();
        }

        foreach ($items as $item) {
            [$name, $record] = match ($item['kind']) {
                Kind::Category         => ['categories', App::blog()->getCategories(['cat_id' => $item['ref'], 'without_empty' => true])],
                Kind::Serie, Kind::Tag => ['meta', App::meta()->getMetadata(['meta_type' => strtolower($item['kind']->name), 'meta_id' => $item['ref']])],
                default                => ['posts', isset($rows[$item['ref']]) && $posts->index($rows[$item['ref']]) ? $posts : null],
            };

            // Rien à montrer si le contenu a été retiré depuis l'indexation
            if ($record === null || $record->isEmpty()) {
                continue;
            }

            self::$current                       = $item;
            App::frontend()->context()->{$name} = $record;
            yield;
            App::frontend()->context()->{$name} = null;
        }

        self::$current = null;
    }

    /**
     * Le résultat en cours est-il d'un de ces types, trouvé à cet endroit ?
     */
    public static function is(string $types, string $field): bool
    {
        return self::$current !== null
            && ($types === '' || in_array(strtolower(self::$current['kind']->name), explode(',', $types), true))
            && ($field === '' || self::$current['field'] === $field);
    }

    /**
     * Nombre de publications de la catégorie (sous-catégories comprises), de la série ou du mot-clé en cours.
     */
    public static function entries(): int
    {
        $context = App::frontend()->context();

        return (int) match (self::$current['kind'] ?? null) {
            Kind::Category         => $context->categories->nb_total,
            Kind::Serie, Kind::Tag => $context->meta->count,
            default                => 0,
        };
    }

    /**
     * Prépare les balises Pagination… de Dotclear, et dit s'il y a plusieurs pages.
     */
    public static function paginate(): bool
    {
        $count = count(self::$all);

        App::frontend()->context()->pagination = MetaRecord::newFromArray([[$count]]);

        return $count > (int) App::frontend()->context()->nb_entry_per_page;
    }

    private static function isPost(Kind $kind): bool
    {
        return in_array($kind, [Kind::Show, Kind::Post, Kind::Page], true);
    }
}
