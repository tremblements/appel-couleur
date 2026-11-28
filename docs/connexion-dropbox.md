# Connexion à Dropbox — procédure complète (Contribalapelle)

Le plugin dépose les contributions dans Dropbox, dans un dossier **par appel** :
`Depots-<theme>/<catégorie>/<fichier>`. La **connexion à Dropbox est commune à tous les appels**
(une seule app Dropbox, réglée une fois pour toutes).

> Résumé : créer une app Dropbox → récupérer App key / App secret + déclarer l'URL de redirection →
> les saisir dans **Réglages → Contribalapelle** (page liste, section « Dropbox (commun à tous les appels) ») →
> faire l'autorisation OAuth « offline » une fois → coller le `code` dans « Échanger un code OAuth » →
> le plugin obtient un **refresh token** et renouvelle tout seul les jetons : **plus d'expiration**.
> Vérification : bouton « Tester la connexion Dropbox ».

---

## 1. Créer l'application Dropbox

1. Connecte-toi au compte Dropbox de l'association sur
   https://www.dropbox.com/developers/apps → **Create app**.
2. Choisis :
   - **Scoped access** (app à portée limitée) ;
   - **App folder** (recommandé) : l'app ne voit que son dossier `Apps/Contribalapelle/` dans la Dropbox,
     isolé du reste du compte. (Avec « Full Dropbox », `Depots-<theme>/` serait créé à la racine.)
   - nom : `Contribalapelle`.
3. Récupère dans l'onglet **Settings** :
   - **App key** → c'est le `client_id` (⚠️ ce n'est PAS l'identifiant d'app `dr8aw…` affiché dans l'URL ;
     prendre la chaîne « App key ») ;
   - **App secret**.
4. Toujours dans **Settings → OAuth 2 → Redirect URIs**, ajoute **exactement** l'URL d'accueil du site :
   ```
   https://www.pourtant.fr/
   ```
   (celle de `home_url('/')` ; avec ou sans slash final selon la config, mais identique des deux côtés).
5. Onglet **Permissions** : coche au moins :
   - `files.content.write` (déposer les fichiers),
   - `files.content.read` (lire),
   - `files.metadata.write` (supprimer l'ancien fichier lors d'un remplacement),
   - `account_info.read` (bouton « Tester la connexion Dropbox »).

> Le message « Veuillez authentifier au moins un utilisateur… avant de demander le passage en production »
> n'est **pas bloquant** pour un usage interne par l'association : on ne demande pas le statut « production ».

## 2. Renseigner la connexion dans WordPress (commun à tous les appels)

**Réglages → Contribalapelle** (page *liste des appels*, sans `?theme=`) → section
**« Dropbox (commun à tous les appels) »** :

- **App Key Dropbox (client ID)** = App key ;
- **App Secret Dropbox (client secret)** = App secret ;
- laisser « Access Token » et « Refresh Token » vides pour l'instant ;
- **Enregistrer les modifications**.

Cette configuration est stockée dans l'option `clp_global` et partagée par tous les appels
(chaque appel dépose ensuite dans son propre `Depots-<theme>/`).

## 3. Autorisation OAuth « offline » (obtenir le code à usage unique)

Dès l'App key enregistrée (v1.5.6+), l'URL d'autorisation pré-remplie s'affiche dans la section
**« Échanger un code OAuth Dropbox (usage unique) »** de la même page. Sinon, la construire à la main :

```
https://www.dropbox.com/oauth2/authorize?client_id=<APP_KEY>&response_type=code&token_access_type=offline&redirect_uri=https://www.pourtant.fr/
```

