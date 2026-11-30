# Cahier des charges Contribalapelle — Addendum V5 (évolutions post-V4)

> Ce fichier est un **addendum à append au « Cahier des charges Contribalapelle V4.md »**.
> Chaque modification demandée après la V4 est signalée par l'icône **⚙️** devant le paragraphe.
> (Plugin en version 1.5.12 — branche `vibe/plugin-depot-appel-couleur-ae055c`, PR #2.)

---

## ⚙️ Microcodes séparés (v1.4.12)

⚙️ Le microcode `[contribalapelle]` ne contient plus que le dépôt (bouton « Je dépose » + formulaire).
La vérification de dépôt devient un microcode indépendant : `[clp_verification_depot]`
(avec attribut `theme="..."` depuis la v1.5.0). La liste des présélectionnées reste `[clp_preselection]`.
Les trois microcodes peuvent être placés dans des endroits différents de la page.

## ⚙️ Textes affichés paramétrables (v1.4.13, v1.5.4)

⚙️ Tous les intitulés de boutons et messages affichés sont modifiables dans
**Réglages → Contribalapelle → Modifier l'appel → « Textes affichés »**, sans toucher au code.
Variables disponibles dans tous ces textes, **y compris les intitulés de boutons** :
`{theme}` / `{appel}` (nom affiché de l'appel) et `{date}` (date de la fenêtre).
⚙️ Le message d'ouverture affiche la date sans « (heure de Paris) » par défaut
(`Dépôt ouvert jusqu'au {date}.`).

## ⚙️ Plusieurs appels à contributions simultanés — « thèmes » (v1.5.0)

⚙️ On peut créer plusieurs appels en même temps dans l'écran Contribalapelle (liste des appels →
« Créer un nouvel appel ») : chaque appel a un **code « thème »** (ex. `purple`), son propre dossier
Dropbox `Depots-<theme>/`, son propre journal des opérations (paginé), sa propre fenêtre et sa propre
billetterie HelloAsso. ⚙️ Les trois microcodes sont paramétrés par le thème :
`[contribalapelle theme="purple"]`, `[clp_verification_depot theme="purple"]`, `[clp_preselection theme="purple"]`
(attribut facultatif s'il n'existe qu'un seul appel). ⚙️ La variable `{theme}` dans les textes et e-mails
affiche le **nom affiché de l'appel** (v1.5.3).
⚙️ La configuration **Dropbox est commune à tous les appels** (section dédiée sur la liste des appels,
v1.5.2) : un seul refresh token OAuth, renouvellement automatique permanent (plus d'expiration ~4 h),
bouton « Tester la connexion Dropbox » (v1.5.3). Procédure complète : `docs/connexion-dropbox.md`.

## ⚙️ Comportement hors fenêtre de dépôt (v1.5.7, v1.5.12)

⚙️ Avant l'ouverture ou après la clôture : le bouton « Je dépose » est affiché **inactif et grisé**
(« Dépôt fermé : appel clos » après clôture) et **aucun formulaire n'est affiché** ; tout dépôt est
également refusé côté serveur et journalisé.
⚙️ Le bouton **« Vérification de mon dépôt » est inactif avant l'ouverture du dépôt** (grisé, `disabled`),
et la vérification est refusée côté serveur avant ouverture.

## ⚙️ Formulaire allégé (v1.5.7)

⚙️ Le champ « Votre e-mail (facultatif) » est supprimé du formulaire de dépôt : l'e-mail de
confirmation provient uniquement de la commande HelloAsso.
⚙️ Le message renvoyé par « Vérification dépôt » quand aucun dépôt n'est trouvé pour l'adresse saisie
est paramétrable (« Textes affichés »).

## ⚙️ Remplacement (v1.5.8)

⚙️ La case « J'ai déjà déposé une contribution avec ce billet : je confirme vouloir l'effacer et la
remplacer… » n'est affichée **que si un dépôt existe déjà pour ce billet** (la catégorie peut changer ;
l'ancien fichier est supprimé du dossier de l'ancienne catégorie).

## ⚙️ Suivi admin : ordre, pagination, exports (v1.5.9, v1.5.10, v1.5.11)

⚙️ Page « Contribalapelle — Suivi » : la table **« Tickets et contributions déposées » s'affiche avant
le « Journal des opérations »**, qui est **paginé par 10 entrées** (sélecteur d'appel en haut, purge RGPD
par appel).
⚙️ Bouton **« Exporter le journal (CSV) »** : export de tout le journal de l'appel (CSV UTF-8, `;`,
Excel), `journal-<theme>-<date>.csv`.
⚙️ Bouton **« Exporter les tickets (CSV) »** : export de tous les tickets de l'appel avec **toutes les
infos**, dont la case « sélection » et les colonnes d'**identité** (prénom, nom, nom d'auteur, adresse,
code postal, ville, pays).
⚙️ **v1.5.13 — correction du modèle d'identité** : ces champs sont **saisis manuellement par l'admin dans
la ligne** (infos reçues des auteurs a posteriori), pas lus chez HelloAsso. Ils sont enregistrés **en base**
lorsqu'on clique sur le bouton **✔️ Enregistrer** en bout de ligne (la case « sélection » reste dans sa propre
colonne, isolée des champs) ; ils sont affichés en backoffice et exportés tels quels dans le CSV.
⚙️ **v1.5.14 — allègement du tableau des tickets** (une centaine de contributions attendues) : la ligne n'affiche
plus les 7 champs d'identité en clair, mais un résumé (prénom + nom) et un bouton **✏️** ouvrant une **fenêtre de
saisie modale** pré-remplie ; « ✔️ Enregistrer l'identité » enregistre en base. La case « sélection » reste dans
sa propre colonne isolée (enregistrée par le ✔️ de la ligne).

