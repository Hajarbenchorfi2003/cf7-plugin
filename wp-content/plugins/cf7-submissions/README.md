# CF7 Submissions

Plugin WordPress indépendant qui enregistre et gère les soumissions de Contact Form 7 dans une table dédiée.

## Fonctionnalités

- Capture des soumissions CF7 validées, avant l'envoi de l'e-mail, afin que les données restent disponibles même si la livraison échoue.
- Stockage générique des champs sous forme JSON : aucun champ propre à un formulaire n'est codé en dur.
- Conservation de l'ordre des champs et prise en charge des tableaux de valeurs (cases à cocher et sélections multiples).
- Enregistrement de l'identifiant et du nom du formulaire, de la date UTC, du statut final CF7 et des cinq champs UTM dans des colonnes dédiées.
- Valeur `direct` appliquée à chaque champ UTM absent ou vide dès l'insertion en base.
- Respect de la directive CF7 `do_not_store`.
- Page d'administration avec recherche, filtres par formulaire et date, pagination, détails et suppression individuelle ou en lot.
- Export CSV filtré : une ligne par soumission et des en-têtes synchronisés avec la vue choisie dans le filtre Formulaire.
- Réglage de désinstallation : les données sont conservées par défaut et peuvent être supprimées explicitement.

## Prérequis

- WordPress 6.2 ou ultérieur.
- PHP 7.4 ou ultérieur.
- Contact Form 7 actif pour capturer les soumissions.

## Installation

1. Copier le dossier `cf7-submissions` dans `wp-content/plugins/`.
2. Activer **CF7 Submissions** depuis **Extensions > Extensions installées**.
3. Vérifier que Contact Form 7 est actif.
4. Ouvrir **CF7 Submissions** dans le tableau de bord WordPress.

La table est créée à l'activation. Le plugin vérifie aussi la version du schéma au chargement et applique les mises à niveau nécessaires.

## Stockage

Le plugin crée une table nommée `{$wpdb->prefix}cf7_submissions`. Elle contient des métadonnées communes (ID de formulaire, titre, date UTC, statut), cinq colonnes UTM dédiées et les champs soumis en JSON. À chaque insertion, les champs `utm_source`, `utm_medium`, `utm_campaign`, `utm_term` et `utm_content` sont extraits automatiquement ; une valeur manquante ou vide devient `direct`. Les valeurs UTM canoniques sont aussi incluses dans le JSON. Les modifications apportées aux autres champs des formulaires ne nécessitent pas de changement de schéma ni de configuration du plugin.

Les noms des fichiers téléversés sont enregistrés. Le plugin ne copie pas les fichiers eux-mêmes : Contact Form 7 gère leur stockage temporaire et leur suppression.

## Statuts

La ligne est insérée avec le statut `pending` au début du traitement. Après le traitement CF7, le statut est remplacé par le résultat final, par exemple `mail_sent`, `mail_failed` ou `aborted`.

Les soumissions invalides ou reconnues comme spam ne passent pas par le hook de capture et ne sont donc pas stockées. Les anciennes lignes antérieures à l'ajout de la colonne `status` reçoivent la valeur par défaut `pending`.

## Administration et export

L'accès à la liste, aux détails, à la suppression, aux réglages et à l'export est réservé aux utilisateurs ayant la capacité `manage_options`. Les actions de suppression et d'export utilisent des nonces.

L'export CSV respecte la recherche et les filtres de formulaire, de statut et de date. Il utilise un BOM UTF-8 pour la compatibilité Excel et garde une ligne par soumission. Sans formulaire sélectionné, le CSV contient `ID`, `Date (UTC)`, `Formulaire`, `Status`, les cinq colonnes UTM et `Submission Data`. Avec un formulaire sélectionné, il contient `ID`, `Date (UTC)`, `Status`, les cinq colonnes UTM, puis une colonne par autre champ de ce formulaire. Le tableau principal affiche uniquement `UTM Source` parmi les colonnes UTM ; les cinq valeurs restent visibles dans **View details**. Les cellules susceptibles d'être interprétées comme des formules par un tableur sont neutralisées.

La vue générale regroupe les réponses sous la forme `nom_du_champ: valeur` dans `Submission Data`. La vue d'un formulaire affiche les champs individuellement, dans l'ordre du formulaire. Les en-têtes utilisent en priorité le texte des éléments `<label>` CF7, puis le placeholder, l'attribut `aria-label` ou le titre. Sans texte descriptif, le nom technique est nettoyé et humanisé ; les champs génériques sans nom utile reçoivent un intitulé basé sur leur type, et les intitulés identiques sont numérotés. Les clés techniques restent utilisées pour lire les valeurs stockées et ne sont pas remplacées. Les champs des anciennes soumissions qui ne figurent plus dans la configuration actuelle sont conservés avec un en-tête humanisé. Le tableau, le CSV et la section **Submitted fields** de **View details** réutilisent les mêmes libellés dynamiques ; les détails affichent chaque libellé à gauche et sa valeur à droite.

Dans la vue d'un formulaire, le tableau principal affiche jusqu'à 12 champs à la fois sur les petits écrans, 13 à partir de 1280 px et 15 à partir de 1600 px. Les colonnes suivent l'ordre du formulaire ; les champs supplémentaires restent consultables dans **View details** et sont toujours inclus dans l'export CSV. Les en-têtes de champ sont limités à deux lignes et leur texte complet est disponible au survol. Le tableau peut défiler horizontalement sur les écrans étroits, et les valeurs longues reviennent à la ligne.

## Confidentialité et désinstallation

Les soumissions peuvent contenir des données personnelles. Il appartient à l'administrateur du site de définir leur durée de conservation et de traiter les demandes d'accès ou d'effacement conformément à sa politique de confidentialité.

Par défaut, la désinstallation conserve la table et les soumissions. Pour les supprimer lors de la désinstallation, ouvrir **CF7 Submissions > Settings** et cocher **Delete all stored submissions when this plugin is uninstalled**. La désactivation seule ne supprime aucune donnée.

## Structure du plugin

```text
cf7-submissions/
├── cf7-submissions.php
├── uninstall.php
├── includes/
│   ├── class-cf7s-admin.php
│   ├── class-cf7s-capture.php
│   ├── class-cf7s-database.php
│   ├── class-cf7s-export.php
│   └── class-cf7s-repository.php
└── assets/
    ├── css/admin.css
    └── js/admin.js
```

## Développement

Le plugin n'ajoute aucune dépendance PHP ou JavaScript et ne modifie aucun fichier du thème. Les valeurs sont échappées lors de leur affichage, les paramètres SQL variables utilisent `$wpdb->prepare()` ou les méthodes d'insertion/mise à jour de `$wpdb`, et les actions d'administration vérifient les capacités et les nonces.
