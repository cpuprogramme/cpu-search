<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use ArrayObject;
use Dotclear\App;
use Dotclear\Helper\Html\Html;

/**
 * Balises de gabarit de la page de recherche.
 *
 * Un gabarit compilé reste en cache après la désactivation du plugin, d'où les class_exists().
 */
class Template
{
    /**
     * <tpl:CPUSearchResults> : boucle sur les résultats de la page.
     *
     * @param ArrayObject<string, mixed> $attr
     */
    public static function results(ArrayObject $attr, string $content): string
    {
        return '<?php foreach (class_exists(' . Results::class . '::class) ? ' . Results::class . '::page() : [] as $search_result) : ?>'
            . $content . '<?php endforeach; ?>';
    }

    /**
     * <tpl:CPUSearchResultIf type="…" in="…"> : contenu réservé à certains résultats.
     *
     * - type : category, serie, show, post, page ou tag, ou plusieurs séparés par des virgules
     * - in   : title, text ou comments, l'endroit où les mots ont été trouvés
     *
     * @param ArrayObject<string, mixed> $attr
     */
    public static function resultIf(ArrayObject $attr, string $content): string
    {
        $type  = str_replace(' ', '', (string) ($attr['type'] ?? ''));
        $field = (string) ($attr['in'] ?? '');

        return '<?php if (class_exists(' . Results::class . '::class) && '
            . Results::class . "::is('" . addslashes($type) . "', '" . addslashes($field) . "')) : ?>"
            . $content . '<?php endif; ?>';
    }

    /**
     * {{tpl:CPUSearchResultCount none="…" one="…" more="…"}} : nombre de publications de la catégorie, de la série ou du mot-clé.
     *
     * @param ArrayObject<string, mixed> $attr
     */
    public static function resultCount(ArrayObject $attr): string
    {
        return App::frontend()->template()->displayCounter(
            '(class_exists(' . Results::class . '::class) ? ' . Results::class . '::entries() : 0)',
            ['none' => '', 'one' => '%d', 'more' => '%d'],
            $attr,
            false
        );
    }

    /**
     * {{tpl:CPUSearchSuggestions}} : noms à proposer dans le champ de recherche, à placer dans un <datalist>.
     */
    public static function suggestions(): string
    {
        return '<?php foreach (class_exists(' . Index::class . '::class) ? ' . Index::class . '::names() : [] as $search_name) : ?>'
            . '<option value="<?= ' . Html::class . '::escapeHTML($search_name) ?>"><?php endforeach; ?>';
    }

    /**
     * <tpl:CPUSearchPagination> : contenu affiché s'il y a plusieurs pages ; les balises Pagination… y fonctionnent.
     *
     * @param ArrayObject<string, mixed> $attr
     */
    public static function pagination(ArrayObject $attr, string $content): string
    {
        return '<?php if (class_exists(' . Results::class . '::class) && ' . Results::class . '::paginate()) : ?>'
            . $content . '<?php endif; ?>';
    }
}
