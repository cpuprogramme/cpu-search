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

        // L'index est propre à PostgreSQL : ailleurs, la recherche de Dotclear reste en place
        if (App::db()->con()->syntax() !== 'postgresql') {
            return true;
        }

        App::behavior()->addBehaviors([
            'publicBeforeSearchCount' => Results::load(...),
            'urlHandlerBeforeGetData' => Results::count(...),
        ]);

        App::frontend()->template()->addBlock('SearchResults', Template::results(...));
        App::frontend()->template()->addBlock('SearchResultIf', Template::resultIf(...));
        App::frontend()->template()->addBlock('SearchPagination', Template::pagination(...));
        App::frontend()->template()->addValue('SearchResultCount', Template::resultCount(...));

        return true;
    }
}
