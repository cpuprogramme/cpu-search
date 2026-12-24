<?php

declare(strict_types=1);

namespace Dotclear\Plugin\cpuSearch;

/**
 * Types de résultats. Leur ordre est l'ordre d'affichage.
 */
enum Kind: int
{
    case Category = 1;
    case Serie    = 2;
    case Show     = 3;
    case Post     = 4;
    case Page     = 5;
    case Tag      = 6;
}
