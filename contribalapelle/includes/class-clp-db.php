<?php
if (!defined('ABSPATH')) {
    exit;
}

class CLP_DB
{
    const DB_VERSION = '6';

    public static function tickets_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'contribalapelle_tickets';
    }

    public static function logs_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'contribalapelle_logs';
    }

    /**
     * Thème à utiliser quand le paramètre $theme est vide : le thème courant
     * (défini par le point d'entrée : shortcode, AJAX, page admin).
     */
    private static function theme(string $theme = ''): string
    {
        if ($theme !== '') {
            return $theme;
        }
        $current = CLP_Settings::current_theme();
        return $current !== '' ? $current : 'appel';
    }

    public static function activate(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $tickets = self::tickets_table();
        $logs = self::logs_table();

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$tickets} (
            theme VARCHAR(64) NOT NULL DEFAULT '',
            ticket VARCHAR(64) NOT NULL,
            order_id VARCHAR(64) NOT NULL DEFAULT '',
            payer_email VARCHAR(190) NOT NULL DEFAULT '',
            payer_name VARCHAR(128) NULL DEFAULT NULL,
            subcategory VARCHAR(32) NULL DEFAULT NULL,
            human_code VARCHAR(16) NULL DEFAULT NULL,
            preselected TINYINT(1) NOT NULL DEFAULT 0,
            ident_prenom VARCHAR(128) NOT NULL DEFAULT '',
            ident_nom VARCHAR(128) NOT NULL DEFAULT '',
            ident_auteur VARCHAR(128) NOT NULL DEFAULT '',
            ident_adresse VARCHAR(255) NOT NULL DEFAULT '',
            ident_cp VARCHAR(32) NOT NULL DEFAULT '',
            ident_ville VARCHAR(128) NOT NULL DEFAULT '',
            ident_pays VARCHAR(64) NOT NULL DEFAULT '',
            dropbox_path VARCHAR(512) NULL DEFAULT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            deposited_at DATETIME NULL DEFAULT NULL,
            updated_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (theme, ticket)
        ) {$charset};");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$logs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            theme VARCHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            action VARCHAR(16) NOT NULL DEFAULT '',
            ticket VARCHAR(64) NOT NULL DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT '',
            reason VARCHAR(64) NOT NULL DEFAULT '',
            detail VARCHAR(512) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            KEY theme (theme)
        ) {$charset};");

        update_option('clp_db_version', self::DB_VERSION);
    }

    public static function maybe_upgrade(): void
    {
        global $wpdb;
        if (get_option('clp_db_version') === self::DB_VERSION) {
            return;
        }
        $was_version = get_option('clp_db_version');
        self::activate();

        $tickets = self::tickets_table();
        $logs = self::logs_table();

        // Colonnes ajoutées au fil des versions (installations existantes).
        foreach (array(
            'human_code' => "ADD COLUMN human_code VARCHAR(16) NULL DEFAULT NULL AFTER subcategory",
            'preselected' => "ADD COLUMN preselected TINYINT(1) NOT NULL DEFAULT 0 AFTER human_code",
            'payer_name' => "ADD COLUMN payer_name VARCHAR(128) NULL DEFAULT NULL AFTER payer_email",
            'ident_prenom' => "ADD COLUMN ident_prenom VARCHAR(128) NOT NULL DEFAULT '' AFTER preselected",
            'ident_nom' => "ADD COLUMN ident_nom VARCHAR(128) NOT NULL DEFAULT '' AFTER ident_prenom",
            'ident_auteur' => "ADD COLUMN ident_auteur VARCHAR(128) NOT NULL DEFAULT '' AFTER ident_nom",
            'ident_adresse' => "ADD COLUMN ident_adresse VARCHAR(255) NOT NULL DEFAULT '' AFTER ident_auteur",
            'ident_cp' => "ADD COLUMN ident_cp VARCHAR(32) NOT NULL DEFAULT '' AFTER ident_adresse",
            'ident_ville' => "ADD COLUMN ident_ville VARCHAR(128) NOT NULL DEFAULT '' AFTER ident_cp",
            'ident_pays' => "ADD COLUMN ident_pays VARCHAR(64) NOT NULL DEFAULT '' AFTER ident_ville",
        ) as $col => $alter) {
            $exists = $wpdb->get_results("SHOW COLUMNS FROM {$tickets} LIKE '{$col}'");
            if ($exists === array()) {
                $wpdb->query("ALTER TABLE {$tickets} {$alter}");
            }
        }

        // v5 : colonne theme + clé primaire composite (theme, ticket).
        if ($was_version !== false && $was_version !== '' && version_compare((string) $was_version, '5', '<')) {
            foreach (array($tickets, $logs) as $table) {
                $exists = $wpdb->get_results("SHOW COLUMNS FROM {$table} LIKE 'theme'");
                if ($exists === array()) {
                    $wpdb->query("ALTER TABLE {$table} ADD COLUMN theme VARCHAR(64) NOT NULL DEFAULT ''");
                }
            }
            // Rattachement des lignes existantes au premier appel déclaré.
            $calls = CLP_Settings::calls();
            $default_theme = $calls !== array() ? (string) array_key_first($calls) : 'appel';
            $wpdb->query($wpdb->prepare("UPDATE {$tickets} SET theme = %s WHERE theme = ''", $default_theme));
            $wpdb->query($wpdb->prepare("UPDATE {$logs} SET theme = %s WHERE theme = ''", $default_theme));
            // Clé primaire composite sur les tickets.
            $pk = $wpdb->get_results("SHOW INDEX FROM {$tickets} WHERE Key_name = 'PRIMARY'");
            $pk_cols = array();
            if (is_array($pk)) {
                foreach ($pk as $idx) {
                    $pk_cols[] = (string) $idx->Column_name;
                }
            }
            if ($pk_cols !== array('theme', 'ticket')) {
                $wpdb->query("ALTER TABLE {$tickets} DROP PRIMARY KEY");
                $wpdb->query("ALTER TABLE {$tickets} ADD PRIMARY KEY (theme, ticket)");
            }
            $wpdb->query("ALTER TABLE {$logs} ADD KEY theme (theme)");
        }

        update_option('clp_db_version', self::DB_VERSION);
    }

    public static function get_ticket(string $ticket, string $theme = ''): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . self::tickets_table() . ' WHERE theme = %s AND ticket = %s', self::theme($theme), $ticket),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }

    public static function upsert_pending(string $ticket, string $order_id, string $email, string $name = '', string $theme = ''): void
    {
        global $wpdb;
        $theme = self::theme($theme);
        $now = CLP_Window::now()->format('Y-m-d H:i:s');
        $existing = self::get_ticket($ticket, $theme);
        if ($existing === null) {
            $wpdb->insert(self::tickets_table(), array(
                'theme' => $theme,
                'ticket' => $ticket,
                'order_id' => $order_id,
                'payer_email' => $email,
                'payer_name' => $name,
                'status' => 'pending',
                'updated_at' => $now,
            ));
            return;
        }
        if ($existing['status'] === 'deposited') {
            return;
        }
        $data = array('updated_at' => $now);
        $where = array('theme' => $theme, 'ticket' => $ticket);
        if ($existing['order_id'] === '' && $order_id !== '') {
            $data['order_id'] = $order_id;
        }
        if ($existing['payer_email'] === '' && $email !== '') {
            $data['payer_email'] = $email;
        }
        if ($name !== '') {
            $data['payer_name'] = $name;
        }
        if (count($data) > 1) {
            $wpdb->update(self::tickets_table(), $data, $where);
        }
    }

    public static function mark_deposited(string $ticket, string $subcategory, string $dropbox_path, string $email, string $human_code = '', string $theme = ''): void
    {
        global $wpdb;
        $theme = self::theme($theme);
        $now = CLP_Window::now()->format('Y-m-d H:i:s');
        $existing = self::get_ticket($ticket, $theme);
        $data = array(
            'status' => 'deposited',
            'subcategory' => $subcategory,
            'human_code' => $human_code,
            'dropbox_path' => $dropbox_path,
            'updated_at' => $now,
        );
        if ($email !== '') {
            $data['payer_email'] = $email;
        }
        if ($existing !== null && !empty($existing['deposited_at'])) {
            $data['deposited_at'] = $existing['deposited_at'];
        } else {
            $data['deposited_at'] = $now;
        }
        $wpdb->update(self::tickets_table(), $data, array('theme' => $theme, 'ticket' => $ticket));
    }

    /**
     * Enregistre les champs d'identité saisis par l'admin dans la ligne (tickets).
     */
    public static function save_identity(string $theme, string $ticket, array $fields): void
    {
        global $wpdb;
        $data = array();
        foreach (array('prenom', 'nom', 'auteur', 'adresse', 'cp', 'ville', 'pays') as $fk) {
            $data['ident_' . $fk] = isset($fields[$fk]) ? substr((string) $fields[$fk], 0, 255) : '';
        }
        $wpdb->update(self::tickets_table(), $data, array('theme' => self::theme($theme), 'ticket' => $ticket));
    }

    public static function set_payer_name(string $ticket, string $name, string $theme = ''): void
    {
        global $wpdb;
        if ($name !== '') {
            $wpdb->update(self::tickets_table(), array('payer_name' => $name), array('theme' => self::theme($theme), 'ticket' => $ticket));
        }
    }

    public static function count_deposits(string $theme = ''): int
    {
        global $wpdb;
        $n = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM " . self::tickets_table() . " WHERE status = 'deposited' AND theme = %s",
            self::theme($theme)
        ));
        return is_numeric($n) ? (int) $n : 0;
    }

    public static function set_preselected(string $ticket, int $value, string $theme = ''): void
    {
        global $wpdb;
        $wpdb->update(self::tickets_table(), array('preselected' => $value ? 1 : 0), array('theme' => self::theme($theme), 'ticket' => $ticket));
    }

    public static function preselected_list(string $theme = ''): array
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT human_code, subcategory, deposited_at FROM " . self::tickets_table()
                . " WHERE preselected = 1 AND status = 'deposited' AND theme = %s ORDER BY deposited_at ASC",
                self::theme($theme)
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : array();
    }

    public static function used_codes(string $theme = ''): array
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT human_code FROM " . self::tickets_table() . " WHERE theme = %s AND human_code IS NOT NULL AND human_code <> ''",
                self::theme($theme)
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return array();
        }
        return array_values(array_map(function ($row) {
            return (string) $row['human_code'];
        }, $rows));
    }

    public static function log(string $action, string $ticket, string $status, string $reason = '', string $detail = '', string $theme = ''): void
    {
        global $wpdb;
        $wpdb->insert(self::logs_table(), array(
            'theme' => self::theme($theme),
            'created_at' => CLP_Window::now()->format('Y-m-d H:i:s'),
            'action' => $action,
            'ticket' => substr($ticket, 0, 64),
            'status' => $status,
            'reason' => substr($reason, 0, 64),
            'detail' => substr($detail, 0, 512),
        ));
    }

    /**
     * Journal paginé d'un appel.
     */
    public static function recent_logs(string $theme = '', int $page = 1, int $per_page = 50): array
    {
        global $wpdb;
        $page = max(1, $page);
        $per_page = max(1, min(500, $per_page));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM ' . self::logs_table() . ' WHERE theme = %s ORDER BY id DESC LIMIT %d OFFSET %d',
                self::theme($theme),
                $per_page,
                ($page - 1) * $per_page
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : array();
    }

    /**
     * Toutes les entrées du journal d'un appel, ordre chronologique (export CSV).
     */
    public static function all_logs(string $theme = ''): array
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM ' . self::logs_table() . ' WHERE theme = %s ORDER BY id ASC',
                self::theme($theme)
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : array();
    }

    public static function count_logs(string $theme = ''): int
    {
        global $wpdb;
        $n = $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::logs_table() . ' WHERE theme = %s',
            self::theme($theme)
        ));
        return is_numeric($n) ? (int) $n : 0;
    }

    public static function recent_tickets(string $theme = '', int $limit = 200): array
    {
        global $wpdb;
        $limit = max(1, min(1000, $limit));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM ' . self::tickets_table() . ' WHERE theme = %s ORDER BY updated_at DESC LIMIT %d',
                self::theme($theme),
                $limit
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : array();
    }

    /**
     * Tous les tickets d'un appel (export CSV).
     */
    public static function all_tickets(string $theme = ''): array
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM ' . self::tickets_table() . ' WHERE theme = %s ORDER BY updated_at DESC',
                self::theme($theme)
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : array();
    }

    /**
     * Suppression RGPD des données d'un seul appel (tickets + journal).
     */
    public static function purge_theme(string $theme): void
    {
        global $wpdb;
        $wpdb->delete(self::tickets_table(), array('theme' => $theme), array('%s'));
        $wpdb->delete(self::logs_table(), array('theme' => $theme), array('%s'));
    }
}
