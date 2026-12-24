<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\App;
use Throwable;

/**
 * Index de recherche : une ligne par catégorie, série, émission, billet, page et mot-clé publics.
 *
 * La table n'est qu'un cache. Créée à la première recherche, elle est mise à jour à la recherche
 * qui suit un changement du blog : on peut la supprimer sans risque.
 *
 * Elle n'a volontairement pas d'index GIN. Quelques milliers de lignes se parcourent en quelques
 * millisecondes, et un index sur une colonne tsvector, type que Dotclear ne connaît pas, fait échouer
 * Structure::synchronize(), donc les mises à jour de Dotclear et l'installation d'autres plugins.
 */
class Index
{
    /** Nombre de mots pris en compte dans une recherche */
    private const MAX_WORDS = 20;

    /** Caractères indexés par champ : au-delà de 1 Mo, PostgreSQL refuserait le tsvector, donc toute la mise à jour */
    private const MAX_LENGTH = 200000;

    /**
     * Met l'index à jour si le blog, ou le plugin, a changé depuis la dernière fois.
     */
    public static function refresh(): void
    {
        $version = (string) App::plugins()->moduleInfo(My::id(), 'version');
        $updated = App::blog()->upddt();
        $fresh   = $version . ' ' . $updated;
        $stamp   = self::stamp();
        if ($stamp === $fresh) {
            return;
        }

        // Un seul visiteur met à jour, les autres cherchent dans l'index précédent.
        // À la première construction, il n'y en a pas encore : ils attendent.
        $lock = $stamp === null ? 'pg_advisory_xact_lock' : 'pg_try_advisory_xact_lock';

        $con = App::db()->con();
        $con->begin();

        try {
            $locked = $con->select('SELECT ' . $lock . '(hashtext(' . self::quote(self::table()) . '))')->f(0) !== 'f';
            if ($locked && self::stamp() !== $fresh) {
                self::create();
                self::update($version);
                // Un autre changement peut suivre dans la même seconde : l'index n'est alors pas tenu pour à jour
                self::write(0, '', null, $updated < time() ? $fresh : '', 'NULL');
            }

            $con->commit();
        } catch (Throwable $e) {
            $con->rollback();

            throw $e;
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
        $words = array_slice(array_unique(array_filter(explode(' ', Words::fold($search)), strlen(...))), 0, self::MAX_WORDS);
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
            . ' FROM ' . self::table() . ' WHERE blog_id = ' . self::quote(App::blog()->id()) . ' AND ' . $match('ABC')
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

    private static function quote(string $value): string
    {
        return "'" . App::db()->con()->escapeStr($value) . "'";
    }

    /**
     * Version du plugin et date du blog à la dernière mise à jour, gardées dans une ligne de type 0.
     */
    private static function stamp(): ?string
    {
        $con = App::db()->con();
        if ($con->select('SELECT to_regclass(' . self::quote(self::table()) . ')')->f(0) === null) {
            return null;
        }

        return $con->select('SELECT hash FROM ' . self::table() . ' WHERE kind = 0 AND blog_id = ' . self::quote(App::blog()->id()))->f(0);
    }

    private static function create(): void
    {
        App::db()->con()->execute(
            'CREATE TABLE IF NOT EXISTS ' . self::table() . ' ('
            . 'blog_id varchar(32) NOT NULL, kind smallint NOT NULL, ref varchar(255) NOT NULL,'
            . ' dt timestamp, hash varchar(64) NOT NULL, words tsvector, PRIMARY KEY (blog_id, kind, ref))'
        );
    }

    /**
     * Ne recalcule que les lignes dont le contenu a changé, et retire celles qui ne sont plus publiques.
     */
    private static function update(string $version): void
    {
        $con   = App::db()->con();
        $where = ' WHERE kind > 0 AND blog_id = ' . self::quote(App::blog()->id());

        $old = [];
        $rs  = $con->select('SELECT kind, ref, hash FROM ' . self::table() . $where);
        while ($rs->fetch()) {
            $old[$rs->f('kind') . ' ' . $rs->f('ref')] = $rs->f('hash');
        }

        foreach (Source::all() as $item) {
            $key  = $item['kind']->value . ' ' . $item['ref'];
            $hash = md5($version . serialize($item));
            if (($old[$key] ?? '') !== $hash) {
                self::write($item['kind']->value, $item['ref'], $item['dt'], $hash, self::vector($item));
            }

            unset($old[$key]);
        }

        foreach (array_keys($old) as $key) {
            $con->execute('DELETE FROM ' . self::table() . $where . " AND kind || ' ' || ref = " . self::quote($key));
        }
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

    private static function write(int $kind, string $ref, ?string $dt, string $hash, string $words): void
    {
        App::db()->con()->execute(
            'INSERT INTO ' . self::table() . ' (blog_id, kind, ref, dt, hash, words) VALUES ('
            . implode(', ', [self::quote(App::blog()->id()), $kind, self::quote($ref), $dt === null ? 'NULL' : self::quote($dt), self::quote($hash), $words])
            . ') ON CONFLICT (blog_id, kind, ref) DO UPDATE SET dt = EXCLUDED.dt, hash = EXCLUDED.hash, words = EXCLUDED.words'
        );
    }
}
