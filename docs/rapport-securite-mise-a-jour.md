# Rapport — Risque d'une mise à jour du plugin PENDANT la fenêtre de dépôt

**Date** : 2026-11-29 — **Version analysée** : v1.5.16 (commit `9a47479`, branche `vibe/plugin-depot-appel-couleur-ae055c`)
**Question** : une mise à jour du plugin déployée pendant que les dépôts sont ouverts peut-elle
endommager la base, fausser les dépôts à venir, ou effacer les dépôts déjà effectués ?

## Verdict

**Non, dans l'état actuel du code (v1.5.16) : aucune mise à jour ne détruit de données.**
La base n'est modifiée que par des migrations **additives** (ajout de colonnes), les écritures de
dépôt sont **insert-only** et n'ont lieu qu'**après** succès de l'upload Dropbox, et aucune purge
automatique n'existe. Le pire scénario réaliste en cas de déploiement en pleine fenêtre est **une
requête de dépôt qui échoue une fois** (réessayable, billet non consommé) — jamais une perte de données.

## Preuves (audit du code)

| Point | Evidence dans le code |
| --- | --- |
| Schéma actuel | `CLP_DB::DB_VERSION = '6'` (`includes/class-clp-db.php:8`). Sur un site déjà en v6, `maybe_upgrade()` retourne immédiatement : **aucun ALTER** n'est exécuté. |
| Migrations | Uniquement additives : `ALTER TABLE … ADD COLUMN …` gardées par `SHOW COLUMNS` (human_code, preselected, payer_name, theme, ident_*). Le seul `DROP PRIMARY KEY` (ligne 134) est dans la branche v5, exécutée une seule fois (garde `version_compare($was_version,'5','<')`) — déjà passée. Aucun `TRUNCATE`, aucun `DELETE FROM`, aucun `DROP TABLE` hors `uninstall.php`. |
| `uninstall.php` | Ne s'exécute que sur **désinstallation** du plugin (garde `WP_UNINSTALL_PLUGIN`) : jamais lors d'une mise à jour de fichiers. |
| Activation | `register_activation_hook` → `activate()` = `CREATE TABLE IF NOT EXISTS` uniquement : ne touche pas aux tables existantes. (La mise à jour de fichiers ne déclenche même pas ce hook.) |
| Purge des données | Uniquement via les boutons admin explicites (`clp_admin_purge` → `CLP_DB::purge_theme()`, **par appel**), jamais automatiquement. |
| Options (`clp_calls`, `clp_global`) | `migrate()` est idempotent : ne remplit que si vide, ne supprime l'ancien `clp_settings` qu'une fois les appels en place. Un enregistrement de réglages pendant un dépôt n'affecte pas la requête en cours (options lues en début de requête). |
| Ordre des opérations d'un dépôt (`class-clp-upload.php`) | verrou `clp_lock_*` (transient 90 s, supprimé dans `finally`) → vérification HelloAsso → `wp_handle_upload` (fichier temporaire) → **`CLP_Dropbox::upload()` (ligne 413) PUIS seulement ensuite `CLP_DB::mark_deposited()` (ligne 433)** → journal (INSERT) → e-mail. La base n'est écrite qu'après succès Dropbox ; le journal est insert-only. |
| Retry / doublon | Upload Dropbox en `mode: overwrite` (`class-clp-dropbox.php:20`) : un nouvel essai écrase le même chemin → idempotent. Le verrou anti-double-soumission s'auto-expire (90 s) même si la requête meurt. |
| Nonces / contrat AJAX | Actions inchangées (`clp_verify`, `clp_deposit`, `clp_check_deposit`) et nonces à actions fixes (`wp_create_nonce('clp_…')`) : valides 12–24 h, indépendants de la version du code. Une page déjà chargée continue de fonctionner après le swap. |
| Caches | `delete_transient` ne concerne que des caches (token OAuth, verrou, compteur) — jamais des données. |

## Scénarios de mise à jour en pleine fenêtre

1. **Déploiement de fichiers mid-requête** : PHP inclut les fichiers par requête ; une requête qui
   démarre avant le swap et inclut un fichier après peut mélanger deux versions → **fatal sur cette
   seule requête** (500, journalisée `erreur-interne` avec `fichier:ligne` depuis la v1.5.11). Conséquence :
   le dépôt est refusé, **le billet n'est pas consommé** (`mark_deposited` non atteint), le verrou
   expire en 90 s, le déposant peut réessayer. Aucun fichier Dropbox, aucune ligne DB écrits.
   Éventuellement un fichier temporaire orphelin dans `wp-content/uploads` (invisible, sans effet).
2. **Bump de `DB_VERSION` en pleine fenêtre** (versions futures) : deux requêtes concurrentes peuvent
   tenter le même `ALTER TABLE ADD COLUMN` → l'une échoue avec « duplicate column » (inoffensif, loggé) ;
   verrou de métadonnées MySQL bref (ms). **Aucune perte de données** (colonnes additives uniquement).
   La v1.5.16 actuelle ne bump pas le schéma (v6 déjà en place).
3. **Changement de réglages pendant la fenêtre** : sans effet sur les requêtes en cours ; les nouvelles
   requêtes prennent les nouveaux réglages (comportement voulu).
4. **Assets front (CSS/JS)** : versionnés par `CLP_VERSION` → nouvelles URL, pas de cache périmé ; la
   page déjà ouverte garde son ancien JS qui reste compatible (mêmes endpoints/nonces).

## Ce qui serait dangereux (et n'existe pas dans le code actuel)

- `DROP`/`TRUNCATE`/`DELETE` automatiques, changement de nom de tables, purge au chargement ;
- changement des clés d'options sans migration, ou des noms d'actions AJAX / du contrat POST
  (`theme`, `ticket`, `nonce`, `subcategory`, `confirm_replace`, `file`) ;
- écriture DB avant succès de l'upload distant.

## Recommandations opérationnelles

1. **Déployer AVANT l'ouverture de la fenêtre** (idéal) — c'est le cas maintenant : la v1.5.16 ne
   fait aucun changement de schéma (DB v6 déjà en place), donc un déploiement immédiat est sans risque.
2. Si une mise à jour doit intervenir **pendant** la fenêtre : téléverser dans un dossier temporaire
   puis déplacer (`mv`) pour un swap quasi atomique ; **ne pas désactiver/réactiver le plugin** ;
   éviter si possible une version qui bump `DB_VERSION` en plein trafic ; vider le cache page/objet
   après le swap.
3. Après tout déploiement : un dépôt test + lecture du journal (colonne « motif ») pour détecter
   d'éventuelles lignes `erreur-interne` (avec `fichier:ligne`).
4. Les dépôts déjà effectués sont protégés : fichiers dans Dropbox (jamais touchés par une mise à
   jour), lignes en base (migrations additives), journal insert-only. La purge RGPD reste manuelle
   et par appel.
