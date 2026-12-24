<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use ArrayObject;
use Dotclear\App;
use Dotclear\Helper\Html\Html;

/**
 * Remplace le filtre « post_words LIKE … » de Dotclear sur la page de recherche.
 * PostgreSQL filtre et classe, en une seule recherche par page.
 *
 * Rangs : 0 nom de série, 1 titre d'émission, 2 titre d'un autre billet ou d'une page,
 * puis contenus : 3 billets d'une série, 4 émissions, 5 autres.
 * À rang égal, le plus récent d'abord.
 */
class Search
{
    /** Catégorie des émissions (sous-catégories comprises) */
    private const SHOWS = 'Programmes';

    /** @var array<string, int[]> */
    private static array $cache = [];

    public static function beforeGetPosts(ArrayObject $params): string
    {
        if (!App::url()->isType('search') || !is_string($params['search'] ?? null) || $params['search'] === '') {
            return '';
        }

        // Dotclear appelle getPosts plusieurs fois par page : on ne cherche qu'une fois
        $ids = self::$cache[$params['search']] ??= self::find(new Query($params['search']));

        // Sans « search », le cœur n'applique plus son propre filtre
        unset($params['search']);
        $params['post_type'] = ['post', 'page'];

        if ($ids === []) {
            // Un post_id vide serait ignoré et renverrait tout le blog
            $params['sql'] = ($params['sql'] ?? '') . ' AND 1 = 0 ';

            return '';
        }

        // Uniquement des entiers : rien à échapper
        $params['post_id'] = $ids;
        $params['order']   = 'array_position(ARRAY[' . implode(',', $ids) . ']::bigint[], P.post_id)';

        return '';
    }

    /**
     * Identifiants des billets trouvés, du plus pertinent au moins pertinent.
     *
     * @return int[]
     */
    private static function find(Query $query): array
    {
        if ($query->words === []) {
            return [];
        }

        $series = self::inSeries($query);
        $title  = self::all($query, fn (string $word): string => self::has($query, 'post_title', $word, true));
        $show   = "(COALESCE(C.cat_url, '') = '" . self::SHOWS . "' OR COALESCE(C.cat_url, '') LIKE '" . self::SHOWS . "/%')";

        $where = [$series, $title];
        if (!$query->short) {
            // Les mots peuvent être répartis entre série, titre et texte
            $where[] = self::all($query, fn (string $word): string => '('
                . self::has($query, 'post_words', $word, false) . ' OR '
                . self::has($query, 'post_title', $word, true) . ' OR '
                . self::serie('AND ' . self::has($query, 'M.meta_id', $word, true)) . ')');
        }

        // Statut, date et mot de passe restent filtrés par le cœur
        $rs = App::blog()->getPosts([
            'post_type'  => ['post', 'page'],
            'no_content' => true,
            'sql'        => ' AND (' . implode(' OR ', $where) . ') ',
            'columns'    => [
                'CASE'
                . ' WHEN ' . $series . ' THEN 0'
                . ' WHEN ' . $title . ' AND ' . $show . ' THEN 1'
                . ' WHEN ' . $title . ' THEN 2'
                . ' WHEN ' . self::serie('') . ' THEN 3'
                . ' WHEN ' . $show . ' THEN 4'
                . ' ELSE 5 END AS cpu_rank',
            ],
            'order' => 'cpu_rank, post_dt DESC, P.post_id DESC',
        ]);

        $ids = [];
        while ($rs->fetch()) {
            $ids[] = (int) $rs->post_id;
        }

        return $ids;
    }

    /**
     * @param callable(string): string $condition
     */
    private static function all(Query $query, callable $condition): string
    {
        return '(' . implode(' AND ', array_map($condition, $query->words)) . ')';
    }

    private static function has(Query $query, string $column, string $word, bool $name): string
    {
        // post_words est déjà en minuscules et sans accents décomposés
        return $column . ($name ? ' ~* ' : ' ~ ') . "'" . App::db()->con()->escapeStr($query->pattern($word, $name)) . "'";
    }

    private static function serie(string $condition): string
    {
        return 'EXISTS (SELECT 1 FROM ' . App::db()->con()->prefix() . 'meta M'
            . " WHERE M.post_id = P.post_id AND M.meta_type = 'serie' " . $condition . ')';
    }

    private static function inSeries(Query $query): string
    {
        return self::serie('AND ' . self::all($query, fn (string $word): string => self::has($query, 'M.meta_id', $word, true)));
    }

    /**
     * {{tpl:CpuSearchSeries}} : liens vers les séries dont le nom correspond.
     */
    public static function templateSeries(ArrayObject $attr): string
    {
        // Le gabarit compilé reste en cache après désactivation du plugin : la classe peut manquer
        return '<?php if (class_exists(' . self::class . '::class)) { echo ' . self::class . '::renderSeries(); } ?>';
    }

    public static function renderSeries(): string
    {
        $query = new Query((string) (App::frontend()->search ?? ''));
        if ($query->words === []) {
            return '';
        }

        // Seulement les séries d'au moins un billet visible par tous
        $prefix = App::db()->con()->prefix();
        $rs     = App::db()->con()->select(
            'SELECT DISTINCT M.meta_id FROM ' . $prefix . 'meta M'
            . ' JOIN ' . $prefix . 'post P ON P.post_id = M.post_id'
            . " WHERE M.meta_type = 'serie' AND P.blog_id = '" . App::db()->con()->escapeStr(App::blog()->id()) . "'"
            . " AND P.post_type IN ('post', 'page') AND P.post_status = 1 AND P.post_password IS NULL"
            . ' AND ' . self::all($query, fn (string $word): string => self::has($query, 'M.meta_id', $word, true))
            . ' ORDER BY M.meta_id'
        );

        $items = '';
        while ($rs->fetch()) {
            $name = (string) $rs->meta_id;
            $url  = App::blog()->url() . App::url()->getURLFor('serie', rawurlencode($name));
            $items .= '<li><a href="' . Html::escapeHTML($url) . '">' . Html::escapeHTML($name) . '</a></li>';
        }

        return $items === '' ? '' : '<nav class="search-series" aria-label="Séries correspondantes">'
            . '<h3>Séries correspondantes</h3><ul>' . $items . '</ul></nav>';
    }
}
