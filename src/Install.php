<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\App;
use Dotclear\Helper\Process\TraitProcess;
use Exception;

class Install
{
    use TraitProcess;

    public static function init(): bool
    {
        return self::status(My::checkContext(My::INSTALL));
    }

    public static function process(): bool
    {
        if (!self::status()) {
            return false;
        }

        if (App::db()->con()->syntax() !== 'postgresql') {
            throw new Exception('Ce plugin est volontairement réservé aux installations de Dotclear sous PostgreSQL.');
        }

        Index::build();

        // Les gabarits compilés avant l'installation ont ignoré les balises du plugin
        App::cache()->emptyTemplatesCache();

        return true;
    }
}
