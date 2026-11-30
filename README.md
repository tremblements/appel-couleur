# Contribalapelle — plugin WordPress « Dépôt contribution »

Revue Pourtant (association Tremblements). Fonction « Dépôt contribution » du cahier des charges v1 :
une personne inscrite à l'appel à contributions en cours via la billetterie HelloAsso dépose une
contribution (texte, poème ou image — un seul fichier) depuis une page du site WordPress ; le fichier
est rangé dans Dropbox après vérification du ticket.

## Fonctionnement

- **Fenêtre de dépôt** : dates d'ouverture et de clôture réglables (fuseau Europe/Paris). Hors période,
  le formulaire reste visible en lecture seule avec les dates affichées ; tout dépôt est refusé côté serveur.
- **Vérification du ticket** : au moment du dépôt, l'identifiant saisi — **numéro de ticket ou adresse
  e-mail utilisée pour l'achat** (cahier des charges §4 : « ou éventuellement son adresse mail ») — est
  vérifié en temps réel via l'API HelloAsso v5 (commande payée/autorisée de la billetterie de l'appel,
  et **uniquement** celle-ci : l'API interrogée est scoped sur l'organisation + le formulaire réglé).
  Un bouton « Tester la connexion à la billetterie » sur la page des réglages affiche le nombre de
  commandes payées trouvées dans la billetterie configurée.
  L'e-mail est recherché parmi les payeurs des commandes ; la clé interne reste le numéro de ticket
  résolu. La correspondance ticket ↔ commande (et e-mail du payeur) est enregistrée localement après la
  première vérification pour tracer les dépôts sans réinterroger l'API à chaque étape du formulaire.
  L'identification par e-mail est désactivable dans les réglages (case « Identification par e-mail »).
- **Un ticket = une contribution** : après un dépôt réussi, le même identifiant ne peut déposer qu'une
  nouvelle version de la même sous-catégorie, qui remplace le fichier précédent — **après confirmation
  explicite** de la personne (case à cocher, cahier V3 §9). Aucun second dépôt d'un
  autre type. (Si plusieurs billets ont été achetés avec la même adresse e-mail, l'e-mail désigne le
  premier billet non encore déposé.)
- **Sous-catégories** : fiction 500 mots, fiction 250 mots, haïku, poème long, poème court (`.odt`, `.docx`, `.pdf`), **photographie** et
  **illustration** (`.jpg`, `.jpeg`, `.png`, `.tif`, `.tiff`), poids maximum 25 Mo par défaut.
