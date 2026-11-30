# Paramétrage de Contribalapelle

Toutes les valeurs se saisissent dans **Réglages → Contribalapelle** (admin WordPress, capacité
`manage_options`). Aucun secret n'est écrit dans le code : tout est stocké dans `wp_options`.

## 0. Plusieurs appels en même temps (thèmes)

Chaque appel est créé dans **Réglages → Contribalapelle** (liste des appels → « Créer un nouvel appel ») avec un
**code (thème)** : minuscules/chiffres/tirets, ex. `purple`. Ce code sert à :

- nommer le dossier Dropbox de l'appel : `Depots-<theme>/` (un sous-dossier par catégorie) ;
- paramétrer les microcodes : `[contribalapelle theme="purple"]`, `[clp_verification_depot theme="purple"]`,
  `[clp_preselection theme="purple"]` (attribut facultatif s'il n'existe qu'un seul appel) ;
- la variable `{theme}` dans tous les textes affichés et e-mails : elle affiche le **nom affiché de l'appel**
  (alias `{appel}` ; `{date}` dans les messages de fenêtre) ;
- le journal des opérations propre à chaque appel (menu **Contribalapelle**, sélecteur d'appel en haut,
  journal paginé 10 entrées par page).

Un nouvel appel reprend les identifiants Dropbox/API HelloAsso du premier appel : régler ensuite sa fenêtre,
sa billetterie et ses textes. Supprimer un appel supprime aussi ses tickets et son journal (RGPD).

## 1. Appel et fenêtre de dépôt

| Champ | Où le trouver | Remarque |
| --- | --- | --- |
| Nom de l'appel | — | Sert à nommer le dossier Dropbox : `Depots-<nom>/` avec **un sous-dossier par catégorie** (`fiction_500`, `fiction_250`, `haiku`, `poeme_long`, `poeme_court`, `photographie`, `illustration`). Ex. `purple`. |
| Nom de l'appel affiché | défaut = nom de l'appel | Utilisé dans les e-mails et messages (ex. « Purple — Pourtant couleur n°13 »). |
| Ouverture du dépôt | décision de l'équipe | Format `JJ/MM/AAAA HH:MM`, fuseau **Europe/Paris**. |
| Clôture du dépôt | décision de l'équipe | Idem. Hors fenêtre (avant/après), le bouton « Je dépose » est affiché **inactif et grisé** et **aucun formulaire n'est affiché** ; tout dépôt est refusé côté serveur. |
| Taille de la liste de codes humains | 5000 par défaut (10–50 000) | Mots français de 6 lettres échantillonnés dans `contribalapelle/assets/mots-francais.json` (remplaçable par le `words.json` complet de an-array-of-french-words, ~44 600 mots de 6 lettres), puis bouton « Régénérer la liste de codes ». Tirage de préférence sans doublon avec les codes déjà attribués. Nom des fichiers déposés : `date-numero_ticket-code_humain.ext`. Le code est tiré une fois par ticket. |

### Liste des présélectionnées — `[clp_preselection theme="..."]`

| Champ | Effet |
| --- | --- |
| Couleur du texte de la liste | Couleur appliquée au texte de la liste (sélecteur couleur ; **noir = hériter du thème du site**) |
| Texte quand aucune présélection | Affiché à la place de la liste quand aucune contribution n'est présélectionnée, **avec la même couleur**. **Vide = rien n'est affiché.** Variables `{theme}`/`{appel}` possibles |

> Le bouton « Vérification dépôt » (`[clp_verification_depot]`) est **inactif (grisé) avant l'ouverture** du dépôt, et la vérification est refusée côté serveur avant ouverture.

## 2. Libellés des sous-catégories

Sept catégories : fiction 500, fiction 250, haïku, poème long, poème court, **photographie**, **illustration**
(texte : odt/docx/pdf ; photographie et illustration : jpg/jpeg/png/tif/tiff). Les libellés affichés sur le
formulaire sont modifiables (utile pour chaque nouvel appel). Un dossier Dropbox est créé par catégorie.

## 2 bis. Textes affichés (boutons et messages)

Tous les intitulés de boutons et messages de la page publique sont modifiables dans **Réglages → Contribalapelle**
(section « Textes affichés »), sans toucher au code. Les variables `{theme}` / `{appel}` (nom affiché de l'appel)
et `{date}` fonctionnent dans **tous** ces textes, **y compris les intitulés de boutons** (ex. :
`Vérification de mon inscription à « {theme} »`) :

| Champ | Défaut | Remarque |
| --- | --- | --- |
| Bouton principal (dépôt ouvert) | `Je dépose` | Bouton du microcode `[contribalapelle]` |
| Bouton quand l'appel est clos | `Dépôt fermé : appel clos` | Affiché désactivé/grisé à la place du bouton principal |
| Bouton « Vérification dépôt » | `Vérification dépôt` | Microcode `[clp_verification_depot]` — **même taille** que le bouton principal |
| Boutons du formulaire | `Vérifier mon inscription`, `Continuer`, `Valider le dépôt`, `Envoyer la vérification` | Étapes du dépôt et de la vérification |
| Messages de fenêtre | `Dépôt ouvert jusqu'au {date}.` / `Le dépôt n'est pas encore ouvert. Ouverture le {date} (heure de Paris).` / `La période de dépôt est close depuis le {date} (heure de Paris).` / `La période de dépôt n'est pas configurée pour le moment.` | `{date}` = date formatée (ex. 12/12/2026 à 23:59) |
| Message après vérification réussie | `Vous êtes bien inscrit à cet appel {appel}.` | `{theme}` (alias `{appel}`) = « Nom de l'appel affiché » |
| Message « Vérification dépôt » sans dépôt trouvé | `Aucun dépôt trouvé pour cette adresse (billet non payé, ou aucun dépôt effectué avec cette adresse).` | champ e-mail du microcode `[clp_verification_depot]` |

## 3. HelloAsso (vérification des tickets)

| Champ | Où le trouver |
| --- | --- |
| URL de l'API | `https://api.helloasso.com/v5` (production) — sandbox : `https://api.helloasso-sandbox.com/v5` |
| Client ID / Client Secret | C'est la **clé API du compte association** (paire OAuth 2.0). Sur **www.helloasso.com**, connecté avec le compte **administrateur de l'association `pourtant`** : **Mon compte → Intégrations et API** (boutons copier pour Client ID et Client Secret). [dev.helloasso.com](https://dev.helloasso.com) ne sert qu'aux applications « partenaires » multi-associations. La clé est scopée à l'organisation qui l'a émise. Pour tester : environnement sandbox helloasso-sandbox.com (sa propre clé) + URL d'API `https://api.helloasso-sandbox.com/v5` |
| Slug de l'organisation | dev.helloasso.com → organisation, ou URL de la page publique HelloAsso. **Appel Purple N°13 en cours : `pourtant`** |
| Type de formulaire | `Event` pour une billetterie d'événement (appel à contributions), sinon `PaymentForm`, etc. **Appel Purple : `Event`** |
| Slug de la billetterie | dans l'URL publique de la billetterie : `helloasso.com/associations/<org>/evenements/<slug>` (bouton « Voir la page publique » dans le backoffice HelloAsso ; aucun ID numérique n'est nécessaire pour l'API v5). **Appel Purple : `participation-a-pourtant-13-purple`** |

La vérification ne porte **que** sur cette billetterie : l'API interrogée est
`/organizations/{org}/forms/{type}/{slug}/orders` — un billet acheté sur une autre campagne
(adhésion, autre appel) ne sera jamais accepté.

Après avoir enregistré les réglages, cliquez sur **« Tester la connexion à la billetterie »**
(sur la page des réglages) : le plugin compte les commandes payées de la billetterie et confirme
que le slug est correct.
| Champ de vérification du ticket | `item_id` (n° d'article, défaut), `order_id` (n° de commande) ou `custom_field` (champ personnalisé du formulaire de vente) selon ce qui figure sur le billet |
| Identification par e-mail | case cochée par défaut dans les réglages : le déposant peut saisir, à la place du n° de ticket, **l'adresse e-mail utilisée pour l'achat** sur HelloAsso |
| Identifiants de test | un n° de billet ou e-mail par ligne : acceptés **sans appel à l'API HelloAsso** (commande fictive « TEST »), pour retester le parcours de dépôt en recette. **Laisser vide en production.** |

Seules les commandes **payées/autorisées** (`state = Authorized`) valident un identifiant. L'e-mail du
payeur est lu sur la commande (message de confirmation) et sert aussi à retrouver le ticket quand le
déposant s'identifie par e-mail. Si plusieurs billets ont été achetés avec la même adresse, l'e-mail
désigne le premier billet non encore déposé.

## 4. Dropbox (commun à tous les appels)

Bouton **« Tester la connexion Dropbox »** (sous le formulaire Dropbox de la liste des appels) : vérifie la
configuration enregistrée via un appel léger `users/get_current_account` (aucun fichier envoyé) et affiche le
compte connecté ou l'erreur exacte (401/403 = jeton refusé → refaire l'échange OAuth).

**Dépannage** : si un dépôt échoue avec `dropbox-non-configure` (ou `dropbox-refresh-echec`) dans le journal :
la config `clp_global` est vide ou refusée. Elle est rechargée automatiquement depuis l'ancien réglage au
premier chargement ; sinon resaisissez les 4 champs ci-dessus (ou refaites l'échange OAuth), enregistrez, puis
cliquez sur « Tester la connexion Dropbox » — il doit répondre « Connexion OK — compte … ».

La configuration Dropbox (Access Token / App key / App secret / Refresh token + échange OAuth) est **commune à
tous les appels** : elle se règle une seule fois sur la page liste (**Réglages → Contribalapelle**, section
« Dropbox (commun à tous les appels) »). Chaque appel dépose ensuite dans son propre dossier
`Depots-<theme>/` de cette même Dropbox.

> Procédure complète, étape par étape (création de l'app, OAuth offline, dépannage) : voir **[connexion-dropbox.md](connexion-dropbox.md)**.

| Champ | Où le trouver |
| --- | --- |
| Access Token | Procédure ci-dessous (App Console) |
| Dossier racine | créé automatiquement : `Depots-<nom-de-l'appel>/fiction|poesie|image/` |
| Poids max par fichier | 25 Mo par défaut (le serveur PHP doit avoir `upload_max_filesize` ≥ cette valeur) |

### Créer l'app Dropbox et obtenir l'Access Token

1. Connectez-vous à Dropbox avec **le compte de la revue** (celui qui contiendra les dépôts), puis ouvrez [Dropbox App Console](https://www.dropbox.com/developers/apps) → **Create app**.
2. Choisissez **Scoped access**, puis le type d'accès :
   - **App folder** (recommandé) : le dossier `Depots-<nom>/` sera créé dans `Apps/<nom-de-l'app>/` — isolé du reste du compte ;
   - **Full Dropbox** : `Depots-<nom>/` sera créé **à la racine** du compte Dropbox (à côté de votre dossier existant).
   Nom de l'app : ex. `Contribalapelle`. Validez.
3. Onglet **Permissions** : cochez `files.content.write` (upload + suppression), `files.content.read`, `files.metadata.read`, `files.metadata.write` → **Submit**.
4. Onglet **Settings** → section **OAuth 2** → cliquez **Generate** sous « Generated access token » → copiez le token (commence par `sl.`). **Important** : une app reste en mode « Development » tant qu'elle n'est pas passée en production, et seuls des tokens courts (~4 h) y sont délivrés. Passez d'abord l'app en **Production** (App Console → votre app → Settings → « Apply for production » — immédiat pour une app limitée à son propre dossier d'app), PUIS régénérez le token avec l'expiration **« No expiration »**. Sinon le token expire au bout de ~4 h et les dépôts échouent (message « jeton Dropbox expiré »).
5. Collez le token dans **Réglages → Contribalapelle → Access Token Dropbox**, enregistrez.

Le token est un secret : il est stocké dans `wp_options` et n'est jamais journalisé ni affiché côté public.

### Jeton permanent (recommandé) : flux OAuth offline, échange automatique dans le backoffice

Un token « Generated access token » expire (~4 h) tant que l'app est en mode Development. Pour un jeton
permanent **sans passer l'app en production** :

1. App Console → app → Settings → OAuth 2 : notez **App key** et **App secret**, et ajoutez comme
   redirect URI l'URL d'accueil du site WordPress, ex. `https://www.pourtant.fr/` (avec le slash final).
2. Ouvrez dans votre navigateur (connecté au compte Dropbox de la revue), avec la **vraie** App key :
   `https://www.dropbox.com/oauth2/authorize?client_id=<APP_KEY>&response_type=code&token_access_type=offline&redirect_uri=<URL_ENCODEE_DE_LA_REDIRECT_URI>`
   → « Autoriser » → la page est redirigée vers `https://www.pourtant.fr/?code=XXXX…` : copiez ce `code`.
  (depuis la v1.5.6, l'URL d'autorisation pré-remplie avec l'App key s'affiche directement dans la section « Échanger un code OAuth » de la liste des appels)
3. Dans **Réglages → Contribalapelle → Dropbox** : remplissez d'abord **App Key** et **App Secret**,
   enregistrez, puis collez le `code` dans le champ **« Échanger un code OAuth »** et cliquez sur
   « Échanger contre le refresh token ». Le plugin fait l'appel au point token OAuth et enregistre
   automatiquement App key, App secret et le **refresh token** (permanent). Le access token est
   renouvelé automatiquement toutes les ~4 h.

Cette même étape « un utilisateur/team a autorisé l'app » est ce que Dropbox exige avant
« Apply for production » : une fois faite, vous pouvez aussi passer l'app en production et utiliser
un token « No expiration ».

## 5. E-mail de confirmation et confidentialité

- Case « Envoi de l'e-mail de confirmation » : e-mail automatique après chaque dépôt réussi (adresse lue
  sur la commande HelloAsso ; à défaut, e-mail saisi dans le formulaire ; à défaut, message affiché à l'écran).
- Avis RGPD affiché sur le formulaire : modifiable (traitement des données, base légale, durée de
  conservation jusqu'à la publication du numéro, politique de confidentialité HelloAsso).

## 6. Prérequis serveur

- Site en **HTTPS**.
- PHP ≥ 8.1, `upload_max_filesize` et `post_max_size` ≥ 25 Mo, `max_execution_time` suffisant (120 s conseillé).
- Le fuseau de la fenêtre est géré en `Europe/Paris` par le plugin, indépendamment du réglage WordPress.

## 7. Suivi

Menu admin **Contribalapelle** (`admin.php?page=contribalapelle-suivi`) : journal des opérations Bouton **« Exporter le journal (CSV) »** : exporte toutes les entrées du journal de l'appel sélectionné (ordre chronologique, UTF-8 avec BOM, séparateur `;` — s'ouvre directement dans Excel), fichier `journal-<theme>-<date>.csv`.
- Bouton **« Exporter les tickets (CSV) »** (section « Tickets et contributions déposées ») : exporte tous les
- Bouton **« Exporter les e-mails des inscrits HelloAsso (CSV) »** (en haut de la page de suivi, à côté de la
  purge RGPD) : interroge l'API HelloAsso v5 de la billetterie de l'appel (**toutes les commandes, payées ou
  non** — les préinscriptions gratuites comptent comme inscrits ; e-mails dédoublonnés, un e-mail = une ligne)
  et exporte `inscrits-<theme>-<date>.csv` (UTF-8 BOM, `;`) : **E-mail ; Prénom ; Nom ; N° commande ; État ; Date
  de commande ; Montant payé (€) ; Souscrit ; Déposé ; Adresse ; Code postal ; Ville** — prêt pour une newsletter
  d'invitation au dépôt. L'export est journalisé (`export-inscrits`).
  - **Montant payé (€)** = montant réellement versé, en euros, 2 décimales, **virgule décimale** (format FR : `12,50` est reconnu comme un **nombre** par LibreOffice/Excel à l'import du CSV ; `0,00` si gratuit) — permet de distinguer don et souscription (ex. montant = tarif souscription vs autre montant = don) ;
  - **Souscrit** = `oui`/`non` : de l'argent a réellement été payé pour la commande (montant total > 0 en centimes, états Authorized/Processed) — une préinscription gratuite (montant 0) vaut `non` ;
  - **Déposé** = `oui`/`non` : une contribution a déjà été déposée avec cet e-mail pour cet appel (table tickets) ;
  - **Adresse / Code postal / Ville** = adresse postale du payeur HelloAsso, renseignée **uniquement pour les commandes payantes** (envoi du numéro papier) — cherchée dans le payer de la commande, puis dans le `user` des items, puis dans les **champs personnalisés** des items (questions « Adresse », « Code postal », « Ville » de la billetterie), puis en secours dans le **détail de la commande** `GET /v5/orders/{id}` (cache 300 s). Le journal indique le nombre d'adresses trouvées.
  Ces deux colonnes en `oui`/`non` se branchent directement sur une formule conditionnelle Brevo
  (ex. « Souscrit = oui et Déposé = non » → relance « n'oubliez pas de déposer »).
  tickets de l'appel (`tickets-<theme>-<date>.csv`) avec : Présélection, Ticket, Commande, E-mail, **Prénom, Nom,
  Nom d'auteur, Adresse, Code postal, Ville, Pays**, Sous-catégorie, Code humain, Chemin Dropbox, dates.
- **Identité saisie par l'admin (fenêtre de saisie)** : pour éviter des centaines de champs dans le tableau,
  la ligne n'affiche qu'un **résumé** (prénom + nom, ou ville) et un bouton **✏️** qui ouvre une **fenêtre
  modale** avec les 7 champs (prénom, nom, nom d'auteur, adresse, CP, ville, pays), pré-remplis. « ✔️ Enregistrer
  l'identité » enregistre **en base** (colonnes `ident_*`) et revient au tableau. La case « Présélection » reste dans
  sa **propre colonne isolée**, enregistrée par le ✔️ en bout de ligne. L'identité est affichée en backoffice
  (résumé) et exportée telle quelle dans le CSV (aucun appel HelloAsso).
(vérifications et dépôts, réussis ou refusés avec motif) et table des tickets (correspondance commande
HelloAsso, sous-catégorie, code humain, chemin Dropbox, horodatages), avec **suppression individuelle**
d'un ticket (utile pour les tests) et bouton **« Purger toutes les données (RGPD) »** à utiliser après la
publication du numéro.
