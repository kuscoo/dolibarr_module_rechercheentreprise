# Recherche Entreprise pour [DOLIBARR ERP & CRM](https://www.dolibarr.org)

## Caractéristiques
Module permettant de rechercher une entreprise ou une association française depuis la fiche tiers, puis de préremplir celle-ci :
- Recherche par nom, adresse, SIREN ou SIRET, à la création ou à la modification d'un tiers
- Recherche autour d'un point, à partir de coordonnées GPS et d'un rayon
- Filtres : département ou code postal, entreprises en activité, secteur d'activité, tranche d'effectif, association, entrepreneur individuel, collectivité territoriale, entrepreneur de spectacle
- Préremplissage de la fiche tiers : nom, nom alternatif, adresse, code postal, ville, département, SIREN, SIRET et code NAF 2025
- Si ces champs sont vides : numéro de TVA, numéro RNA des associations, forme juridique, effectif et type de tiers
- Calcul du numéro de TVA intracommunautaire à partir du SIREN avec le bouton « G » (France uniquement)
- Liens vers l'avis de situation de l'Insee, la fiche de l'INPI et Google Maps
- Aucune clé d'API ni inscription nécessaire

## Installation
Copiez les fichiers du module dans le dossier `custom/rechercheentreprise` de votre Dolibarr, puis activez le module depuis `Accueil > Configuration > Modules/Applications`.

Le dossier doit s'appeler exactement `rechercheentreprise`. Dolibarr peut être installé à la racine du site ou dans un sous-dossier.

Si le module Fetch Annuaires est installé, il est désactivé automatiquement à l'activation de celui-ci : les deux ne peuvent pas fonctionner ensemble. Ses réglages ne sont pas repris.

## Configuration
La page de configuration du module permet de choisir :
- le nombre d'entreprises affichées par page
- le nombre d'établissements affichés par entreprise
- la recherche limitée ou non aux entreprises en activité
- le rayon de recherche autour d'un point GPS (50 km maximum)
- la casse du nom et du nom alternatif, et celle de l'adresse et de la ville : majuscules initiales, première lettre seulement ou tel quel (l'API fournit des textes en majuscules et sans accents)
- l'effectif et le type de tiers à utiliser dans vos dictionnaires

Les dictionnaires de Dolibarr ne sont jamais modifiés : si une entrée a été supprimée ou désactivée, le champ reste vide et un message l'indique.

## Actions de masse
L'onglet « Actions de masse » de la configuration, réservé aux administrateurs, traite les tiers français déjà enregistrés :
- compléter les champs vides des tiers ayant un SIREN ou un SIRET
- remplacer les anciens codes NAF par les codes NAF 2025
- retrouver les SIREN et SIRET manquants, d'après le nom et le code postal
- repérer les entreprises cessées et les établissements fermés
- comparer les noms et adresses avec ceux de l'API
- contrôler la validité et la cohérence des SIREN et SIRET, sans appel de l'API
- harmoniser la casse des textes entièrement en majuscules, sans appel de l'API

L'analyse ne modifie rien : elle prépare des propositions, et seules les lignes cochées sont appliquées. Un export CSV donne les valeurs avant et après.

Les particuliers (type « Particulier », ou tiers lié à un adhérent personne physique) sont exclus de la recherche par nom. Les tiers dont la nature est inconnue ne sont recherchés que si vous les cochez.

## Limites
- La recherche ne porte que sur les entreprises et associations françaises.
- L'API est limitée à 7 requêtes par seconde et par adresse IP :
  - une action de masse envoie ses requêtes l'une après l'autre, 5 par seconde au maximum, même quand un tiers en demande plusieurs ou que plusieurs analyses sont lancées en même temps. Si l'API signale malgré tout que la limite est atteinte, l'analyse attend le délai demandé par l'API, puis reprend.
  - l'API limite aussi l'ensemble d'un hébergeur à 30 requêtes par seconde : sur un hébergement partagé, elle peut donc refuser des requêtes à cause d'autres sites.
  - depuis une fiche tiers, chaque recherche part du navigateur de l'utilisateur, sans limitation par le module. La limite peut être atteinte si de nombreux utilisateurs partagent la même connexion ; un message l'indique alors.
- L'API ne donne pas accès à toute la base Sirene : la liste des établissements d'une entreprise peut être incomplète.

## Données utilisées
Les recherches faites depuis une fiche tiers sont envoyées par le navigateur de l'utilisateur, et celles des actions de masse par le serveur Dolibarr, à l'[API Recherche d'entreprises](https://www.data.gouv.fr/dataservices/api-recherche-dentreprises/), qui s'appuie notamment sur la base Sirene de l'Insee.

- API Recherche d'entreprises : [Licence Ouverte etalab-2.0](https://github.com/etalab/licence-ouverte/blob/master/LO.md)
- INPI : [conditions générales d'utilisation](https://data.inpi.fr/content/editorial/cgu)

Ce module n'est pas un service officiel et n'est affilié ni à l'Insee, ni à l'INPI, ni à l'État.

## Traductions/Translations
Le module est disponible en français et en anglais. La fenêtre de recherche n'existe qu'en français. Les traductions peuvent être complétées manuellement en éditant les fichiers du répertoire `langs`.
The module is available in French and English. The search window is in French only. Translations can be completed manually by editing files in the `langs` directory.

## Améliorer le module
Si vous souhaitez participer à l'amélioration de ce module, n'hésitez pas à rejoindre le [projet sur GitHub](https://github.com/kuscoo/dolibarr_module_rechercheentreprise)

En cas de bug ou si vous avez des propositions d'amélioration, n'hésitez pas à [créer une nouvelle issue](https://github.com/kuscoo/dolibarr_module_rechercheentreprise/issues)

Le remplissage de la fiche tiers se trouve dans `js/rechercheentreprise_form.js`. Les fichiers de `js/dist/` (fenêtre de recherche) sont compilés et minifiés avec webpack. Leurs sources ne sont pas encore disponibles dans ce dépôt.

## Crédits
Ce module est basé sur [Fetch Annuaires](https://sourceforge.net/projects/fetch-annuaires/) 1.3, créé par Herm Bru. Il est modifié par [kuscoo](https://github.com/kuscoo) depuis le 28 décembre 2026 ; les changements sont listés dans le fichier `ChangeLog.md`.

## Licences
Le module est sous la licence [GPLv3 (GNU/GPL v3)](https://www.gnu.org/licenses/gpl-3.0.html) ou ultérieure, comme le module d'origine. Voir le fichier `COPYING`.
