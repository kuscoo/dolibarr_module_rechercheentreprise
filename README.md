# Recherche Entreprise pour [DOLIBARR ERP & CRM](https://www.dolibarr.org)

## Caractéristiques
Module permettant de rechercher une entreprise ou une association française depuis la fiche tiers, puis de préremplir celle-ci :
- Recherche par nom, adresse, SIREN ou SIRET, à la création ou à la modification d'un tiers
- Recherche autour d'un point, à partir de coordonnées GPS et d'un rayon
- Filtres : département ou code postal, entreprises en activité, secteur d'activité, tranche d'effectif, association, entrepreneur individuel, collectivité territoriale, entrepreneur de spectacle
- Préremplissage de la fiche tiers : nom, nom alternatif, adresse, code postal, ville, département, SIREN, SIRET et code NAF 2025
- Si ces champs sont vides : numéro de TVA, numéro RNA des associations, forme juridique, effectif et type de tiers
- Génération du numéro de TVA intracommunautaire (France uniquement) et vérification auprès du service européen VIES
- Liens vers l'avis de situation de l'Insee, la fiche de l'INPI et Google Maps
- Aucune clé d'API ni inscription nécessaire

## Installation
Copiez les fichiers du module dans le dossier `custom/rechercheentreprise` de votre Dolibarr, puis activez le module depuis `Accueil > Configuration > Modules/Applications`.

Le dossier doit s'appeler exactement `rechercheentreprise` et se trouver dans `/custom/`, à la racine du site : ce chemin est inscrit dans les fichiers JavaScript.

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

## Limites
- La recherche ne porte que sur les entreprises et associations françaises.
- L'API est limitée à 7 requêtes par seconde et par adresse IP. Le module ne contrôle pas cette limite, qui peut être atteinte si de nombreux utilisateurs partagent la même connexion.
- L'API ne donne pas accès à toute la base Sirene : la liste des établissements d'une entreprise peut être incomplète.

## Données utilisées
Les recherches sont envoyées par le navigateur de l'utilisateur à l'[API Recherche d'entreprises](https://www.data.gouv.fr/dataservices/api-recherche-dentreprises/), qui s'appuie notamment sur la base Sirene de l'Insee. La vérification des numéros de TVA passe par le serveur Dolibarr, qui interroge le service VIES de la Commission européenne.

- API Recherche d'entreprises : [Licence Ouverte etalab-2.0](https://github.com/etalab/licence-ouverte/blob/master/LO.md)
- INPI : [conditions générales d'utilisation](https://data.inpi.fr/content/editorial/cgu)

Ce module n'est pas un service officiel et n'est affilié ni à l'Insee, ni à l'INPI, ni à l'État.

## Nous soutenir
Nous avons consacré du temps bénévole pour créer un module utile à tous. Si vous souhaitez soutenir notre association et nous aider à développer de nouveaux modules, n’hésitez pas à nous encourager :
[Faire un don à l'association disQutons](https://disqutons.fr/url/don)

## Traductions/Translations
Le module est disponible en français et en anglais. La fenêtre de recherche n'existe qu'en français. Les traductions peuvent être complétées manuellement en éditant les fichiers du répertoire `langs`.
The module is available in French and English. The search window is in French only. Translations can be completed manually by editing files in the `langs` directory.

## Améliorer le module
Si vous souhaitez participer à l'amélioration de ce module, n'hésitez pas à rejoindre le [projet sur GitHub](https://github.com/disQutons/dolibarr_module_rechercheentreprise)

En cas de bug ou si vous avez des propositions d'amélioration, n'hésitez pas à [créer une nouvelle issue](https://github.com/disQutons/dolibarr_module_rechercheentreprise/issues)

Le remplissage de la fiche tiers se trouve dans `js/rechercheentreprise_form.js`. Les fichiers de `js/dist/` (fenêtre de recherche) sont compilés et minifiés avec webpack. Leurs sources ne sont pas encore disponibles dans ce dépôt.

## Crédits
Ce module est basé sur [Fetch Annuaires](https://sourceforge.net/projects/fetch-annuaires/) 1.3, créé par Herm Bru. Il est modifié par disQutons depuis le 28 décembre 2026 ; les changements sont listés dans le fichier `ChangeLog.md`.

## Licences
Le module est sous la licence [GPLv3 (GNU/GPL v3)](https://www.gnu.org/licenses/gpl-3.0.html) ou ultérieure, comme le module d'origine. Voir le fichier `COPYING`.
