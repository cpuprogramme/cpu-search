<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

use Dotclear\App;
use Dotclear\Helper\Process\TraitProcess;

class Prepend
{
    use TraitProcess;

    public static function init(): bool
    {
        return self::status(My::checkContext(My::PREPEND));
    }

    public static function process(): bool
    {
        if (!self::status()) {
            return false;
        }

        // Dotclear signale ainsi tout changement, dans l'administration ou non : billet, page, commentaire,
        // catégorie, série, mot-clé, et publication des billets programmés
        App::behavior()->addBehavior('coreBlogAfterTriggerBlog', Index::update(...));

        return true;
    }
}
