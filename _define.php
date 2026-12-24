<?php

/**
 * cpuSearch : recherche par type de contenu, pour cpu.pm
 *
 * Réservé aux installations de Dotclear sous PostgreSQL, et c'est volontaire : l'index et le classement
 * utilisent des fonctions propres à cette base (tsvector, to_tsquery, dictionnaire français, verrous).
 * Avec une autre base, le plugin ne fait rien et la recherche de Dotclear reste en place.
 */

declare(strict_types=1);

if (isset($this) && is_object($this) && method_exists($this, 'registerModule')) {
    $this->registerModule(
        'CPU search',
        'Recherche classée par type de contenu : catégories, séries, émissions, billets, pages, mots-clés. '
            . 'Volontairement réservé aux installations de Dotclear sous PostgreSQL, dont il utilise les fonctions spécifiques.',
        'CPU',
        '1.0', // À augmenter à chaque changement de l'indexation : l'index est alors reconstruit
        [
            'requires'    => [['core', '2.40']],
            'permissions' => 'My',
            'type'        => 'plugin',
        ]
    );
}
