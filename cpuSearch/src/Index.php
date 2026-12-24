<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\App;
use Dotclear\Schema\Status\Post;
use Throwable;

/**
 * Index de recherche : une ligne par catégorie, série, émission, billet, page et mot-clé.
 *
 * La table est créée et remplie à l'installation, puis mise à jour à chaque changement signalé par Dotclear.
 * Les billets non publiés ou programmés y sont aussi, avec leur état et leur date : ils ne sont pas montrés
 * aux visiteurs, et passent à « publié » quand Dotclear les publie.
 *
 * Elle n'a volontairement pas d'index GIN. Quelques milliers de lignes se parcourent en quelques
 * millisecondes, et un index sur une colonne tsvector, type que Dotclear ne connaît pas, fait échouer
 * Structure::synchronize(), donc les mises à jour de Dotclear et l'installation d'autres plugins.
 */
class Index
{
    /** Nombre de mots pris en compte dans une recherche */
    private const MAX_WORDS = 20;

    /** Caractères indexés par champ : au-delà de 1 Mo, PostgreSQL refuserait le tsvector */
    private const MAX_LENGTH = 200000;

    /**
     * La table existe-t-elle, pour cette version du plugin ? La version est notée en commentaire de la table.
     *
     * Ce n'est pas le cas avant l'installation, ni avec une autre base que PostgreSQL.
     */
    public static function isReady(): bool
    {
        $con = App::db()->con();

        return $con->syntax() === 'postgresql'
            && $con->select('SELECT obj_description(to_regclass(' . self::quote(self::table()) . "), 'pg_class')")->f(0) === self::version();
    }

    /**
     * Crée la table et indexe tous les contenus, en repartant de zéro.
     */
    public static function build(): void
    {
        $con = App::db()->con();
        $con->begin();

        try {
            $con->execute('DROP TABLE IF EXISTS ' . self::table());
            $con->execute(
                'CREATE TABLE ' . self::table() . ' ('
                . 'blog_id varchar(32) NOT NULL, kind smallint NOT NULL, ref varchar(255) NOT NULL,'
                . ' status smallint NOT NULL, dt timestamp, version varchar(32) NOT NULL, words tsvector NOT NULL,'
                . ' PRIMARY KEY (blog_id, kind, ref))'
            );
            $con->execute('COMMENT ON TABLE ' . self::table() . ' IS ' . self::quote(self::version()));
            self::update();
            $con->commit();
        } catch (Throwable $e) {
            $con->rollback();

            throw $e;
        }
    }

    /**
     * Indexe les contenus nouveaux ou modifiés, et retire ceux qui n'existent plus.
     */
    public static function update(): void
    {
        if (!self::isReady()) {
            return;
        }

        $rs = App::db()->con()->select(
            'SELECT blog_id, kind, ref, S.version FROM (' . Source::inventory() . ') S'
            . ' FULL JOIN ' . self::table() . ' I USING (blog_id, kind, ref) WHERE S.version IS DISTINCT FROM I.version'
        );
        while ($rs->fetch()) {
            self::write((string) $rs->f('blog_id'), Kind::from((int) $rs->f('kind')), (string) $rs->f('ref'), $rs->f('version'));
        }
    }

    /**
     * Cherche tous les mots, dans l'ordre d'affichage : titres, puis textes, puis commentaires ;
     * à l'intérieur, selon l'ordre des types ; puis le plus récent, ou le nom le plus court.
     *
     * @return list<array{kind: Kind, ref: string, field: string}>
     */
    public static function search(string $search): array
    {
        $words = self::words($search);
        if ($words === []) {
            return [];
        }

        // Articles que le dictionnaire français n'ignore pas (« à » est devenu « a »)
        $words = array_diff($words, ['a', 'les']) ?: $words;

        // Si rien ne correspond, on accepte aussi les débuts de mots dans les textes et les commentaires
        return self::query('french', array_map(fn (string $word): string => $word . ':', $words))
            ?: self::query('simple', array_map(fn (string $word): string => $word . (mb_strlen($word) > 3 ? ':*' : ':'), $words));
    }

    /**
     * Noms à proposer à qui tape ces lettres : ceux dont un mot commence ainsi, dans l'ordre des types.
     *
     * @return string[]
     */
    public static function names(string $letters): array
    {
        $words = self::words($letters);
        if ($words === []) {
            return [];
        }

        $posts  = implode(', ', [Kind::Show->value, Kind::Post->value, Kind::Page->value]);
        $prefix = App::db()->con()->prefix();
        $rs     = App::db()->con()->select(
            'SELECT coalesce(C.cat_title, P.post_title, I.ref) AS name FROM ' . self::table() . ' I'
            . " LEFT JOIN {$prefix}category C ON I.kind = " . Kind::Category->value . ' AND C.cat_id::text = I.ref'
            . " LEFT JOIN {$prefix}post P ON I.kind IN ({$posts}) AND P.post_id::text = I.ref"
            . ' WHERE I.blog_id = ' . self::quote(App::blog()->id()) . ' AND I.status = ' . Post::PUBLISHED
            . " AND I.words @@ to_tsquery('simple', " . self::quote(implode(':A & ', $words) . ':*A') . ')'
            . ' ORDER BY I.kind, I.dt DESC, name'
        );

        $names = [];
        while ($rs->fetch()) {
            // Un même nom peut être une catégorie et un mot-clé : une seule suggestion
            $names[mb_strtolower($rs->f('name'))] ??= $rs->f('name');
        }

        return array_values($names);
    }

