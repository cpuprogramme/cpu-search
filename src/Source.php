<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\App;
use Dotclear\Schema\Status\Comment;
use Dotclear\Schema\Status\Post;

/**
 * Contenus à indexer, pour tous les blogs.
 *
 * Ils sont lus directement en base : les méthodes de Dotclear ne montrent à un rédacteur que ce qu'il a
 * le droit de voir, alors que l'index ne doit pas dépendre de la personne qui enregistre un billet.
 */
class Source
{
    /** Catégorie des émissions (sous-catégories comprises) */
    private const SHOWS = 'Programmes';

    /**
     * Requête qui liste ce que l'index doit contenir, avec une version qui change en même temps que le contenu.
     *
     * Celle d'un billet vient de PostgreSQL : xmin et ctid désignent l'état d'une ligne, et changent à chaque
     * UPDATE. Dotclear en fait un sur le billet quand ses mots-clés, ses séries ou ses commentaires changent.
     */
    public static function inventory(): string
    {
        [$category, $serie, $show, $post, $page, $tag] = array_column(Kind::cases(), 'value');

        $prefix = App::db()->con()->prefix();
        $shows  = self::SHOWS;
        // Une catégorie, une série ou un mot-clé n'existe pour les visiteurs que s'il a un billet publié
        $public = "P.post_type = 'post' AND P.post_password IS NULL AND P.post_status = " . Post::PUBLISHED;

        return <<<SQL
            SELECT C.blog_id, {$category} AS kind, C.cat_id::text AS ref, md5(concat(C.cat_title, C.cat_desc)) AS version
                FROM {$prefix}category C
                WHERE EXISTS (
                    SELECT 1 FROM {$prefix}category S JOIN {$prefix}post P USING (cat_id)
                    WHERE S.blog_id = C.blog_id AND S.cat_lft BETWEEN C.cat_lft AND C.cat_rgt AND {$public}
                )
            UNION ALL
            SELECT DISTINCT P.blog_id, CASE M.meta_type WHEN 'serie' THEN {$serie} ELSE {$tag} END, M.meta_id, ''
                FROM {$prefix}meta M JOIN {$prefix}post P USING (post_id)
                WHERE M.meta_type IN ('serie', 'tag') AND {$public}
            UNION ALL
            SELECT P.blog_id,
                CASE WHEN P.post_type = 'page' THEN {$page} WHEN C.cat_url || '/' LIKE '{$shows}/%' THEN {$show} ELSE {$post} END,
                P.post_id::text, md5(concat(P.xmin, P.ctid, C.cat_url, C.cat_title))
                FROM {$prefix}post P LEFT JOIN {$prefix}category C USING (cat_id)
                WHERE P.post_type IN ('post', 'page') AND P.post_password IS NULL
            SQL;
    }

    /**
     * Textes, état et date d'un contenu.
     *
     * @return array{title: string, text: string, comments: string, names: string, status: int, dt: ?string}
     */
    public static function read(Kind $kind, string $ref): array
    {
        return match ($kind) {
            Kind::Serie, Kind::Tag => self::item($ref),
            Kind::Category         => self::category((int) $ref),
            default                => self::post((int) $ref),
        };
    }

    /**
     * @return array{title: string, text: string, comments: string, names: string, status: int, dt: ?string}
     */
    private static function category(int $id): array
    {
        $con = App::db()->con();
        $rs  = $con->select('SELECT cat_title, cat_desc FROM ' . $con->prefix() . 'category WHERE cat_id = ' . $id);

        return self::item((string) $rs->f('cat_title'), Words::fromHtml($rs->f('cat_desc')));
    }

    /**
     * @return array{title: string, text: string, comments: string, names: string, status: int, dt: ?string}
     */
    private static function post(int $id): array
    {
        $prefix = App::db()->con()->prefix();
        // Les rétroliens ne sont pas des commentaires : le thème ne les montre pas
        $published = Comment::PUBLISHED;

        $rs = App::db()->con()->select(<<<SQL
            SELECT P.post_title, P.post_excerpt_xhtml, P.post_content_xhtml, P.post_meta, P.post_status, P.post_dt, C.cat_url, C.cat_title,
                (SELECT string_agg(comment_content, ' ' ORDER BY comment_id) FROM {$prefix}comment
                    WHERE post_id = P.post_id AND comment_status = {$published} AND comment_trackback = 0) AS comments
                FROM {$prefix}post P LEFT JOIN {$prefix}category C USING (cat_id)
                WHERE P.post_id = {$id}
            SQL);
        $meta = App::meta()->getMetaArray($rs->f('post_meta'));

        return self::item(
            // « Ex0257 » se trouve aussi avec « 0257 » et « 257 »
            (string) preg_replace('/^Ex(0*)(\d+)/', '$0 $1$2 $2', (string) $rs->f('post_title')),
            Words::fromHtml($rs->f('post_excerpt_xhtml') . ' ' . $rs->f('post_content_xhtml')),
            Words::fromHtml($rs->f('comments')),
            implode(' ', [$rs->f('cat_url'), $rs->f('cat_title'), ...($meta['serie'] ?? []), ...($meta['tag'] ?? [])]),
            (int) $rs->f('post_status'),
            $rs->f('post_dt')
        );
    }

    /**
     * @param string $names Noms de la catégorie, des séries et des mots-clés d'un billet
     *
     * @return array{title: string, text: string, comments: string, names: string, status: int, dt: ?string}
     */
    private static function item(
        string $title,
        string $text = '',
        string $comments = '',
        string $names = '',
        int $status = Post::PUBLISHED,
        ?string $dt = null
    ): array {
        return ['title' => $title, 'text' => $text, 'comments' => $comments, 'names' => $names, 'status' => $status, 'dt' => $dt];
    }
}
