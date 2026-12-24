# cpu-search
Recherche améliorée à nos besoins

Plugin Dotclear qui remplace la recherche du blog (`?q=…`) par un index PostgreSQL.

**Il ne s'adresse qu'aux installations de Dotclear sous PostgreSQL, et c'est volontaire** : l'index et le
classement utilisent des fonctions propres à cette base (`tsvector`, `to_tsquery`, dictionnaire français,
verrous). Avec MySQL, MariaDB ou SQLite, le plugin ne fait rien et la recherche de Dotclear reste en place.

## Ordre des résultats

Un résultat est une catégorie, une série, une émission, un autre billet, une page ou un mot-clé.
Les titres viennent d'abord, puis les textes, puis les commentaires ; à chaque fois, les types suivent
l'ordre de ce tableau :

| Type         | 1. Titre | 2. Texte    | 3. Commentaires |
|--------------|----------|-------------|-----------------|
| Catégorie    | nom      | description |                 |
| Série        | nom      |             |                 |
| Émission     | titre    | contenu     | commentaires    |
| Autre billet | titre    | contenu     | commentaires    |
| Page         | titre    | contenu     | commentaires    |
| Mot-clé      | nom      |             |                 |

À rang égal, le plus récent d'abord. Une émission est un billet de la catégorie `Programmes`
ou de ses sous-catégories.

## Ce qui est trouvé

- Les accents, les majuscules et les pluriels ne comptent pas : « monetique », « jeux vidéos ».
- Tous les mots doivent être présents. S'il y en a plusieurs, la catégorie, la série et les mots-clés
  d'un billet comptent aussi : « interview linux ».
- Dans les titres, un début de mot de 5 lettres suffit : « crypto » trouve « cryptographie ».
- « 257 », « 0257 » et « Ex0257 » trouvent la même émission.
- Seuls les contenus publics sont indexés : ni brouillon, ni billet protégé, ni commentaire non publié.

## Balises de gabarit

```html
<tpl:SearchResults>
	<tpl:SearchResultIf type="serie">
		<a href="{{tpl:SerieURL}}">{{tpl:SerieID encode_html="1"}}</a>
		({{tpl:SearchResultCount one="un épisode" more="%d épisodes"}})
	</tpl:SearchResultIf>
	<tpl:SearchResultIf type="show,post">
		<a href="{{tpl:EntryURL}}">{{tpl:EntryTitle encode_html="1"}}</a>
		<tpl:SearchResultIf in="comments">Trouvé dans les commentaires</tpl:SearchResultIf>
	</tpl:SearchResultIf>
</tpl:SearchResults>

<tpl:SearchPagination>
	Page {{tpl:PaginationCurrent}} / {{tpl:PaginationCounter}}
</tpl:SearchPagination>
```

| Balise              | Rôle |
|---------------------|------|
| `SearchResults`     | Boucle sur les résultats de la page |
| `SearchResultIf`    | Contenu réservé à un `type` (`category`, `serie`, `show`, `post`, `page`, `tag`) ou à un endroit, avec `in` (`title`, `text`, `comments`) |
| `SearchResultCount` | Nombre de publications de la catégorie, de la série ou du mot-clé |
| `SearchPagination`  | Contenu affiché s'il y a plusieurs pages |

À l'intérieur, les balises de Dotclear s'utilisent normalement : `Category…` pour une catégorie, `Serie…` pour
une série, `Tag…` pour un mot-clé, `Entry…` pour le reste, `Pagination…` dans `SearchPagination`.

Le thème [cpu26](https://github.com/cpuprogramme/cpu26) a un gabarit par type : `_search-category.html`,
`_search-serie.html`, `_search-show.html`, `_search-post.html`, `_search-page.html` et `_search-tag.html`.

## Index

La table `cpu_search` (précédée du préfixe de Dotclear) n'est qu'un cache : on peut la supprimer sans risque.

- Elle est créée à la première recherche, ce qui prend quelques secondes.
- La recherche qui suit un changement du blog la met à jour, en ne recalculant que les contenus modifiés.
- Pour épargner ce délai aux visiteurs, une tâche planifiée peut lancer une recherche :
  `curl -s 'https://cpu.pm/?q=cpu' > /dev/null`
- Après un changement du code d'indexation, augmenter la version dans `_define.php` la fait reconstruire.

Mesures sur 1 228 billets et pages fictifs : 83 ms par recherche contre 190 ms avec celle de Dotclear,
229 ms juste après une modification.

## Limites

- Les fautes de frappe ne sont pas corrigées, et « développeuse » ne trouve pas « développeur ».
- La recherche de l'administration n'est pas modifiée.

## Installation

Dotclear 2.40 ou plus, sous PostgreSQL. Le dossier du plugin doit s'appeler `cpuSearch` :

    git clone https://github.com/cpuprogramme/cpu-search plugins/cpuSearch

Mettre ensuite le thème à jour, puis passer par l'administration, qui termine l'installation. Si le plugin
est désactivé puis réactivé, vider le cache des gabarits depuis le module Maintenance.

Testé avec Dotclear 2.40.2, PostgreSQL 16 et PHP 8.3.

## Crédits

Claude, auditeur occasionnel, numérique et non comptabilisé dans le panel Médiamat Radio Locales, ce qu’il trouve un petit peu dommage.
