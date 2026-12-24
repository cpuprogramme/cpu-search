<?php

/**
 * cpuSearch : recherche par type de contenu, pour cpu.pm
 */

declare(strict_types=1);

if (isset($this) && is_object($this) && method_exists($this, 'registerModule')) {
    $this->registerModule(
        'CPU search',
        'Recherche classée par type de contenu : catégories, séries, émissions, billets, pages, mots-clés',
        'CPU',
        '1.0', // À augmenter à chaque changement de l'indexation : l'index est alors reconstruit
        [
            'requires'    => [['core', '2.40']],
            'permissions' => 'My',
            'type'        => 'plugin',
        ]
    );
}
