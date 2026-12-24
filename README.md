# cpu-search
Recherche améliorée à nos besoins

Plugin Dotclear qui remplace la recherche du blog (`?q=…`) par un index PostgreSQL.

**Il ne s'adresse qu'aux installations de Dotclear sous PostgreSQL, et c'est volontaire** : l'index et le
classement utilisent des fonctions propres à cette base (`tsvector`, `to_tsquery`, dictionnaire français,
versions de lignes). Avec MySQL, MariaDB ou SQLite, le plugin refuse de s'installer et la recherche de Dotclear
reste en place.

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
- Seuls les contenus publics sont trouvés : ni brouillon, ni billet programmé ou protégé, ni commentaire non publié.

## Balises de gabarit

```html
<tpl:CPUSearchResults>
	<tpl:CPUSearchResultIf type="serie">
		<a href="{{tpl:SerieURL}}">{{tpl:SerieID encode_html="1"}}</a>
		({{tpl:CPUSearchResultCount one="un épisode" more="%d épisodes"}})
	</tpl:CPUSearchResultIf>
	<tpl:CPUSearchResultIf type="show,post">
		<a href="{{tpl:EntryURL}}">{{tpl:EntryTitle encode_html="1"}}</a>
		<tpl:CPUSearchResultIf in="comments">Trouvé dans les commentaires</tpl:CPUSearchResultIf>
	</tpl:CPUSearchResultIf>
</tpl:CPUSearchResults>

<tpl:CPUSearchPagination>
	Page {{tpl:PaginationCurrent}} / {{tpl:PaginationCounter}}
</tpl:CPUSearchPagination>
```

| Balise                 | Rôle |
|------------------------|------|
| `CPUSearchResults`     | Boucle sur les résultats de la page |
| `CPUSearchResultIf`    | Contenu réservé à un `type` (`category`, `serie`, `show`, `post`, `page`, `tag`) ou à un endroit, avec `in` (`title`, `text`, `comments`) |
| `CPUSearchResultCount` | Nombre de publications de la catégorie, de la série ou du mot-clé |
| `CPUSearchPagination`  | Contenu affiché s'il y a plusieurs pages |
| `CPUSearchSuggestionsURL` | Adresse des noms à proposer pendant la frappe : voir [Autocomplétion](#autocomplétion) |

À l'intérieur, les balises de Dotclear s'utilisent normalement : `Category…` pour une catégorie, `Serie…` pour
une série, `Tag…` pour un mot-clé, `Entry…` pour le reste, `Pagination…` dans `CPUSearchPagination`.

Le thème [cpu26](https://github.com/cpuprogramme/cpu26) a un gabarit par type : `_search-category.html`,
`_search-serie.html`, `_search-show.html`, `_search-post.html`, `_search-page.html` et `_search-tag.html`.

## Autocomplétion

`CPUSearchSuggestionsURL` s'utilise sur toutes les pages. C'est une adresse à compléter par les premières lettres
tapées : elle renvoie en JSON les noms et les titres dont un mot commence ainsi, sans tenir compte des accents, dans
l'ordre des résultats de recherche. `https://cpu.pm/cpu-search/met` donne par exemple :

```json
["Météo", "La météo instantanée des messageries", "Météo Révolutionnaire du 2 Thermidor, An II", "Météo typographique"]
```

La balise est vide tant que l'index n'est pas prêt. Le thème cpu26 place l'adresse dans le formulaire de recherche :

```html
<input type="search" name="q" id="q" list="suggestions" autocomplete="off" />
<datalist id="suggestions" data-url="{{tpl:CPUSearchSuggestionsURL}}"></datalist>
```

puis charge la liste à partir de trois lettres, avec `suggest()` dans `scripts/interactions.js`. Le navigateur affiche
la liste et l'affine au fil de la frappe.

## Index

L'installation crée la table `cpu_search` (précédée du préfixe de Dotclear) et y met tous les contenus, ce qui
prend quelques secondes. Dotclear la tient ensuite à jour à chaque changement :

- billet, page, catégorie, série, mot-clé ou commentaire modifié dans l'administration ;
- commentaire déposé par un visiteur ;
- publication d'un billet programmé, que Dotclear fait à la première visite qui suit l'heure prévue.

Seuls les contenus modifiés sont réindexés.

| Colonne                  | Contenu |
|--------------------------|---------|
| `blog_id`, `kind`, `ref` | Blog, type de résultat (`cpuSearch/src/Kind.php`) et identifiant |
| `status`                 | État du billet : 1 publié, -1 programmé, 0 non publié, -2 en attente |
| `dt`                     | Date du billet, dans le futur s'il est programmé |
| `version`                | Change en même temps que le contenu : c'est ainsi qu'une modification est repérée |
| `words`                  | Mots, avec leur poids : titre, texte, commentaires, puis noms de la catégorie, des séries et des mots-clés |

Les visiteurs ne trouvent que les billets publiés. Les billets protégés par mot de passe ne sont pas indexés.

Si la base est modifiée sans passer par Dotclear, l'index se remet à jour au changement suivant. Pour le
reconstruire tout de suite, cliquer sur « Désinstaller » dans la liste des plugins : Dotclear le réinstalle aussitôt.

Mesures sur 1 228 billets et pages fictifs : 49 ms par recherche contre 138 ms avec celle de Dotclear,
0,14 s de plus pour enregistrer un billet à dix mots-clés, 5 s à l'installation.

## Limites

- Les fautes de frappe ne sont pas corrigées, et « développeuse » ne trouve pas « développeur ».
- La recherche de l'administration n'est pas modifiée.

## Installation

Dotclear 2.40 ou plus, sous PostgreSQL. Le plugin est dans le dossier `cpuSearch` de ce dépôt : copier ce dossier
dans `plugins`, ou y créer un lien vers lui, sans changer son nom.

    git clone https://github.com/cpuprogramme/cpu-search
    cp -r cpu-search/cpuSearch /chemin/de/dotclear/plugins/

Mettre ensuite le thème à jour, puis passer par l'administration, qui termine l'installation. D'ici là, la
recherche de Dotclear reste en place. Si le plugin est désactivé puis réactivé, vider le cache des gabarits depuis
le module Maintenance.

Testé avec Dotclear 2.40.2, PostgreSQL 16 et PHP 8.3.

## Crédits

Claude, auditeur occasionnel, numérique et non comptabilisé dans le panel Médiamat Radio Locales, ce qu’il trouve un petit peu dommage.