    /**
     * @return string[]
     */
    private static function words(string $search): array
    {
        return array_slice(array_unique(array_filter(explode(' ', Words::fold($search)), strlen(...))), 0, self::MAX_WORDS);
    }

    /**
     * @param string[] $words Mots suivis de « : », ou de « :* » pour un début de mot
     *
     * @return list<array{kind: Kind, ref: string, field: string}>
     */
    private static function query(string $config, array $words): array
    {
        // Poids : A titre, B texte, C commentaires, D noms de la catégorie, de la série et des mots-clés
        // du billet. Ces noms complètent une recherche (« interview linux ») sans suffire à eux seuls :
        // la catégorie, la série et le mot-clé sont déjà des résultats.
        $match = function (string $weights) use ($config, $words): string {
            $all = implode($weights . 'D & ', $words) . $weights . 'D';
            $any = implode($weights . ' | ', $words) . $weights;

            return "words @@ to_tsquery('" . $config . "', " . self::quote('(' . $all . ') & (' . $any . ')') . ')';
        };

        $rs = App::db()->con()->select(
            'SELECT kind, ref,'
            . ' CASE WHEN ' . $match('A') . ' THEN 1 WHEN ' . $match('AB') . ' THEN 2 ELSE 3 END AS field'
            . ' FROM ' . self::table()
            . ' WHERE blog_id = ' . self::quote(App::blog()->id()) . ' AND status = ' . Post::PUBLISHED . ' AND ' . $match('ABC')
            . ' ORDER BY field, kind, dt DESC NULLS LAST, length(words), ref'
        );

        $found = [];
        while ($rs->fetch()) {
            $found[] = [
                'kind'  => Kind::from((int) $rs->f('kind')),
                'ref'   => (string) $rs->f('ref'),
                'field' => [1 => 'title', 2 => 'text', 3 => 'comments'][(int) $rs->f('field')],
            ];
        }

        return $found;
    }

    private static function table(): string
    {
        return App::db()->con()->prefix() . 'cpu_search';
    }

    private static function version(): string
    {
        return (string) App::plugins()->moduleInfo(My::id(), 'version');
    }

    private static function quote(string $value): string
    {
        return "'" . App::db()->con()->escapeStr($value) . "'";
    }

    /**
     * Écrit une ligne, ou la supprime si le contenu n'a plus de version.
     */
    private static function write(string $blog, Kind $kind, string $ref, ?string $version): void
    {
        $key = ['blog_id' => self::quote($blog), 'kind' => $kind->value, 'ref' => self::quote($ref)];

        if ($version === null) {
            App::db()->con()->execute('DELETE FROM ' . self::table() . ' WHERE (blog_id, kind, ref) = (' . implode(', ', $key) . ')');

            return;
        }

        $item = Source::read($kind, $ref);
        $row  = [
            ...$key,
            'status'  => $item['status'],
            'dt'      => $item['dt'] === null ? 'NULL' : self::quote($item['dt']),
            'version' => self::quote($version),
            'words'   => self::vector($item),
        ];

        App::db()->con()->execute(
            'INSERT INTO ' . self::table() . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', $row) . ')'
            . ' ON CONFLICT (blog_id, kind, ref) DO UPDATE SET'
            . ' status = EXCLUDED.status, dt = EXCLUDED.dt, version = EXCLUDED.version, words = EXCLUDED.words'
        );
    }

    /**
     * @param array{title: string, text: string, comments: string, names: string} $item
     */
    private static function vector(array $item): string
    {
        $vectors = [];
        foreach (['title' => 'A', 'text' => 'B', 'comments' => 'C', 'names' => 'D'] as $field => $weight) {
            $words = mb_substr(Words::fold($item[$field]), 0, self::MAX_LENGTH);
            // Racines françaises, et mots entiers pour ceux que le dictionnaire ignore (« son », « AI »)
            $entire    = $field === 'title' ? $words . ' ' . Words::beginnings($words) : $words;
            $vectors[] = "setweight(to_tsvector('french', " . self::quote($words) . ") || to_tsvector('simple', " . self::quote($entire) . "), '" . $weight . "')";
        }

        return implode(' || ', $vectors);
    }
}
