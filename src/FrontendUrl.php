<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\App;
use Dotclear\Helper\Html\Html;

/**
 * Adresse des noms à proposer dans le champ de recherche : cpu-search/met répond à qui tape « met ».
 */
class FrontendUrl
{
    public static function register(): void
    {
        App::url()->register('cpuSearch', 'cpu-search', '^cpu-search/(.*)$', self::suggestions(...));
    }

    /**
     * Adresse à compléter par les premières lettres, écrite pour un attribut HTML.
     *
     * Vide si elle n'est pas enregistrée : plugin désactivé, ou pas encore installé.
     */
    public static function base(): string
    {
        $path = App::url()->getURLFor('cpuSearch');

        return $path === '' ? '' : Html::escapeHTML(App::blog()->url() . $path . '/');
    }

    public static function suggestions(?string $letters): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        // Évite de redemander la même liste à chaque lettre ajoutée
        header('Cache-Control: max-age=600');
        echo json_encode(Index::names((string) $letters), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
