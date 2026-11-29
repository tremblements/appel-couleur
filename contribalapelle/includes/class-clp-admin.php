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
        fputcsv($out, array('Sélection', 'Ticket', 'Commande HelloAsso', 'E-mail', 'Prénom', 'Nom', "Nom d'auteur", 'Adresse', 'Code postal', 'Ville', 'Pays', 'Sous-catégorie', 'Code humain', 'Chemin Dropbox', 'Déposé le', 'Mis à jour le'), ';', '"', '\\');
        foreach ($rows as $t) {
            $sel = !empty($t['preselected']) ? '1' : '0';
            $ident = array('prenom' => '', 'nom' => '', 'auteur' => '', 'adresse' => '', 'cp' => '', 'ville' => '', 'pays' => '');
            if ($sel === '1' && !empty($t['order_id'])) {
                $ident = CLP_HelloAsso::order_payer((string) $t['order_id'], $theme);
            }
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
            CLP_DB::log('admin', $ticket, 'success', 'preselection', $value ? 'ajoutée' : 'retirée', $theme);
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
            </p>

            <h2>Tickets et contributions déposées — appel « <?php echo esc_html($theme); ?> »</h2>
            <p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;">
                    <input type="hidden" name="action" value="clp_admin_export_tickets">
                    <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                    <?php wp_nonce_field('clp_admin_export_tickets'); ?>
                    <button type="submit" class="button button-small" title="Exporte tous les tickets de cet appel en CSV. Les colonnes d'identité (prénom, nom, nom d'auteur, adresse, CP, ville, pays) ne sont renseignées que pour les lignes dont la case « sélection » est cochée.">Exporter les tickets (CSV)</button>
                </form>
                <span class="description">La présélection s'enregistre avec le bouton ✔️ en bout de ligne (pas à chaque coche). Les colonnes d'identité ne s'affichent/s'exportent <strong>que si la case « sélection » est cochée</strong> (désanonymisation réservée au comité, RGPD) : Prénom, Nom, Nom d'auteur, Adresse, Code postal, Ville, Pays.</span>
            </p>
            <table class="widefat striped">
                <thead>
                    <tr><th>Ticket</th><th>Commande HelloAsso</th><th>E-mail</th><th>Sous-catégorie</th><th>Code humain</th><th>Présélection</th><th>Prénom</th><th>Nom</th><th>Nom d'auteur</th><th>Adresse</th><th>CP</th><th>Ville</th><th>Pays</th><th>Chemin Dropbox</th><th>Dépôt</th><th>Mise à jour</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($tickets as $t) : ?>
                    <tr>
                        <td><?php echo esc_html((string) $t['ticket']); ?></td>
                        <td><?php echo esc_html((string) $t['order_id']); ?></td>
                        <td><?php echo esc_html((string) $t['payer_email']); ?></td>
                        <td><?php echo esc_html((string) $t['subcategory']); ?></td>
                        <td><?php echo esc_html((string) ($t['human_code'] ?? '')); ?></td>
                        <td>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="clp_admin_toggle_preselected">
                                <input type="hidden" name="ticket" value="<?php echo esc_attr((string) $t['ticket']); ?>">
                                <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                                <input type="hidden" name="paged" value="<?php echo esc_attr((string) $paged); ?>">
                                <?php wp_nonce_field('clp_admin_toggle_preselected'); ?>
                                <input type="checkbox" name="preselected" value="1" <?php checked(!empty($t['preselected'])); ?> title="Cocher = contribution présélectionnée (visible via [clp_preselection] ; identité dé-anonymisée dans l'export CSV)">
                                <button type="submit" class="button button-small" title="Enregistrer la coche « sélection » de cette ligne">✔️</button>
                            </form>
                        </td>
                        <?php
                        $clp_sel = !empty($t['preselected']);
                        $clp_ident = array('prenom' => '', 'nom' => '', 'auteur' => '', 'adresse' => '', 'cp' => '', 'ville' => '', 'pays' => '');
                        if ($clp_sel && !empty($t['order_id'])) {
                            $clp_ident = CLP_HelloAsso::order_payer((string) $t['order_id'], $theme);
                        }
                        ?>
                        <td><?php echo esc_html($clp_sel ? $clp_ident['prenom'] : '—'); ?></td>
                        <td><?php echo esc_html($clp_sel ? $clp_ident['nom'] : '—'); ?></td>
                        <td><?php echo esc_html($clp_sel ? $clp_ident['auteur'] : '—'); ?></td>
                        <td><?php echo esc_html($clp_sel ? $clp_ident['adresse'] : '—'); ?></td>
                        <td><?php echo esc_html($clp_sel ? $clp_ident['cp'] : '—'); ?></td>
                        <td><?php echo esc_html($clp_sel ? $clp_ident['ville'] : '—'); ?></td>
                        <td><?php echo esc_html($clp_sel ? $clp_ident['pays'] : '—'); ?></td>
                        <td><?php echo esc_html((string) $t['dropbox_path']); ?></td>
                        <td><?php echo esc_html((string) $t['deposited_at']); ?></td>
                        <td><?php echo esc_html((string) $t['updated_at']); ?></td>
                        <td>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Supprimer ce ticket de la base (le fichier Dropbox n\'est PAS supprimé) ?');">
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
                    <tr><td colspan="17">Aucun ticket enregistré pour cet appel.</td></tr>
                <?php endif; ?>
                </tbody>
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

        </div>
        <?php
    }
}