- **Rangement Dropbox** : `Depots-<appel>/<catégorie>/` (un dossier par catégorie : `fiction_500`, `fiction_250`, `haiku`, `poeme_long`, `poeme_court`, `photographie`, `illustration`) ;
  nom de fichier anonymisé `<aammjj>-<n° de ticket>-<code_humain>.<ext>` (date de dépôt, heure de Paris).
  Le `code_humain` est un mot français de 6 lettres tiré dans une liste échantillonnée dans
  `contribalapelle/assets/mots-francais.json` (ce fichier peut être remplacé par le `words.json` complet
  du dépôt [an-array-of-french-words](https://github.com/words/an-array-of-french-words)) ; la taille de
  la liste est réglable et la liste régénérable dans **Réglages → Contribalapelle**. Le code est tiré une
  fois par ticket (stocké en base) : une nouvelle version déposée garde le même code.
  Le dépôt n'est réussi qu'après confirmation d'écriture côté Dropbox ; si Dropbox est indisponible,
  le dépôt est refusé et le ticket n'est pas consommé.
- **Message de réussite** (cahier V3 §8) : affiché à l'écran **et** envoyé aussitôt par e-mail à l'adresse
  d'inscription (lue sur la commande HelloAsso, ou saisie comme identifiant) : confirmation de réussite,
  nom du fichier uploadé, nature de la contribution, nom anonymisé sous lequel le document est rangé dans
  Dropbox, mention que le dépôt précédent a été effacé en cas de remplacement, et adresse e-mail utilisée
  affichée à l'écran. Repli si e-mail introuvable : message à l'écran seul.
- **Journalisation** : chaque opération (vérification/dépôt, réussi ou refusé, avec le motif) est enregistrée
  et consultable dans l'admin (menu **Contribalapelle**). Les données (ticket, type, horodatage, e-mail) sont
  supprimées après la publication du numéro de la revue.
- **Double soumission simultanée** : le premier dépôt gagne, le second est refusé.

## Installation

1. Copier le dossier `contribalapelle/` dans `wp-content/plugins/`.
2. Activer le plugin **Contribalapelle** dans l'admin WordPress.
3. Renseigner les réglages : **Réglages → Contribalapelle** (voir `docs/parametrage.md` pour où trouver chaque valeur, et `docs/connexion-dropbox.md` pour la procédure Dropbox complète : OAuth offline, refresh token, test de connexion, dépannage)
   chaque valeur : identifiants API HelloAsso, token Dropbox, dates de la fenêtre, nom de l'appel).
4. Créer une page WordPress contenant le shortcode `[contribalapelle]` et y intégrer la billetterie
   HelloAsso (options d'intégration proposées par HelloAsso).

   **Insertion du shortcode** : dans l'éditeur de blocs, utiliser le bloc **Shortcode** (ou coller en vue
   « Éditeur de code » le balisage suivant) :

   ```
   <!-- wp:shortcode -->
   [contribalapelle]
   <!-- /wp:shortcode -->
   ```

   Plusieurs **appels à contributions** peuvent coexister : chacun est créé dans **Réglages → Contribalapelle**
   avec un **code (thème)** (ex. `purple`), qui sert de dossier Dropbox `Depots-purple/`, de clé pour le journal
   des opérations, et d'attribut `theme` des 3 shortcodes :

   ```
   <!-- wp:shortcode -->
   [contribalapelle theme="purple"]
   <!-- /wp:shortcode -->
   <!-- wp:shortcode -->
   [clp_verification_depot theme="purple"]
   <!-- /wp:shortcode -->
   <!-- wp:shortcode -->
   [clp_preselection theme="purple"]
   <!-- /wp:shortcode -->
   ```

   Si un seul appel existe, l'attribut `theme` est facultatif. Dans tous les textes affichés et les e-mails,
   la variable `{theme}` (alias `{appel}`) est remplacée par le **nom affiché de l'appel**
   (« Nom de l'appel affiché » des réglages de l'appel).

   | Shortcode | Rôle |
   | --- | --- |
   | `[contribalapelle theme="..."]` | Bouton « Je dépose » + formulaire de dépôt (identifiant, catégorie, fichier) + barre de progression |
   | `[clp_verification_depot theme="..."]` | Bouton « Vérification dépôt » : envoie par e-mail le code d'anonymisation et le nom du fichier déposé |
   | `[clp_preselection theme="..."]` | Liste des contributions présélectionnées de cet appel (code + catégorie) |

   Ne jamais appliquer le format inline **« Code »** au texte `[contribalapelle]` : le HTML généré serait
   enfermé dans `<code>…</code>`, et comme un `<div>` ne peut pas vivre dans un `<p>`, le navigateur
   rejetterait le formulaire hors du bloc de contenu (affichage pleine largeur, non stylé).
5. Le site doit fonctionner en **HTTPS** ; prévoir `upload_max_filesize` ≥ 25 Mo côté serveur.

Un nouvel appel se configure en modifiant uniquement les paramètres (dates, nom de l'appel, libellés),
sans toucher au code.

> Évolutions demandées après le « Cahier des charges V4 » (chaque point marqué ⚙️) :
> voir `docs/cahier-des-charges-V5-addendum.md` (addendum à append au CdC V4).
> Application back-office « Pourtant le faire » (hors WordPress, PHP + MySQL, sur `www.pourtant.org`) : CdC V1 dans `docs/pourtantlefaire-cahier-des-charges.md` (à recopier dans le nouveau projet dédié).

## Structure du dépôt

```
contribalapelle/
├── contribalapelle.php            # amorçage
├── includes/
│   ├── class-clp-db.php           # tables tickets + journal
│   ├── class-clp-settings.php     # réglages (options) + sous-catégories
│   ├── class-clp-window.php       # fenêtre de dépôt (Europe/Paris)
│   ├── class-clp-helloasso.php    # API HelloAsso v5 (OAuth2, vérification ticket)
│   ├── class-clp-dropbox.php      # API Dropbox (upload, suppression, chemins)
│   ├── class-clp-upload.php       # AJAX vérification + dépôt, validations, e-mail
│   ├── class-clp-shortcode.php    # shortcodes [contribalapelle] [clp_verification_depot] [clp_preselection]
│   └── class-clp-admin.php        # page admin de suivi des dépôts
├── assets/clp.css, clp.js
└── uninstall.php                  # supprime tables et options à la désinstallation
```

## Développement

- PHP ≥ 8.1, aucune dépendance externe.
- Vérification syntaxique : `php -l` sur chaque fichier PHP du plugin.
- Les appels à HelloAsso et Dropbox passent par l'API HTTP de WordPress (`wp_remote_*`).
