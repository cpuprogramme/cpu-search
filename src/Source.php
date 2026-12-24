<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\App;
use Generator;

/**
 * Contenus à indexer.
 *
 * Tout passe par les méthodes publiques de Dotclear : seul ce que voit un visiteur est indexé.
 */
class Source
{
    /** Catégorie des émissions (sous-catégories comprises) */
    private const SHOWS = 'Programmes';

    /**
     * @return Generator<array{kind: Kind, ref: string, dt: ?string, title: string, text: string, comments: string, names: string}>
     */
    public static function all(): Generator
    {
        yield from self::categories();
        yield from self::meta('serie', Kind::Serie);
        yield from self::meta('tag', Kind::Tag);
        yield from self::posts();
    }

    private static function categories(): Generator
    {
        $rs = App::blog()->getCategories(['post_type' => 'post', 'without_empty' => true]);
        while ($rs->fetch()) {
            yield self::item(Kind::Category, $rs->cat_id, $rs->cat_title, Words::fromHtml($rs->cat_desc));
        }
    }

    private static function meta(string $type, Kind $kind): Generator
    {
        $rs = App::meta()->getMetadata(['meta_type' => $type]);
        while ($rs->fetch()) {
            yield self::item($kind, $rs->meta_id, $rs->meta_id);
        }
    }

    private static function posts(): Generator
    {
        $comments = self::comments();

        $rs = App::blog()->getPosts([
            'post_type'  => ['post', 'page'],
            'no_content' => true,
            'columns'    => ['post_excerpt_xhtml', 'post_content_xhtml'],
        ]);
        while ($rs->fetch()) {
            $category = (string) $rs->cat_url;
            $kind     = match (true) {
                $rs->post_type === 'page'                                                  => Kind::Page,
                $category === self::SHOWS || str_starts_with($category, self::SHOWS . '/') => Kind::Show,
                default                                                                    => Kind::Post,
            };
            $meta = App::meta()->getMetaArray($rs->post_meta);

            yield self::item(
                $kind,
                $rs->post_id,
                // « Ex0257 » se trouve aussi avec « 0257 » et « 257 »
                (string) preg_replace('/^Ex(0*)(\d+)/', '$0 $1$2 $2', $rs->post_title),
                Words::fromHtml($rs->post_excerpt_xhtml . ' ' . $rs->post_content_xhtml),
                $comments[$rs->post_id] ?? '',
                implode(' ', [$category, $rs->cat_title, ...($meta['serie'] ?? []), ...($meta['tag'] ?? [])]),
                $rs->post_dt
            );
        }
    }

    /**
     * Texte des commentaires publiés, par billet. Les rétroliens n'en sont pas : le thème ne les montre pas.
     *
     * @return array<int, string>
     */
    private static function comments(): array
    {
        $texts = [];

        $rs = App::blog()->getComments(['comment_trackback' => false, 'order' => 'comment_id ASC']);
        while ($rs->fetch()) {
            $texts[$rs->post_id] = ($texts[$rs->post_id] ?? '') . ' ' . Words::fromHtml($rs->comment_content);
        }

        return $texts;
    }

    /**
     * @param string $names Noms de la catégorie, de la série et des mots-clés d'un billet
     *
     * @return array{kind: Kind, ref: string, dt: ?string, title: string, text: string, comments: string, names: string}
     */
    private static function item(
        Kind $kind,
        int|string $ref,
        string $title,
        string $text = '',
        string $comments = '',
        string $names = '',
        ?string $dt = null
    ): array {
        return ['kind' => $kind, 'ref' => (string) $ref, 'dt' => $dt, 'title' => $title, 'text' => $text, 'comments' => $comments, 'names' => $names];
    }
}
