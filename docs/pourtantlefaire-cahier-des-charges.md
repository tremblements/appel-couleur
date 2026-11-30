# Pourtant le faire — Cahier des charges V1

Application **back-office de la revue Pourtant, hors WordPress** : gestion des numéros,
des comités de lecture, des lectures/sélections, du chemin de fer, des auteurs et de la
diffusion. Ce document est le CdC à recopier dans le **nouveau projet** (repo dédié).

> Ce fichier est aussi référencé sous le nom « app back-office hors WordPress » dans les
> échanges. Le plugin WordPress **Contribalapelle** (dépôts) reste sur `www.pourtant.fr` ;
> la présente app en est le back-office, sur un autre domaine.

---

## 0. Identité et infrastructure du projet

| Élément | Valeur retenue |
|---|---|
| Nom affiché | **« Pourtant le faire »** (sous-titre : back-office des numéros de la revue Pourtant) |
| Nom technique | `pourtantlefaire` (dossier, repo, sous-domaines) |
| URL production | `https://www.pourtant.org` |
| URL test | `https://test.pourtant.org` (déploiement automatique branche `test`) |
| Dépôt | **nouveau repo** `pourtantlefaire` (séparé de `tremblements/appel-couleur`) |
| Stack | **PHP 8.2+ simple** (pas d'étape de build, templates PHP) + **MySQL** |
| Déploiement | **accès SSH** au serveur : prod = `git pull` / rsync branche `main` ; test = branche `test` (GitHub Actions rsync/SSH, ou `git pull` côté serveur) |
| DNS | records `A`/`AAAA` pour `pourtant.org`, `www.pourtant.org`, `test.pourtant.org` chez le registrar |
| SSL | Let's Encrypt pour les trois noms |
| Sécurité | HTTPS partout ; comptes + rôles applicatifs ; **Basic Auth / restriction IP recommandée** (données RGPD) ; `password_hash` ; tokens CSRF ; PDO requêtes préparées |

## 1. Principe général

- **Une session = un numéro en cours** : toute l'app est scopée par le numéro sélectionné.
- **Source des dépôts et des inscrits** : API REST **read-only** du plugin Contribalapelle sur
  `https://www.pourtant.fr/wp-json/clp/v1/...` (clé API, CORS limité à `www.pourtant.org`,
  rate-limit — **à implémenter côté plugin dans une version future**).
- L'app a **sa propre base MySQL** et ne stocke, pour chaque contribution, que
  `ticket` + `code_humain` + statuts. Les **identités (RGPD) restent dans WordPress** et sont
  consultées **à la demande** (endpoint par ticket), chaque accès étant **logué côté WP**.
- **Jamais d'écriture de l'app vers WordPress** : si l'app tombe en panne, les dépôts
  continuent normalement dans WordPress (même philosophie que le rapport de sécurité du plugin).

## 2. Arborescence du nouveau repo (modulaire)

```
pourtantlefaire/
  config/             # config DB, constantes, .env (non commité)
  shared/             # auth, sessions, rôles, CSRF, logs RGPD, helpers PDO
  modules/
    numeros/          # fiche numéro
    comites/          # membres + composition des comités par numéro
    lectures/         # binômes, assignations, tours, décisions, retraits
    cheminfer/        # chemin de fer, publications, documents, corrections, draft PDF
    auteurs/          # fiches auteur, autorisations de publication, paiements
    diffusion/        # souscripteurs, étiquettes postales, exports NL
    api-plugin/       # client de l'API REST Contribalapelle + synchro
    stats/            # tableau de bord
  public/             # front controller (index.php) + assets
  docs/
  .github/workflows/  # deploy-test.yml
```

Règles : chaque module = modèles + routes + vues + tests, et ne communique avec les autres
que par des **contrats stables** (API interne). Ainsi, « modifier le module X » ne touche
que X et ses dépendants (commit par module, visible dans le `git diff`) — pas de régénération
de l'ensemble du code.

## 3. Module Numéros

- **1 numéro = 1 appel Contribalapelle**, relié par le code thème
  (ex. n°13 « Purple » ↔ `theme="purple"` du plugin → dépôts, billetterie, dossier Dropbox).
- Champs de la fiche numéro :
  - **thème** (code thème de l'appel) ;
  - **N° dans la série** (le prochain est le **n°12**) ;
  - **date de sortie** ;
  - **ISBN version papier** ;
  - **ISBN version numérique** ;
  - **image de couverture** (fichier uploadé) ;
  - **texte de 4e de couv** (fichier `.md`) ;
  - **auteurs invités** (jusqu'à 5, choisis dans les fiches auteur ; saisie libre possible en secours).

## 4. Module Comités de lecture

- **Pool global de membres** : prénom, mail, **date d'entrée globale** (quand la personne a
  rejoint le comité de lecture).
- **Composition par numéro** : à chaque numéro, on compose les **3 comités — textes,
  photographies, illustrations** — à partir du pool ; la composition est **copiée par défaut
  de celle du numéro précédent**, puis ajustée.
- Un membre peut siéger dans **plusieurs comités** du même numéro.
- « **Actif pour un numéro en cours** » = faire partie de la composition de ce numéro.
- Correspondance avec les catégories de dépôt du plugin : textes = fiction / haïku / poèmes ;
  photographies = photographie ; illustrations = illustration.

## 5. Module Lectures (répartition + décisions)

- **4 binômes** nommés (membres du comité), modifiables d'un numéro à l'autre.
- **Assignation manuelle** d'un texte à un binôme (règle du **« 1 texte sur 4 »** au 1er tour) :
  vue « textes non assignés », indicateur de couverture (chaque texte assigné à exactement
  1 binôme au tour), **charge par binôme** (nombre de textes et de signes/mots).
- **Export CSV** de la répartition, compatible **Google Sheets** (partage avec le comité).
- **Deux tours de lecture** (pas de vote individuel — la discussion a lieu en Zoom) :
  - **1er tour** : chaque binôme enregistre une **proposition** (accepter / refuser) +
    commentaire + date de la réunion ;
  - **2e tour** : plénière, puis **décision finale du responsable** : accepté / refusé,
    avec motif optionnel. Décision horodatée et **historisée** (propositions → décision).
- Statuts d'un texte : en lecture → proposé → accepté / refusé.
- **Retrait du chemin de fer** (d'un texte accepté) : motif obligatoire parmi
  `pagination` / `revirement de la décision de publier` / `retrait de l'auteur (publié ailleurs entre-temps)` /
  `autre` (champ libre). Retrait **historisé** (qui, quand, motif) ; le texte est conservé en
  « accepté mais retiré » (pas supprimé) ; **recalcul de la pagination** ; **aucune
  notification à l'auteur** (strictement interne).

## 6. Module Chemin de fer & fabrication

- Chemin de fer du numéro : ordre des œuvres, **pagination prévisionnelle**, recalcul après retrait.
- **Paramétrage de chaque publication** : titre, nom d'auteur, notes de mise en page pour la graphiste.
- **Documents finaux versionnés** (upload + historique des versions + commentaires).
- **Corrections** : tours de relecture (v1, v2, BAT), checklist (orthographe, typographie…),
  statut « Bon à tirer » par œuvre.
- **Génération d'un draft PDF** du numéro, avec page de contrôle automatique (limites par
  catégorie — ex. 500 mots pour `fiction_500`, connues du plugin).

## 7. Module Auteurs

- **Fiche auteur** : prénom, nom, mail, adresse, CP, ville, pays, bio, photo, IBAN,
  historique des publications dans la revue.
- **Autorisation de publication** : PDF pré-rempli (titre, nom d'auteur, numéro) + signature
  électronique (Yousign / DocuSign), avec statut suivi.
- **Paiements** (piges / droits d'auteur) : montant, note de frais, date de virement, justificatif.
- **RGPD** : l'app ne stocke pas les identités en masse ; elles sont lues à la demande via
  l'API du plugin (par ticket) et chaque accès est logué ; **droit à l'oubli** et **purge par
  numéro / par auteur** prévus.

## 8. Module Diffusion

- **Souscripteurs / inscrits HelloAsso** : lus via l'API du plugin, ou import du CSV
  `inscrits-<theme>-<date>.csv` produit par Contribalapelle (E-mail ; Prénom ; Nom ;
  N° commande ; État ; Date ; **Montant payé (€)** ; **Souscrit** ; **Déposé** ;
  **Adresse ; Code postal ; Ville** — ces trois dernières uniquement pour les commandes payantes).
- Segmentation (souscripteur payant / inscrit gratuit / déposé ou non), gestion des NPAI.
- **Étiquettes d'envoi postales** : génération d'un PDF d'étiquettes (ex. 30/page), tri par code postal.
- **Newsletters (Brevo)** : exports avec colonnes `oui`/`non` et montant, directement
  utilisables en formule conditionnelle (remerciement différent selon don ou souscription).

## 9. Module Stats

Tableau de bord par numéro : inscrits vs déposants (taux de conversion), dépôts par jour et
par catégorie, délai moyen de lecture, textes reçus vs publiés.

## 10. API REST à prévoir côté plugin Contribalapelle (WordPress)

Read-only, clé API, CORS limité à `www.pourtant.org`, rate-limit. Endpoints prévus :

- `GET /clp/v1/themes/{theme}/deposits` — liste des dépôts d'un appel (ticket, code humain,
  catégorie, chemin Dropbox, statut, présélection, date de dépôt) ;
- `GET /clp/v1/themes/{theme}/inscrits` — inscrits HelloAsso (e-mail, prénom, nom, n° commande,
  montant, état, date ; adresse/CP/ville uniquement si commande payante) ;
- `GET /clp/v1/themes/{theme}/identity?ticket=...` — identité d'un ticket **à la demande**
  (champs `ident_*`, accès logué côté WP).

## 11. Schéma MySQL (esquisse)

`numeros`, `membres`, `numero_comites`, `binomes`, `assignations`, `propositions_lecture`,
`decisions`, `statuts_textes`, `cheminfer`, `publications`, `documents`, `corrections`,
`auteurs`, `autorisations`, `paiements`, `souscripteurs`, `users` (comptes + rôles),
`logs_rgpd`, `sessions`.

## 12. Hors périmètre V1 (décisions actées)

- Pas de **vote structuré** (décision en réunion Zoom, binaire, par le responsable).
- Pas de **répartition automatique** des textes (assignation manuelle, 1 sur 4).
- **Aucune notification à l'auteur** lors d'un retrait du chemin de fer.
- Pas de paiement en ligne intégré dans l'app.
- Crédits/licences des illustrations : version simple en V1.

## 13. Déploiement et CI

- Branches : `main` (prod) et `test` (test).
- `www.pourtant.org` ← `main` (déploiement manuel validé, jamais automatique) ;
  `test.pourtant.org` ← `test` (automatique : GitHub Actions `deploy-test.yml` qui rsync
  le code — hors `.git` — via SSH, ou `git pull` côté serveur).
- Rollback : tag / branche précédente.

## 14. Conventions de développement avec l'assistant de codage (Mistral Code)

- Toujours formuler les demandes par module : « modifier le module X » (et ses dépendants),
  jamais « réécrire toute l'app » → le `git diff` ne montre que le module concerné.
- Garder ce CdC à jour (source de vérité) ; contrats d'API stables entre modules ;
  un commit par module.

---

*Liens utiles côté plugin (repo `tremblements/appel-couleur`) : `docs/parametrage.md`,
`docs/connexion-dropbox.md`, `docs/cahier-des-charges-V5-addendum.md`,
`docs/rapport-securite-mise-a-jour.md`.*
