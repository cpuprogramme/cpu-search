<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\App;
use Dotclear\Helper\Process\TraitProcess;

class Frontend
{
    use TraitProcess;

    public static function init(): bool
    {
        return self::status(My::checkContext(My::FRONTEND));
    }

    public static function process(): bool
    {
        if (!self::status()) {
            return false;
        }

        // Pas encore installé, ou base autre que PostgreSQL : la recherche de Dotclear reste en place
        if (!Index::isReady()) {
            return true;
        }

        App::behavior()->addBehaviors([
            'publicBeforeSearchCount' => Results::load(...),
            'urlHandlerBeforeGetData' => Results::count(...),
        ]);

        App::frontend()->template()->addBlock('CPUSearchResults', Template::results(...));
        App::frontend()->template()->addBlock('CPUSearchResultIf', Template::resultIf(...));
        App::frontend()->template()->addBlock('CPUSearchPagination', Template::pagination(...));
        App::frontend()->template()->addValue('CPUSearchResultCount', Template::resultCount(...));
        App::frontend()->template()->addValue('CPUSearchSuggestionsURL', Template::suggestionsUrl(...));

        FrontendUrl::register();

        return true;
    }
}