1. Remplace `<APP_KEY>` par la **vraie** App key (coller le placeholder littéral `APP_KEY` provoque
   l'erreur `Invalid client_id: "APP_KEY"`).
2. Ouvre cette URL dans un navigateur **connecté au compte Dropbox propriétaire de l'app**,
   puis clique **« Autoriser »**.
3. Dropbox redirige vers `https://www.pourtant.fr/?code=XXXXXXX…` (la page peut sembler cassée : c'est normal).
   **Copie immédiatement le `code`** dans la barre d'adresse — il est à usage unique et expire vite.

## 4. Échanger le code contre un refresh token (dans le backoffice, aucun curl)

Toujours sur la page liste : section **« Échanger un code OAuth Dropbox (usage unique) »** →
colle le `code` → **« Échanger contre le refresh token »**.

Le plugin appelle lui-même `https://api.dropboxapi.com/oauth2/token` et enregistre automatiquement
**App key + App secret + Refresh token** dans la section Dropbox globale, puis met en cache l'access
token reçu. Message attendu : « Refresh token enregistré (commun à tous les appels)… ».

## 5. Vérifier

Bouton **« Tester la connexion Dropbox »** (sous la section Dropbox) : appel léger
`users/get_current_account`, aucun fichier envoyé. Réponse attendue :
**« Connexion OK — compte « … <email> » (dbid:…). L'app est bien autorisée. »**

Ensuite, un dépôt test doit apparaître dans `Depots-<theme>/<catégorie>/` — visible côté Dropbox
dans `Applications/Contribalapelle/Depots-<theme>/…` (app folder) ou à la racine (Full Dropbox).

## 6. Comment ça marche ensuite (plus de jeton qui expire)

- Le **refresh token** ne expire pas : à chaque besoin, le plugin obtient un access token (~4 h) via le
  grant `refresh_token`, le met en cache (transient indexé par app), et renouvelle automatiquement en
  cas de `401` (un seul re-essai par requête).
- Si le renouvellement échoue, repli sur l'« Access Token » saisi manuellement s'il existe.
- Les secrets restent côté serveur (option `clp_global`) : jamais exposés au front-end
  (`CLP_DATA` ne contient que la configuration publique des appels).

## 7. Dépannage

| Symptôme / erreur (journal) | Cause | Solution |
| --- | --- | --- |
| `dropbox-non-configure` au dépôt | `clp_global` vide (ex. config perdue après la v1.5.2) | Recharger la page admin (auto-réparation depuis l'ancien réglage), sinon resaisir les 4 champs et enregistrer ; puis « Tester la connexion Dropbox » |
| `dropbox-refresh-echec` | Refresh token refusé (app secret changé, token révoqué, mauvaise App key) | Refaites l'étape 3→4 (nouveau code OAuth) |
| `dropbox-token-expire` | Seul un access token court (~4 h) est renseigné et il a expiré | Renseignez App key/secret + refresh token (étapes 2→4) — ou régénérez l'access token « No expiration » dans l'App Console |
| `Invalid client_id: "APP_KEY"` / `""` | Placeholder non remplacé par la vraie App key | Copier l'App key réelle (Settings de l'app), pas l'id `dr8aw…` |
| `redirect_uri mismatch` | L'URL de redirection déclarée ≠ celle du site | Ajouter exactement `https://www.pourtant.fr/` dans Redirect URIs |
| `401/403` au test | Mauvais secret / token révoqué / app supprimée | Revérifier App key + App secret, refaire l'échange OAuth |
| Fichier introuvable côté Dropbox | App en « App folder » : le chemin réel est `Apps/Contribalapelle/Depots-…` | Normal — regarder dans `Applications/Contribalapelle/` |
| « passage en production » demandé | Ancien écran Dropbox | Non requis pour un usage interne ; ignorer |

## 8. Révoquer / changer de compte Dropbox

- App Console → Settings → « Delete app » (ou régénérer l'App secret), **ou** simplement vider la section
  Dropbox de la page liste (les 4 champs) et enregistrer.
- À la désinstallation du plugin, `uninstall.php` supprime l'option `clp_global` (secrets compris).
- Ne jamais committer de vraies valeurs de jetons dans le dépôt.

Voir aussi : `docs/parametrage.md` §4 (résumé) et le README (installation générale).