## ⚙️ Liste des présélectionnées : habillage (v1.5.12)

⚙️ `[clp_preselection]` est habillable d'une **couleur de texte paramétrable** par appel
(Réglages → « Liste des présélectionnées » ; noir = hériter du thème du site).
⚙️ **Texte affiché quand il n'y a pas encore de présélectionnées**, paramétrable par appel
(« Texte quand aucune présélection ») : s'il est **vide, rien n'est affiché** ; sinon le texte paramétré
s'affiche **avec la même couleur que la liste** (variables `{theme}`/`{appel}` possibles).

⚙️ **v1.5.15 — Export des inscrits HelloAsso pour la NL** : bouton « Exporter les e-mails des inscrits
HelloAsso (CSV) » sur la page de suivi de l'appel. Récupère **toutes les commandes** de la billetterie de
l'appel via l'API v5 (payées ou non, préinscriptions gratuites incluses), dédoublonne les e-mails et exporte
`inscrits-<theme>-<date>.csv` (E-mail ; Prénom ; Nom ; N° commande ; État ; Date) pour préparer une newsletter
invitant les inscrits à déposer leur contribution.

⚙️ **v1.5.16 — CSV des inscrits enrichi pour Brevo** : le fichier `inscrits-<theme>-<date>.csv` comporte deux
colonnes supplémentaires en `oui`/`non`, directement utilisables en formule conditionnelle de remerciement :
**Souscrit** (commande HelloAsso payée) et **Déposé** (contribution déjà déposée avec cet e-mail pour cet appel).

⚙️ **v1.5.17 — Correction de la colonne « Souscrit »** : « Souscrit » vaut désormais `oui` uniquement si la commande
a un **montant réellement payé > 0** (centimes) avec états Authorized/Processed. Auparavant, les préinscriptions
gratuites (montant 0 mais états Authorized/Processed) comptaient comme « oui ». La vérification des billets au
dépôt (`order_paid`) est inchangée : les préinscriptions gratuites restent valides pour déposer.

⚙️ **v1.5.18 — CSV des inscrits : montant payé et adresse postale des payants** : le fichier `inscrits-<theme>-<date>.csv`
gagne une colonne **Montant payé (€)** (euros, 2 décimales, point décimal ; 0.00 si préinscription gratuite) pour
remercier différemment don et souscription dans Brevo, et trois colonnes **Adresse ; Code postal ; Ville** (du payeur
HelloAsso), renseignées **uniquement pour les commandes payantes** — utiles pour l'envoi postal du numéro.

⚙️ **v1.5.19 — Correction des adresses vides dans le CSV des inscrits** : le `payer` renvoyé par la
**liste** des commandes HelloAsso est allégé (e-mail, prénom, nom) et ne contient pas l'adresse. Pour les
commandes payantes, l'adresse / CP / ville est désormais lue dans le **détail de la commande**
(`GET /v5/orders/{id}`, payer complet, mis en cache 300 s) via `CLP_HelloAsso::order_detail()` +
`CLP_HelloAsso::payer_address()`.

⚙️ **v1.5.20 — Adresses : lecture multi-sources + diagnostic journalisé** : `payer_address()` cherche désormais
l'adresse dans le payer de la commande, puis le `user` des items, puis les **champs personnalisés** des items
(questions « Adresse » / « Code postal » / « Ville » de la billetterie, présentes grâce à `withDetails=true`),
puis en secours dans le détail `GET /v5/orders/{id}`. Les échecs de détail sont journalisés (`ha-detail`) et le
journal de l'export indique « N payant(s), M adresse(s) renseignée(s) ».

⚙️ **v1.5.21 — Montant payé : virgule décimale (format FR)** : la colonne « Montant payé (€) » du CSV des inscrits
passe du point à la **virgule** (`12,50`, `0,00` si gratuit) pour être reconnue comme un **nombre** à l'import CSV
dans LibreOffice/Excel en locale française (séparateur `;` + virgule décimale = CSV FR standard).

⚙️ **v1.5.22 — Champs de formulaire : texte de saisie en noir** : règle CSS dédiée
(`.clp-input, .clp-file { color:#000 !important }` + placeholder `#666`) pour que le texte
saisi dans les champs du dépôt / de la vérification reste **noir et lisible** quel que soit le
thème du site (ex. thème à texte clair sur fond violet).

⚙️ **v1.5.23 — Libellé « Sélection » renommé « Présélection »** dans le backoffice (en-tête de la
colonne isolée du tableau des tickets, infobulle de la case, en-tête du CSV `tickets-*.csv`, textes
d'aide). Aucun changement technique : colonne DB `preselected`, action `preselection` et shortcode
`[clp_preselection]` inchangés.





