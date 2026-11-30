<?php
if (!defined('ABSPATH')) {
    exit;
}

class CLP_Admin
{
    const PER_PAGE = 10;

    public static function init(): void
    {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_clp_admin_delete_ticket', array(__CLASS__, 'delete_ticket'));
        add_action('admin_post_clp_admin_purge', array(__CLASS__, 'purge'));
        add_action('admin_post_clp_admin_toggle_preselected', array(__CLASS__, 'toggle_preselected'));
        add_action('admin_post_clp_admin_export_logs', array(__CLASS__, 'export_logs'));
        add_action('admin_post_clp_admin_export_tickets', array(__CLASS__, 'export_tickets'));
        add_action('admin_post_clp_admin_export_inscrits', array(__CLASS__, 'export_inscrits'));
    }

    /**
     * Export CSV des inscrits HelloAsso de l'appel (toutes les commandes de la
     * billetterie, payées ou non ; e-mails dédoublonnés) — pour préparer une NL.
     */
    public static function export_inscrits(): void
    {
        check_admin_referer('clp_admin_export_inscrits');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $theme = isset($_POST['theme']) ? CLP_Settings::sanitize_code(sanitize_text_field(wp_unslash($_POST['theme']))) : '';
        $back = self::suivi_url($theme !== '' ? $theme : '');
        if ($theme === '' || !CLP_Settings::theme_exists($theme)) {
            wp_safe_redirect(admin_url('admin.php?page=contribalapelle-suivi'));
            exit;
        }
        CLP_Settings::set_current($theme);
        $result = CLP_HelloAsso::all_orders();
        if ($result['error'] !== '') {
            wp_safe_redirect($back . '&clp_msg=' . rawurlencode('Export inscrits impossible (HelloAsso : ' . $result['error'] . ') — vérifiez la billetterie de cet appel et le bouton « Tester la connexion à la billetterie ».'));
            exit;
        }
        // E-mails ayant déjà déposé une contribution pour cet appel (table tickets).
        global $wpdb;
        $deposited_emails = array();
        $dep_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT payer_email FROM " . CLP_DB::tickets_table() . " WHERE theme = %s AND status = 'deposited' AND payer_email <> ''",
            $theme
        ), ARRAY_A);
        if (is_array($dep_rows)) {
            foreach ($dep_rows as $dr) {
                $deposited_emails[strtolower(trim((string) $dr['payer_email']))] = true;
            }
        }

        $seen = array();
        $rows = array();
        foreach ($result['orders'] as $order) {
            if (!is_array($order)) {
                continue;
            }
            $payer = isset($order['payer']) && is_array($order['payer']) ? $order['payer'] : array();
            $email = isset($payer['email']) ? strtolower(trim((string) $payer['email'])) : '';
            if ($email === '' || isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;
            // "Souscrit" = commande réellement payante (montant > 0 en centimes + Authorized/Processed) ; préinscription gratuite (amount = 0) = non.
            $paid = CLP_HelloAsso::order_subscribed($order);
            // Adresse postale : le payer de la LISTE des commandes est allégé (email/nom) ;
            // l'adresse complète vient du DÉTAIL de la commande /v5/orders/{id}.
            $addr = $paid ? CLP_HelloAsso::payer_address($order) : array('address' => '', 'zipCode' => '', 'city' => '');
            $rows[] = array(
                'email' => $email,
                'prenom' => isset($payer['firstName']) ? (string) $payer['firstName'] : '',
                'nom' => isset($payer['lastName']) ? (string) $payer['lastName'] : '',
                'commande' => isset($order['id']) ? (string) $order['id'] : '',
                'etat' => isset($order['state']) ? (string) $order['state'] : '',
                'date' => isset($order['date']) ? (string) $order['date'] : '',
                // "Souscrit" = commande réellement payante (montant total > 0 en centimes + Authorized/Processed).
                // Une préinscription gratuite (amount = 0) a des états Authorized/Processed mais rien n'a été payé.
                // Montant réellement versé, en euros, 2 décimales, VIRGULE décimale (format FR :
                // reconnu comme un nombre par LibreOffice/Excel FR à l'import du CSV) ; 0,00 si gratuit.
                'montant' => number_format(($paid ? CLP_HelloAsso::order_amount_cents($order) : 0) / 100, 2, ',', ''),
                'souscrit' => $paid ? 'oui' : 'non',
                // "Déposé" = une contribution a déjà été déposée avec cet e-mail pour cet appel.
                'depose' => isset($deposited_emails[$email]) ? 'oui' : 'non',
                // Adresse postale du payeur, UNIQUEMENT pour les commandes payantes (envoi du numéro papier).
                'adresse' => $addr['address'],
                'cp' => $addr['zipCode'],
                'ville' => $addr['city'],
            );
        }
        $nb_payants = 0;
        $nb_addr = 0;
        foreach ($rows as $r) {
            if ($r['souscrit'] === 'oui') {
                $nb_payants++;
            }
            if ($r['adresse'] !== '') {
                $nb_addr++;
            }
        }
        CLP_DB::log('admin', '', 'success', 'export-inscrits', count($rows) . ' inscrit(s) exporté(s) en CSV depuis HelloAsso — ' . $nb_payants . ' payant(s), ' . $nb_addr . ' adresse(s) renseignée(s)', $theme);

        $filename = 'inscrits-' . $theme . '-' . CLP_Window::now()->format('Ymd-His') . '.csv';
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        if ($out === false) {
            wp_die('Export impossible.');
        }
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel / outils de NL
        fputcsv($out, array('E-mail', 'Prénom', 'Nom', 'N° commande', 'État', 'Date de commande', 'Montant payé (€)', 'Souscrit', 'Déposé', 'Adresse', 'Code postal', 'Ville'), ';', '"', '\\');
        foreach ($rows as $r) {
            fputcsv($out, array($r['email'], $r['prenom'], $r['nom'], $r['commande'], $r['etat'], $r['date'], $r['montant'], $r['souscrit'], $r['depose'], $r['adresse'], $r['cp'], $r['ville']), ';', '"', '\\');
        }
        fclose($out);
        exit;
    }

    /**
     * Export CSV des tickets d'un appel. Les colonnes d'identité (prénom, nom,
     * nom d'auteur, adresse, CP, ville, pays) ne sont renseignées QUE pour les
     * lignes dont la case « sélection » est cochée (désanonymisation RGPD).
     */
    public static function export_tickets(): void
    {
        check_admin_referer('clp_admin_export_tickets');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $theme = isset($_POST['theme']) ? CLP_Settings::sanitize_code(sanitize_text_field(wp_unslash($_POST['theme']))) : '';
        if ($theme === '' || !CLP_Settings::theme_exists($theme)) {
            wp_safe_redirect(admin_url('admin.php?page=contribalapelle-suivi'));
            exit;
        }
        CLP_Settings::set_current($theme);
        $rows = CLP_DB::all_tickets($theme);
        CLP_DB::log('admin', '', 'success', 'export-tickets', count($rows) . ' ticket(s) exportés en CSV', $theme);

        $filename = 'tickets-' . $theme . '-' . CLP_Window::now()->format('Ymd-His') . '.csv';
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        if ($out === false) {
            wp_die('Export impossible.');
        }
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel
        fputcsv($out, array('Préselection', 'Ticket', 'Commande HelloAsso', 'E-mail', 'Prénom', 'Nom', "Nom d'auteur", 'Adresse', 'Code postal', 'Ville', 'Pays', 'Sous-catégorie', 'Code humain', 'Chemin Dropbox', 'Déposé le', 'Mis à jour le'), ';', '"', '\\');
        foreach ($rows as $t) {
            $sel = !empty($t['preselected']) ? '1' : '0';
            // Identité = saisie admin enregistrée en base (colonnes ident_*).
            $ident = array(
                'prenom' => (string) ($t['ident_prenom'] ?? ''),
                'nom' => (string) ($t['ident_nom'] ?? ''),
                'auteur' => (string) ($t['ident_auteur'] ?? ''),
                'adresse' => (string) ($t['ident_adresse'] ?? ''),
                'cp' => (string) ($t['ident_cp'] ?? ''),
                'ville' => (string) ($t['ident_ville'] ?? ''),
                'pays' => (string) ($t['ident_pays'] ?? ''),
            );
            fputcsv($out, array(
                $sel,
                (string) $t['ticket'],
                (string) $t['order_id'],
                (string) $t['payer_email'],
                $ident['prenom'],
                $ident['nom'],
                $ident['auteur'],
                $ident['adresse'],
                $ident['cp'],
                $ident['ville'],
                $ident['pays'],
                (string) $t['subcategory'],
                (string) ($t['human_code'] ?? ''),
                (string) $t['dropbox_path'],
                (string) $t['deposited_at'],
                (string) $t['updated_at'],
            ), ';', '"', '\\');
        }
        fclose($out);
        exit;
    }

    /**
     * Export CSV du journal des opérations de l'appel sélectionné (toutes les entrées).
     */
    public static function export_logs(): void
    {
        check_admin_referer('clp_admin_export_logs');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $theme = isset($_POST['theme']) ? CLP_Settings::sanitize_code(sanitize_text_field(wp_unslash($_POST['theme']))) : '';
        if ($theme === '' || !CLP_Settings::theme_exists($theme)) {
            wp_safe_redirect(admin_url('admin.php?page=contribalapelle-suivi'));
            exit;
        }
        $rows = CLP_DB::all_logs($theme);
        CLP_DB::log('admin', '', 'success', 'export-journal', count($rows) . ' ligne(s) exportées en CSV', $theme);

        $filename = 'journal-' . $theme . '-' . CLP_Window::now()->format('Ymd-His') . '.csv';
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        if ($out === false) {
            wp_die('Export impossible.');
        }
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel
        fputcsv($out, array('Date (Paris)', 'Action', 'Ticket', 'Statut', 'Motif', 'Détail', 'Thème'), ';', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($out, array(
                (string) $row['created_at'],
                (string) $row['action'],
                (string) $row['ticket'],
                (string) $row['status'],
                (string) $row['reason'],
                (string) $row['detail'],
                (string) $row['theme'],
            ), ';', '"', '\\');
        }
        fclose($out);
        exit;
    }

    private static function suivi_url(string $theme = '', int $paged = 1): string
    {
        $url = admin_url('admin.php?page=contribalapelle-suivi');
        if ($theme !== '') {
            $url .= '&theme=' . rawurlencode($theme);
        }
        if ($paged > 1) {
            $url .= '&paged=' . $paged;
        }
        return $url;
    }

    /**
     * Thème sélectionné dans le suivi (GET ?theme=), défaut : premier appel.
     */
    private static function current_theme_param(): string
    {
        $theme = isset($_GET['theme']) ? CLP_Settings::sanitize_code(sanitize_text_field(wp_unslash($_GET['theme']))) : '';
        if ($theme === '' || !CLP_Settings::theme_exists($theme)) {
            $calls = CLP_Settings::calls();
            $theme = $calls !== array() ? (string) array_key_first($calls) : '';
        }
        return $theme;
    }

    public static function toggle_preselected(): void
    {
        check_admin_referer('clp_admin_toggle_preselected');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $ticket = isset($_POST['ticket']) ? sanitize_text_field(wp_unslash($_POST['ticket'])) : '';
        $theme = isset($_POST['theme']) ? CLP_Settings::sanitize_code(sanitize_text_field(wp_unslash($_POST['theme']))) : '';
        $paged = max(1, (int) ($_POST['paged'] ?? 1));
        $value = !empty($_POST['preselected']) ? 1 : 0;
        if ($ticket !== '' && $theme !== '') {
            CLP_DB::set_preselected($ticket, $value, $theme);
            $log_detail = $value ? 'ajoutée' : 'retirée';
            $has_ident = false;
            foreach ($_POST as $k => $v) {
                if (strpos((string) $k, 'ident_') === 0) {
                    $has_ident = true;
                    break;
                }
            }
            if ($has_ident) {
                $ident = array();
                foreach (array('prenom', 'nom', 'auteur', 'adresse', 'cp', 'ville', 'pays') as $fk) {
                    $raw = isset($_POST['ident_' . $fk]) ? wp_unslash($_POST['ident_' . $fk]) : '';
                    $ident[$fk] = is_string($raw) ? sanitize_text_field($raw) : '';
                }
                CLP_DB::save_identity($theme, $ticket, $ident);
                $log_detail .= ' + identité enregistrée';
            }
            CLP_DB::log('admin', $ticket, 'success', 'preselection', $log_detail, $theme);
        }
        wp_safe_redirect(self::suivi_url($theme, $paged));
        exit;
    }

    public static function menu(): void
    {
        add_menu_page(
            'Contribalapelle — Suivi des dépôts',
            'Contribalapelle',
            'manage_options',
            'contribalapelle-suivi',
            array(__CLASS__, 'render_page'),
            'dashicons-upload',
            80
        );
    }

    public static function delete_ticket(): void
    {
        check_admin_referer('clp_admin_delete_ticket');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $ticket = isset($_POST['ticket']) ? sanitize_text_field(wp_unslash($_POST['ticket'])) : '';
        $theme = isset($_POST['theme']) ? CLP_Settings::sanitize_code(sanitize_text_field(wp_unslash($_POST['theme']))) : '';
        $paged = max(1, (int) ($_POST['paged'] ?? 1));
        if ($ticket !== '' && $theme !== '') {
            global $wpdb;
            $wpdb->delete(CLP_DB::tickets_table(), array('theme' => $theme, 'ticket' => $ticket), array('%s', '%s'));
            CLP_DB::log('admin', $ticket, 'success', 'suppression-ticket', 'manuelle (admin)', $theme);
        }
        wp_safe_redirect(self::suivi_url($theme, $paged));
        exit;
    }

    public static function purge(): void
    {
        check_admin_referer('clp_admin_purge');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $theme = isset($_POST['theme']) ? CLP_Settings::sanitize_code(sanitize_text_field(wp_unslash($_POST['theme']))) : '';
        if ($theme !== '' && CLP_Settings::theme_exists($theme)) {
            CLP_DB::purge_theme($theme);
            CLP_DB::log('admin', '', 'success', 'purge-rgpd', 'données de l\'appel « ' . $theme . ' » supprimées (tickets + journal)', $theme);
        }
        wp_safe_redirect(self::suivi_url($theme));
        exit;
    }

    public static function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $calls = CLP_Settings::calls();
        $theme = self::current_theme_param();
        CLP_Settings::set_current($theme);
        $paged = max(1, (int) (isset($_GET['paged']) ? $_GET['paged'] : 1));
        $per_page = self::PER_PAGE;
        $logs = CLP_DB::recent_logs($theme, $paged, $per_page);
        $total_logs = CLP_DB::count_logs($theme);
        $total_pages = max(1, (int) ceil($total_logs / $per_page));
        $tickets = CLP_DB::recent_tickets($theme, 200);
        ?>
        <div class="wrap">
            <h1>Contribalapelle — Suivi des dépôts <span class="clp-version">v<?php echo esc_html(CLP_VERSION); ?></span></h1>
            <?php if (isset($_GET['clp_msg'])) : ?>
                <div class="notice notice-info"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['clp_msg']))); ?></p></div>
            <?php endif; ?>

            <?php if (count($calls) > 1) : ?>
                <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="margin: 0.5em 0 1em;">
                    <input type="hidden" name="page" value="contribalapelle-suivi">
                    <label for="clp-suivi-theme"><strong>Appel (thème) :</strong></label>
                    <select id="clp-suivi-theme" name="theme" onchange="this.form.submit();">
                        <?php foreach ($calls as $t => $call) : ?>
                            <option value="<?php echo esc_attr($t); ?>" <?php selected($t, $theme); ?>><?php echo esc_html($t . ' — ' . $call['appel_label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit" class="button">Afficher</button></noscript>
                </form>
            <?php else : ?>
                <p><strong>Appel suivi :</strong> <code><?php echo esc_html($theme); ?></code>
                    <?php if ($theme !== '') : ?>— <?php echo esc_html((string) ($calls[$theme]['appel_label'] ?? '')); ?><?php endif; ?>
                </p>
            <?php endif; ?>
            <p>
                <a class="button" href="<?php echo esc_url(admin_url('options-general.php?page=contribalapelle&theme=' . rawurlencode($theme))); ?>">Réglages de cet appel</a>
                <a class="button" href="<?php echo esc_url(admin_url('options-general.php?page=contribalapelle')); ?>">Tous les appels</a>
            </p>
            <p>Chaque tentative (vérification ou dépôt, réussie ou refusée) est journalisée pour cet appel. Les données sont supprimées après la publication du numéro de la revue.</p>
            <p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;">
                    <input type="hidden" name="action" value="clp_admin_purge">
                    <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                    <?php wp_nonce_field('clp_admin_purge'); ?>
                    <button type="submit" class="button" onclick="return confirm('Supprimer TOUTES les données de l\'appel « <?php echo esc_js($theme); ?> » (tickets + journal de cet appel) ? Opération RGPD, à faire après la publication du numéro.');">Purger les données de cet appel (RGPD)</button>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block; margin-left:0.5em;">
                    <input type="hidden" name="action" value="clp_admin_export_inscrits">
                    <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                    <?php wp_nonce_field('clp_admin_export_inscrits'); ?>
                    <button type="submit" class="button" title="Récupère sur HelloAsso toutes les commandes de la billetterie de cet appel (payées ou non, e-mails dédoublonnés) et les exporte en CSV pour préparer une newsletter aux inscrits.">Exporter les e-mails des inscrits HelloAsso (CSV)</button>
                </form>
            </p>
            <p class="description">L'export des inscrits lit la billetterie réglée pour l'appel « <?php echo esc_html($theme); ?> » (toutes les commandes, y compris les préinscriptions gratuites ; un e-mail = une ligne). Fichier <code>inscrits-<?php echo esc_html($theme); ?>-&lt;date&gt;.csv</code> : E-mail ; Prénom ; Nom ; N° commande ; État ; Date ; <strong>Montant payé (€)</strong> (2 décimales, virgule décimale — nombre reconnu par LibreOffice/Excel FR ; 0,00 si gratuit — distingue don et souscription) ; <strong>Souscrit</strong> (montant > 0 : oui/non — préinscription gratuite = non) ; <strong>Déposé</strong> (contribution déjà déposée pour cet e-mail : oui/non) ; <strong>Adresse ; Code postal ; Ville</strong> (du payeur, uniquement pour les commandes payantes — envoi du numéro papier). Colonnes directement utilisables en formule conditionnelle dans Brevo.</p>

            <h2>Tickets et contributions déposées — appel « <?php echo esc_html($theme); ?> »</h2>
            <p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;">
                    <input type="hidden" name="action" value="clp_admin_export_tickets">
                    <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                    <?php wp_nonce_field('clp_admin_export_tickets'); ?>
                    <button type="submit" class="button button-small" title="Exporte tous les tickets de cet appel en CSV, dont les colonnes d'identité saisies par l'admin dans la ligne (prénom, nom, nom d'auteur, adresse, CP, ville, pays) telles qu'enregistrées en base.">Exporter les tickets (CSV)</button>
                </form>
                <span class="description">La case « Présélection » (colonne isolée) s'enregistre avec le ✔️ en bout de ligne et marque la présélection visible via [clp_preselection]. L'<strong>identité</strong> (prénom, nom, nom d'auteur, adresse, CP, ville, pays — infos reçues des auteurs a posteriori) se saisit dans une <strong>fenêtre</strong> ouverte par le ✏️ de la ligne, puis enregistrée en base avec ✔️ ; elle est affichée ici (résumé) et exportée dans le CSV.</span>
            </p>
            <table class="widefat striped">
                <thead>
                    <tr><th>Ticket</th><th>Commande HelloAsso</th><th>E-mail</th><th>Sous-catégorie</th><th>Code humain</th><th>Préselection</th><th>Identité (saisie admin)</th><th>Chemin Dropbox</th><th>Dépôt</th><th>Mise à jour</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($tickets as $t) : ?>
                    <?php $clp_row_id = 'clp-row-' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $t['ticket']); ?>
                    <tr>
                        <td>
                            <?php echo esc_html((string) $t['ticket']); ?>
                            <form id="<?php echo esc_attr($clp_row_id); ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="clp_admin_toggle_preselected">
                                <input type="hidden" name="ticket" value="<?php echo esc_attr((string) $t['ticket']); ?>">
                                <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                                <input type="hidden" name="paged" value="<?php echo esc_attr((string) $paged); ?>">
                                <?php wp_nonce_field('clp_admin_toggle_preselected'); ?>
                            </form>
                        </td>
                        <td><?php echo esc_html((string) $t['order_id']); ?></td>
                        <td><?php echo esc_html((string) $t['payer_email']); ?></td>
                        <td><?php echo esc_html((string) $t['subcategory']); ?></td>
                        <td><?php echo esc_html((string) ($t['human_code'] ?? '')); ?></td>
                        <td style="text-align:center; vertical-align:middle;">
                            <input type="checkbox" form="<?php echo esc_attr($clp_row_id); ?>" name="preselected" value="1" <?php checked(!empty($t['preselected'])); ?> title="Préselection = contribution présélectionnée (visible via [clp_preselection])">
                        </td>
                        <td>
                            <?php
                            $clp_name = trim(((string) ($t['ident_prenom'] ?? '')) . ' ' . ((string) ($t['ident_nom'] ?? '')));
                            $clp_summary = $clp_name !== '' ? $clp_name : (string) ($t['ident_ville'] ?? '');
                            ?>
                            <span class="clp-ident-summary"><?php echo esc_html($clp_summary !== '' ? $clp_summary : '—'); ?></span>
                            <button type="button" class="button button-small clp-edit-ident" title="Saisir l'identité de cette contribution (fenêtre)"
                                data-ticket="<?php echo esc_attr((string) $t['ticket']); ?>"
                                data-sel="<?php echo !empty($t['preselected']) ? '1' : '0'; ?>"
                                data-prenom="<?php echo esc_attr((string) ($t['ident_prenom'] ?? '')); ?>"
                                data-nom="<?php echo esc_attr((string) ($t['ident_nom'] ?? '')); ?>"
                                data-auteur="<?php echo esc_attr((string) ($t['ident_auteur'] ?? '')); ?>"
                                data-adresse="<?php echo esc_attr((string) ($t['ident_adresse'] ?? '')); ?>"
                                data-cp="<?php echo esc_attr((string) ($t['ident_cp'] ?? '')); ?>"
                                data-ville="<?php echo esc_attr((string) ($t['ident_ville'] ?? '')); ?>"
                                data-pays="<?php echo esc_attr((string) ($t['ident_pays'] ?? '')); ?>">✏️</button>
                        </td>
                        <td><?php echo esc_html((string) $t['dropbox_path']); ?></td>
                        <td><?php echo esc_html((string) $t['deposited_at']); ?></td>
                        <td><?php echo esc_html((string) $t['updated_at']); ?></td>
                        <td>
                            <button type="submit" form="<?php echo esc_attr($clp_row_id); ?>" class="button button-small" title="Enregistrer la coche « sélection » de cette ligne">✔️</button>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;" onsubmit="return confirm('Supprimer ce ticket de la base (le fichier Dropbox n\'est PAS supprimé) ?');">
                                <input type="hidden" name="action" value="clp_admin_delete_ticket">
                                <input type="hidden" name="ticket" value="<?php echo esc_attr((string) $t['ticket']); ?>">
                                <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                                <input type="hidden" name="paged" value="<?php echo esc_attr((string) $paged); ?>">
                                <?php wp_nonce_field('clp_admin_delete_ticket'); ?>
                                <button type="submit" class="button button-small">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($tickets === array()) : ?>
                    <tr><td colspan="11">Aucun ticket enregistré pour cet appel.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            </table>
            <h2>Journal des opérations — appel « <?php echo esc_html($theme); ?> » (<?php echo esc_html((string) $total_logs); ?> entrées)</h2>
            <p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;">
                    <input type="hidden" name="action" value="clp_admin_export_logs">
                    <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                    <?php wp_nonce_field('clp_admin_export_logs'); ?>
                    <button type="submit" class="button button-small" title="Exporte TOUTES les entrées du journal de cet appel en CSV (ordre chronologique, UTF-8, point-virgule — lisible dans Excel)">Exporter le journal (CSV)</button>
                </form>
                <span class="description">CSV de l'appel « <?php echo esc_html($theme); ?> » uniquement, toutes les entrées (pas seulement la page affichée), ordre chronologique.</span>
            </p>
            <?php if ($total_pages > 1) : ?>
                <div class="tablenav">
                    <div class="tablenav-pages">
                        <?php
                        echo paginate_links(array(
                            'base' => add_query_arg(array('paged' => '%#%', 'theme' => $theme), admin_url('admin.php?page=contribalapelle-suivi')),
                            'format' => '',
                            'prev_text' => '&laquo; Précédent',
                            'next_text' => 'Suivant &raquo;',
                            'current' => $paged,
                            'total' => $total_pages,
                        ));
                        ?>
                        <span class="displaying-num">Page <?php echo esc_html((string) $paged); ?> / <?php echo esc_html((string) $total_pages); ?></span>
                    </div>
                </div>
            <?php endif; ?>
            <table class="widefat striped">
                <thead>
                    <tr><th>Date (Paris)</th><th>Action</th><th>Ticket</th><th>Statut</th><th>Motif</th><th>Détail</th></tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $log) : ?>
                    <tr>
                        <td><?php echo esc_html((string) $log['created_at']); ?></td>
                        <td><?php echo esc_html((string) $log['action']); ?></td>
                        <td><?php echo esc_html((string) $log['ticket']); ?></td>
                        <td><?php echo esc_html((string) $log['status']); ?></td>
                        <td><?php echo esc_html((string) $log['reason']); ?></td>
                        <td><?php echo esc_html((string) $log['detail']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($logs === array()) : ?>
                    <tr><td colspan="6">Aucune opération enregistrée pour cet appel.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <?php if ($total_pages > 1) : ?>
                <div class="tablenav">
                    <div class="tablenav-pages">
                        <?php
                        echo paginate_links(array(
                            'base' => add_query_arg(array('paged' => '%#%', 'theme' => $theme), admin_url('admin.php?page=contribalapelle-suivi')),
                            'format' => '',
                            'prev_text' => '&laquo; Précédent',
                            'next_text' => 'Suivant &raquo;',
                            'current' => $paged,
                            'total' => $total_pages,
                        ));
                        ?>
                    </div>
                </div>
            <?php endif; ?>

            <style>
            .clp-modal-backdrop { position: fixed; inset: 0; background: rgba(0,0,0,.45); display: none; align-items: center; justify-content: center; z-index: 100000; }
            .clp-modal-backdrop.clp-open { display: flex; }
            .clp-modal { background: #fff; border-radius: 10px; padding: 1.2rem 1.4rem; width: min(560px, 92vw); max-height: 85vh; overflow: auto; box-shadow: 0 10px 40px rgba(0,0,0,.35); }
            .clp-modal h3 { margin-top: 0; }
            .clp-modal .clp-modal-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 14px; }
            .clp-modal label { font-size: .8rem; color: #555; display: block; }
            .clp-modal input[type=text] { width: 100%; }
            .clp-modal .clp-modal-actions { margin-top: 12px; display: flex; gap: 8px; align-items: center; }
            </style>

            <div class="clp-modal-backdrop" id="clp-ident-backdrop">
                <div class="clp-modal" role="dialog" aria-modal="true" aria-labelledby="clp-ident-title">
                    <h3 id="clp-ident-title">Identité de la contribution — ticket <code id="clp-m-ticket-label"></code></h3>
                    <form id="clp-ident-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="clp_admin_toggle_preselected">
                        <input type="hidden" name="ticket" id="clp-m-ticket">
                        <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                        <input type="hidden" name="paged" value="<?php echo esc_attr((string) $paged); ?>">
                        <input type="hidden" name="preselected" id="clp-m-sel" value="0">
                        <?php wp_nonce_field('clp_admin_toggle_preselected'); ?>
                        <div class="clp-modal-grid">
                            <?php foreach (array('prenom' => 'Prénom', 'nom' => 'Nom', 'auteur' => "Nom d'auteur", 'adresse' => 'Adresse', 'cp' => 'Code postal', 'ville' => 'Ville', 'pays' => 'Pays') as $fk => $fl) : ?>
                                <label><?php echo esc_html($fl); ?>
                                    <input type="text" name="ident_<?php echo esc_attr($fk); ?>" id="clp-m-<?php echo esc_attr($fk); ?>" maxlength="255">
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="clp-modal-actions">
                            <button type="submit" class="button button-primary">✔️ Enregistrer l'identité</button>
                            <button type="button" class="button" id="clp-m-close">Annuler</button>
                            <span class="description">Saisie admin (infos reçues des auteurs a posteriori) — enregistrée en base, affichée dans le tableau et exportée en CSV.</span>
                        </div>
                    </form>
                </div>
            </div>
            <script>
            (function () {
                var backdrop = document.getElementById('clp-ident-backdrop');
                if (!backdrop) { return; }
                var fields = ['prenom', 'nom', 'auteur', 'adresse', 'cp', 'ville', 'pays'];
                function openModal(btn) {
                    document.getElementById('clp-m-ticket').value = btn.getAttribute('data-ticket');
                    document.getElementById('clp-m-ticket-label').textContent = btn.getAttribute('data-ticket');
                    document.getElementById('clp-m-sel').value = btn.getAttribute('data-sel') === '1' ? '1' : '0';
                    for (var i = 0; i < fields.length; i++) {
                        document.getElementById('clp-m-' + fields[i]).value = btn.getAttribute('data-' + fields[i]) || '';
                    }
                    backdrop.classList.add('clp-open');
                }
                function closeModal() { backdrop.classList.remove('clp-open'); }
                var btns = document.querySelectorAll('.clp-edit-ident');
                for (var i = 0; i < btns.length; i++) {
                    btns[i].addEventListener('click', function () { openModal(this); });
                }
                document.getElementById('clp-m-close').addEventListener('click', closeModal);
                backdrop.addEventListener('click', function (ev) { if (ev.target === backdrop) { closeModal(); } });
                document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { closeModal(); } });
            })();
            </script>
        </div>
        <?php
    }
}
