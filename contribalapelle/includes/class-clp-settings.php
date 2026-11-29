<?php
if (!defined('ABSPATH')) {
    exit;
}

class CLP_Settings
{
    const OPTION_KEY = 'clp_calls'; // option : array( <theme> => array(réglages de l'appel) )
    const LEGACY_OPTION_KEY = 'clp_settings'; // ancien stockage mono-appel (migration auto)
    const GLOBAL_OPTION_KEY = 'clp_global'; // option : config COMMUNE à tous les appels (Dropbox)
    const SETTINGS_GROUP = 'clp_settings_group';
    const SETTINGS_PAGE = 'contribalapelle';

    /** @var string|null Thème de l'appel courant dans la requête */
    private static $current_theme = null;

    const DROPBOX_KEYS = array('dropbox_token', 'dropbox_client_id', 'dropbox_client_secret', 'dropbox_refresh_token');

    /**
     * Config Dropbox COMMUNE à tous les appels (option clp_global).
     */
    public static function global_settings(): array
    {
        $saved = get_option(self::GLOBAL_OPTION_KEY, array());
        if (!is_array($saved)) {
            $saved = array();
        }
        $defaults = self::defaults();
        $out = array();
        foreach (self::DROPBOX_KEYS as $k) {
            $out[$k] = isset($saved[$k]) ? (string) $saved[$k] : (string) $defaults[$k];
        }
        return $out;
    }

    public static function sanitize_global($input): array
    {
        $clean = self::global_settings();
        if (!is_array($input)) {
            return $clean;
        }
        foreach (self::DROPBOX_KEYS as $k) {
            if (array_key_exists($k, $input)) {
                $clean[$k] = sanitize_text_field((string) $input[$k]);
            }
        }
        return $clean;
    }

    public static function update_global(array $values): void
    {
        update_option(self::GLOBAL_OPTION_KEY, self::sanitize_global($values));
    }

    public static function init(): void
    {
        add_action('admin_menu', array(__CLASS__, 'add_menu'));
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        add_action('wp_ajax_clp_admin_test_ha', array(__CLASS__, 'test_helloasso'));
        add_action('wp_ajax_clp_admin_test_dropbox', array(__CLASS__, 'test_dropbox'));
        add_action('wp_ajax_clp_admin_regen_codes', array(__CLASS__, 'regen_codes'));
        add_action('admin_post_clp_admin_dropbox_exchange', array(__CLASS__, 'dropbox_exchange'));
        add_action('admin_post_clp_admin_new_call', array(__CLASS__, 'new_call'));
        add_action('admin_post_clp_admin_delete_call', array(__CLASS__, 'delete_call'));
        self::migrate();
    }

    /**
     * Migration : l'ancien réglage mono-appel (clp_settings) devient un appel
     * dont le thème est le « nom de l'appel » nettoyé.
     */
    public static function migrate(): void
    {
        $calls = get_option(self::OPTION_KEY, null);
        $legacy = get_option(self::LEGACY_OPTION_KEY, array());
        if (!is_array($calls) || $calls === array()) {
            if (is_array($legacy) && $legacy !== array()) {
                $theme = self::sanitize_code((string) ($legacy['appel_name'] ?? ''));
                if ($theme === '') {
                    $theme = 'appel';
                }
                $legacy['theme'] = $theme;
                $legacy['appel_name'] = $theme;
                $calls = array($theme => $legacy);
                update_option(self::OPTION_KEY, $calls);
            }
        }
        // Config Dropbox commune (clp_global) : reprise de la première source qui en a une
        // (un appel, puis l'ancien réglage mono-appel), tant que clp_global est vide.
        $global = get_option(self::GLOBAL_OPTION_KEY, array());
        $has_global = false;
        if (is_array($global)) {
            foreach (self::DROPBOX_KEYS as $k) {
                if (!empty($global[$k])) { $has_global = true; break; }
            }
        }
        if (!$has_global) {
            $candidates = array();
            if (is_array($calls)) {
                foreach ($calls as $c) {
                    if (is_array($c)) {
                        $candidates[] = $c;
                    }
                }
            }
            if (is_array($legacy)) {
                $candidates[] = $legacy;
            }
            foreach ($candidates as $c) {
                $has = false;
                foreach (self::DROPBOX_KEYS as $k) {
                    if (!empty($c[$k])) { $has = true; break; }
                }
                if ($has) {
                    $g = array();
                    foreach (self::DROPBOX_KEYS as $k) {
                        $g[$k] = isset($c[$k]) ? (string) $c[$k] : '';
                    }
                    update_option(self::GLOBAL_OPTION_KEY, $g);
                    break;
                }
            }
        }
        // Une fois les appels en place, l'ancien réglage mono-appel n'est plus utile.
        if (is_array($calls) && $calls !== array() && get_option(self::LEGACY_OPTION_KEY) !== false) {
            delete_option(self::LEGACY_OPTION_KEY);
        }
    }

    public static function sanitize_code(string $code): string
    {
        $code = strtolower(trim($code));
        $code = preg_replace('/[^a-z0-9_-]+/', '-', $code);
        $code = is_string($code) ? trim($code, '-') : '';
        return substr($code, 0, 64);
    }

    public static function calls_raw(): array
    {
        $saved = get_option(self::OPTION_KEY, array());
        return is_array($saved) ? $saved : array();
    }

    /**
     * Tous les appels déclarés, chacun complété par les valeurs par défaut.
     * @return array<string, array>
     */
    public static function calls(): array
    {
        $out = array();
        foreach (self::calls_raw() as $theme => $call) {
            $theme = self::sanitize_code((string) $theme);
            if ($theme === '' || !is_array($call)) {
                continue;
            }
            $call['theme'] = $theme;
            $out[$theme] = array_merge(self::defaults(), $call);
        }
        return $out;
    }

    public static function theme_exists(string $theme): bool
    {
        $theme = self::sanitize_code($theme);
        return $theme !== '' && isset(self::calls()[$theme]);
    }

    public static function set_current(string $theme): void
    {
        $theme = self::sanitize_code($theme);
        if ($theme !== '') {
            self::$current_theme = $theme;
        }
    }

    public static function current_theme(): string
    {
        if (self::$current_theme !== null && self::$current_theme !== '') {
            return self::$current_theme;
        }
        $calls = self::calls();
        return $calls !== array() ? (string) array_key_first($calls) : '';
    }

    public static function update_call(string $theme, array $values): void
    {
        $theme = self::sanitize_code($theme);
        if ($theme === '') {
            return;
        }
        $calls = self::calls_raw();
        $values['theme'] = $theme;
        $calls[$theme] = $values;
        update_option(self::OPTION_KEY, $calls);
    }

    /**
     * Remplace {theme} et {appel} dans un texte affichable ou un e-mail.
     * {theme} = « Nom de l'appel affiché » (repli sur le code du thème si vide).
     */
    public static function apply_placeholders(string $text, ?string $theme = null): string
    {
        $theme = $theme !== null && $theme !== '' ? $theme : self::current_theme();
        $label = self::appel_label();
        if (trim($label) === '') {
            $label = $theme;
        }
        return str_replace(
            array('{theme}', '{appel}'),
            array($label, $label),
            $text
        );
    }

    public static function dropbox_exchange(): void
    {
        check_admin_referer('clp_admin_dropbox_exchange');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $base = admin_url('options-general.php?page=contribalapelle');
        $code = isset($_POST['oauth_code']) ? sanitize_text_field(wp_unslash($_POST['oauth_code'])) : '';
        $g = self::global_settings();
        $client_id = !empty($g['dropbox_client_id']) ? (string) $g['dropbox_client_id']
            : (isset($_POST['client_id']) ? sanitize_text_field(wp_unslash($_POST['client_id'])) : '');
        $client_secret = !empty($g['dropbox_client_secret']) ? (string) $g['dropbox_client_secret']
            : (isset($_POST['client_secret']) ? sanitize_text_field(wp_unslash($_POST['client_secret'])) : '');
        if ($code === '' || $client_id === '' || $client_secret === '') {
            wp_safe_redirect($base . '&clp_msg=' . rawurlencode('Code OAuth, App key ou App secret manquant : remplissez la section « Dropbox (commun à tous les appels) » puis collez le code reçu.'));
            exit;
        }
        $redirect_uri = home_url('/');
        $token_url = 'https://api.dropbox' . 'api.com/oauth2/token';
        $response = wp_remote_post($token_url, array(
            'timeout' => 20,
            'body' => array(
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => $client_id,
                'client_secret' => $client_secret,
                'redirect_uri' => $redirect_uri,
            ),
        ));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            $err = is_wp_error($response) ? $response->get_error_message() : wp_remote_retrieve_body($response);
            wp_safe_redirect($base . '&clp_msg=' . rawurlencode('Échec de l\'échange OAuth : ' . $err));
            exit;
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['refresh_token'])) {
            wp_safe_redirect($base . '&clp_msg=' . rawurlencode("Réponse sans refresh_token : vérifiez que l'URL d'autorisation contenait token_access_type=offline, et que le code n'a pas déjà été utilisé."));
            exit;
        }
        $g['dropbox_client_id'] = $client_id;
        $g['dropbox_client_secret'] = $client_secret;
        $g['dropbox_refresh_token'] = (string) $body['refresh_token'];
        $g['dropbox_token'] = '';
        self::update_global($g);
        if (!empty($body['access_token'])) {
            set_transient('clp_dropbox_at_' . md5($client_id), (string) $body['access_token'], 14000);
        }
        wp_safe_redirect($base . '&clp_msg=' . rawurlencode('Refresh token enregistré (commun à tous les appels) : les dépôts Dropbox sont permanents (renouvellement automatique).'));
        exit;
    }

    public static function new_call(): void
    {
        check_admin_referer('clp_admin_new_call');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $base = admin_url('options-general.php?page=' . self::SETTINGS_PAGE);
        $code = isset($_POST['new_theme']) ? self::sanitize_code(sanitize_text_field(wp_unslash($_POST['new_theme']))) : '';
        $label = isset($_POST['new_label']) ? sanitize_text_field(wp_unslash($_POST['new_label'])) : '';
        if ($code === '') {
            wp_safe_redirect($base . '&clp_msg=' . rawurlencode('Indiquez un code de thème (lettres, chiffres, tirets, ex. « purple »).'));
            exit;
        }
        if (self::theme_exists($code)) {
            wp_safe_redirect($base . '&clp_msg=' . rawurlencode("Un appel « {$code} » existe déjà : choisissez un autre code."));
            exit;
        }
        // Le nouvel appel reprend les identifiants du premier appel (Dropbox, API HelloAsso) : à ajuster ensuite.
        $calls = self::calls();
        $template = $calls !== array() ? reset($calls) : self::defaults();
        $call = array_merge(self::defaults(), is_array($template) ? $template : array());
        $call['theme'] = $code;
        $call['appel_name'] = $code;
        $call['appel_label'] = $label !== '' ? $label : $code;
        $call['window_open'] = '';
        $call['window_close'] = '';
        $call['helloasso_form_slug'] = '';
        $call['test_ids'] = '';
        foreach (self::DROPBOX_KEYS as $k) {
            $call[$k] = '';
        }
        $raw = self::calls_raw();
        $raw[$code] = $call;
        update_option(self::OPTION_KEY, $raw);
        wp_safe_redirect($base . '&theme=' . rawurlencode($code) . '&clp_msg=' . rawurlencode("Appel « {$code} » créé : réglez sa fenêtre, sa billetterie HelloAsso et ses textes."));
        exit;
    }

    public static function delete_call(): void
    {
        check_admin_referer('clp_admin_delete_call');
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $base = admin_url('options-general.php?page=' . self::SETTINGS_PAGE);
        $theme = isset($_POST['theme']) ? self::sanitize_code(sanitize_text_field(wp_unslash($_POST['theme']))) : '';
        if ($theme !== '' && self::theme_exists($theme)) {
            $raw = self::calls_raw();
            unset($raw[$theme]);
            update_option(self::OPTION_KEY, $raw);
            CLP_DB::purge_theme($theme);
            CLP_DB::log('admin', '', 'success', 'suppression-appel', 'appel « ' . $theme . ' » et ses données supprimés', $theme);
        }
        wp_safe_redirect($base);
        exit;
    }

    public static function test_dropbox(): void
    {
        check_ajax_referer('clp_admin_test_dropbox', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json(array('success' => false, 'message' => 'Accès refusé.'), 403);
        }
        wp_send_json(CLP_Dropbox::test_connection());
    }

    public static function regen_codes(): void
    {
        check_ajax_referer('clp_admin_regen_codes', 'nonce');
        self::set_current(isset($_POST['theme']) ? sanitize_text_field(wp_unslash($_POST['theme'])) : '');
        if (!current_user_can('manage_options')) {
            wp_send_json(array('success' => false, 'message' => 'Accès refusé.'), 403);
        }
        $codes = CLP_Codes::generate();
        wp_send_json(array(
            'success' => true,
            'message' => sprintf('%d codes humains générés (ex. : %s).', count($codes), implode(', ', array_slice($codes, 0, 8))),
        ));
    }

    public static function test_helloasso(): void
    {
        check_ajax_referer('clp_admin_test_ha', 'nonce');
        self::set_current(isset($_POST['theme']) ? sanitize_text_field(wp_unslash($_POST['theme'])) : '');
        if (!current_user_can('manage_options')) {
            wp_send_json(array('success' => false, 'message' => 'Accès refusé.'), 403);
        }
        $result = CLP_HelloAsso::count_authorized_orders();
        if (!$result['ok']) {
            $message = 'Échec de la connexion : ' . self::ha_reason_message($result['reason']);
            if ($result['reason'] === 'configuration-incomplete' && !empty($result['missing'])) {
                $message = 'Configuration incomplète — champs vides : ' . implode(', ', $result['missing'])
                    . '. Saisissez-les ci-dessus puis cliquez sur « Enregistrer les modifications » en bas de page avant de tester.';
            }
            wp_send_json(array('success' => false, 'message' => $message));
        }
        $s = self::get();
        $states_txt = array();
        foreach ((array) ($result['states'] ?? array()) as $state => $n) {
            $states_txt[] = $state . '=' . (int) $n;
        }
        $message = sprintf(
            'Billetterie « %s / %s / %s » : %d commande(s) au total [%s], dont %d payée(s) (Authorized). Seules les commandes payées valident un dépôt.',
            $s['helloasso_org_slug'],
            $s['helloasso_form_type'],
            $s['helloasso_form_slug'],
            isset($result['total']) ? (int) $result['total'] : 0,
            implode(', ', $states_txt) !== '' ? implode(', ', $states_txt) : 'aucune',
            $result['count']
        );
        if ((int) $result['count'] === 0) {
            $forms = CLP_HelloAsso::list_forms($s['helloasso_form_type']);
            if ($forms !== array()) {
                $lines = array();
                foreach ($forms as $form) {
                    $lines[] = '« ' . $form['title'] . ' » [' . $form['state'] . ']';
                }
                $message .= ' Billetteries de type ' . $s['helloasso_form_type'] . ' de l\'organisation (le slug se lit dans l\'URL publique de chaque billetterie) : ' . implode(' | ', $lines);
            }
        }
        wp_send_json(array(
            'success' => true,
            'message' => $message,
        ));
    }

    private static function ha_reason_message(string $reason): string
    {
        $messages = array(
            'configuration-incomplete' => 'Client ID / Client Secret / slug d\'organisation / slug de billetterie incomplet.',
            'auth-failed' => 'authentification OAuth refusée (vérifiez Client ID / Client Secret).',
            'network-error' => 'réseau injoignable.',
        );
        if (strncmp($reason, 'api-error-', 10) === 0) {
            return 'l\'API renvoie ' . $reason . ' (vérifiez le slug d\'organisation, le type de formulaire et le slug de la billetterie).';
        }
        return isset($messages[$reason]) ? $messages[$reason] : $reason;
    }

    public static function defaults(): array
    {
        return array(
            'theme' => '',
            'appel_name' => 'appel',
            'appel_label' => '',
            'window_open' => '',
            'window_close' => '',
            'codes_count' => 5000,
            'show_progress' => '1',
            'cat_labels' => array(
                'fiction_500' => 'fiction_500',
                'fiction_250' => 'fiction_250',
                'haiku' => 'haiku',
                'poeme_long' => 'poeme_long',
                'poeme_court' => 'poeme_court',
                'image' => 'image',
            ),
            'label_fiction_500' => 'Fiction — 500 mots',
            'label_fiction_250' => 'Fiction — 250 mots',
            'label_haiku' => 'Haïku (5-7-5)',
            'label_poeme_long' => 'Poème long (40 à 100 lignes)',
            'label_poeme_court' => 'Poème court',
            'label_photographie' => 'Photographie',
            'label_illustration' => 'Illustration',
            'helloasso_api_url' => 'https://api.helloasso.com/v5',
            'helloasso_client_id' => '',
            'helloasso_client_secret' => '',
            'helloasso_org_slug' => '',
            'helloasso_form_type' => 'Event',
            'helloasso_form_slug' => '',
            'helloasso_ticket_field' => 'item_id',
            'allow_email' => '1',
            'test_ids' => '',
            'dropbox_token' => '',
            'dropbox_client_id' => '',
            'dropbox_client_secret' => '',
            'dropbox_refresh_token' => '',
            'max_file_mb' => 25,
            'email_enabled' => '1',
            'privacy_notice' => "En déposant une contribution, vous acceptez que votre identifiant HelloAsso (numéro de ticket ou adresse e-mail utilisée pour l'achat), le type de contribution, la date de dépôt et votre adresse e-mail soient traités par l'association éditrice de la revue Pourtant, pour l'organisation de l'appel à contributions (intérêt légitime). Ces données sont conservées jusqu'à la publication du numéro, puis supprimées. L'inscription via la billetterie HelloAsso relève de la politique de confidentialité de HelloAsso.",
            'label_depose' => 'Je dépose',
            'label_ferme' => 'Dépôt fermé : appel clos',
            'label_check' => 'Vérification dépôt',
            'label_verify_btn' => 'Vérifier mon inscription',
            'label_continuer' => 'Continuer',
            'label_valider' => 'Valider le dépôt',
            'label_envoyer' => 'Envoyer la vérification',
            'notice_ouvert' => "Dépôt ouvert jusqu'au {date}.",
            'notice_avant' => "Le dépôt n'est pas encore ouvert. Ouverture le {date} (heure de Paris).",
            'notice_clos' => "La période de dépôt est close depuis le {date} (heure de Paris).",
            'notice_rien' => "La période de dépôt n'est pas configurée pour le moment.",
            'msg_verify_ok' => 'Vous êtes bien inscrit à cet appel {appel}.',
            'msg_check_aucun' => 'Aucun dépôt trouvé pour cette adresse (billet non payé, ou aucun dépôt effectué avec cette adresse).',
            'preselect_color' => '',
            'preselect_empty' => '',
        );
    }

    public static function get(?string $theme = null): array
    {
        $calls = self::calls();
        if ($theme === null || $theme === '') {
            $theme = self::current_theme();
        }
        $theme = self::sanitize_code((string) $theme);
        if ($theme === '' || !isset($calls[$theme])) {
            $theme = $calls !== array() ? (string) array_key_first($calls) : '';
        }
        if ($theme !== '' && isset($calls[$theme])) {
            $call = $calls[$theme];
        } else {
            $call = self::defaults();
        }
        // La config Dropbox est commune à tous les appels : toujours prise dans clp_global.
        foreach (self::global_settings() as $k => $v) {
            $call[$k] = $v;
        }
        return $call;
    }

    /**
     * Texte affichable configurable : repli sur la valeur par défaut si vide.
     */
    public static function text(string $key): string
    {
        $defaults = self::defaults();
        if (!array_key_exists($key, $defaults)) {
            return '';
        }
        $s = self::get();
        $v = isset($s[$key]) ? trim((string) $s[$key]) : '';
        return $v !== '' ? $v : (string) $defaults[$key];
    }

    public static function subcategories(): array
    {
        return array(
            'fiction_500' => array('type' => 'texte', 'folder' => 'fiction_500'),
            'fiction_250' => array('type' => 'texte', 'folder' => 'fiction_250'),
            'haiku' => array('type' => 'texte', 'folder' => 'haiku'),
            'poeme_long' => array('type' => 'texte', 'folder' => 'poeme_long'),
            'poeme_court' => array('type' => 'texte', 'folder' => 'poeme_court'),
            'photographie' => array('type' => 'image', 'folder' => 'photographie'),
            'illustration' => array('type' => 'image', 'folder' => 'illustration'),
        );
    }

    public static function label_keys(): array
    {
        return array(
            'fiction_500' => 'label_fiction_500',
            'fiction_250' => 'label_fiction_250',
            'haiku' => 'label_haiku',
            'poeme_long' => 'label_poeme_long',
            'poeme_court' => 'label_poeme_court',
            'photographie' => 'label_photographie',
            'illustration' => 'label_illustration',
        );
    }

    public static function appel_label(): string
    {
        $s = self::get();
        return $s['appel_label'] !== '' ? (string) $s['appel_label'] : (string) $s['appel_name'];
    }

    public static function cat_label(string $key): string
    {
        $settings = self::get();
        if (isset($settings['cat_labels'][$key]) && $settings['cat_labels'][$key] !== '') {
            return (string) $settings['cat_labels'][$key];
        }
        return $key;
    }

    public static function subcategory_label(string $key): string
    {
        $settings = self::get();
        $map = self::label_keys();
        if (isset($map[$key]) && !empty($settings[$map[$key]])) {
            return (string) $settings[$map[$key]];
        }
        $defaults = self::defaults();
        return isset($map[$key]) ? (string) $defaults[$map[$key]] : $key;
    }

    public static function mimes(string $type): array
    {
        if ($type === 'image') {
            return array(
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'tif' => 'image/tiff',
                'tiff' => 'image/tiff',
            );
        }
        return array(
            'odt' => 'application/vnd.oasis.opendocument.text',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'pdf' => 'application/pdf',
        );
    }

    public static function allowed_extensions(string $type): array
    {
        return array_keys(self::mimes($type));
    }

    public static function dropbox_root(): string
    {
        $settings = self::get();
        $name = (string) ($settings['theme'] !== '' ? $settings['theme'] : $settings['appel_name']);
        $name = preg_replace('/[^A-Za-z0-9_-]/', '-', $name);
        if (!is_string($name) || trim($name, '-') === '') {
            $name = 'appel';
        }
        return '/Depots-' . trim($name, '-');
    }

    public static function add_menu(): void
    {
        add_options_page(
            'Contribalapelle',
            'Contribalapelle',
            'manage_options',
            self::SETTINGS_PAGE,
            array(__CLASS__, 'render_page')
        );
    }

    public static function register_settings(): void
    {
        register_setting(self::SETTINGS_GROUP, self::OPTION_KEY, array(
            'type' => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize'),
        ));
        register_setting(self::SETTINGS_GROUP, self::GLOBAL_OPTION_KEY, array(
            'type' => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize_global'),
        ));
    }

    public static function sanitize($input): array
    {
        $clean = self::calls_raw();
        if (!is_array($input)) {
            return $clean;
        }
        foreach ($input as $theme => $values) {
            $theme = self::sanitize_code((string) $theme);
            if ($theme === '' || !is_array($values)) {
                continue;
            }
            $existing = isset($clean[$theme]) && is_array($clean[$theme]) ? $clean[$theme] : array();
            $call = self::sanitize_call($values, $existing);
            $call['theme'] = $theme;
            $clean[$theme] = $call;
        }
        return $clean;
    }

    public static function sanitize_call(array $input, array $existing = array()): array
    {
        $clean = array_merge(self::defaults(), $existing);
        $text_keys = array(
            'appel_name', 'appel_label', 'label_fiction_500', 'label_fiction_250', 'label_haiku',
            'label_poeme_long', 'label_poeme_court', 'label_photographie', 'label_illustration',
            'helloasso_api_url', 'helloasso_client_id', 'helloasso_client_secret',
            'helloasso_org_slug', 'helloasso_form_type', 'helloasso_form_slug',
            'helloasso_ticket_field',
            'label_depose', 'label_ferme', 'label_check', 'label_verify_btn', 'label_continuer', 'label_valider', 'label_envoyer',
            'notice_ouvert', 'notice_avant', 'notice_clos', 'notice_rien', 'msg_verify_ok', 'msg_check_aucun', 'preselect_empty',
        );
        foreach ($text_keys as $key) {
            if (array_key_exists($key, $input)) {
                $clean[$key] = sanitize_text_field((string) $input[$key]);
            }
        }
        foreach (array('window_open', 'window_close') as $key) {
            if (array_key_exists($key, $input)) {
                $date = CLP_Window::parse_date((string) $input[$key]);
                $clean[$key] = $date !== null ? $date->format('Y-m-d H:i') : '';
            }
        }
        if (array_key_exists('max_file_mb', $input)) {
            $clean['max_file_mb'] = min(500, max(1, (int) $input['max_file_mb']));
        }
        if (array_key_exists('codes_count', $input)) {
            $clean['codes_count'] = min(50000, max(10, (int) $input['codes_count']));
        }
        $clean['email_enabled'] = !empty($input['email_enabled']) ? '1' : '';
        $clean['allow_email'] = !empty($input['allow_email']) ? '1' : '';
        $clean['show_progress'] = !empty($input['show_progress']) ? '1' : '';
        if (isset($input['cat_labels']) && is_array($input['cat_labels'])) {
            foreach (self::subcategories() as $key => $def) {
                $clean['cat_labels'][$key] = isset($input['cat_labels'][$key]) && is_string($input['cat_labels'][$key])
                    ? sanitize_text_field($input['cat_labels'][$key])
                    : $key;
            }
        }
        if (array_key_exists('privacy_notice', $input)) {
            $clean['privacy_notice'] = wp_kses_post((string) $input['privacy_notice']);
        }
        if (array_key_exists('test_ids', $input) && is_string($input['test_ids'])) {
            $clean['test_ids'] = sanitize_textarea_field($input['test_ids']);
        }
        if (array_key_exists('preselect_color', $input)) {
            $c = strtolower(sanitize_text_field((string) $input['preselect_color']));
            $clean['preselect_color'] = (preg_match('/^#[0-9a-f]{6}$/', $c) === 1 && $c !== '#000000') ? $c : '';
        }
        if (!in_array($clean['helloasso_ticket_field'], array('item_id', 'order_id', 'custom_field'), true)) {
            $clean['helloasso_ticket_field'] = 'item_id';
        }
        if (!in_array($clean['helloasso_form_type'], array('Event', 'Donation', 'Membership', 'PaymentForm', 'Shop', 'CrowdFunding', 'Checkout'), true)) {
            $clean['helloasso_form_type'] = 'Event';
        }
        // La config Dropbox n'est pas stockée par appel (voir clp_global).
        foreach (self::DROPBOX_KEYS as $k) {
            unset($clean[$k]);
        }
        return $clean;
    }

    public static function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $theme = isset($_GET['theme']) ? self::sanitize_code(sanitize_text_field(wp_unslash($_GET['theme']))) : '';
        if ($theme !== '' && self::theme_exists($theme)) {
            self::set_current($theme);
            self::render_edit($theme);
            return;
        }
        self::render_list();
    }

    /**
     * Liste des appels à contributions + création d'un nouvel appel.
     */
    public static function render_list(): void
    {
        $calls = self::calls();
        $g = self::global_settings();
        $base = admin_url('options-general.php?page=' . self::SETTINGS_PAGE);
        ?>
        <div class="wrap">
            <h1>Contribalapelle — Appels à contributions <span class="clp-version">v<?php echo esc_html(CLP_VERSION); ?></span></h1>
            <?php if (isset($_GET['clp_msg'])) : ?>
                <div class="notice notice-info"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['clp_msg']))); ?></p></div>
            <?php endif; ?>
            <p>Plusieurs appels peuvent être ouverts en même temps. Chaque appel a un <strong>code (thème)</strong> :
            son dossier Dropbox <code>Depots-&lt;theme&gt;/</code>, son propre journal des opérations, et ses 3 microcodes
            paramétrés par le thème :</p>
            <pre>[contribalapelle theme="purple"]
[clp_verification_depot theme="purple"]
[clp_preselection theme="purple"]</pre>
            <p>Dans tous les textes affichés et les e-mails, la variable <code>{theme}</code> (alias <code>{appel}</code>) est remplacée par le <strong>nom affiché de l'appel</strong>.</p>

            <h2>Appels existants</h2>
            <table class="widefat striped">
                <thead>
                    <tr><th>Code (thème)</th><th>Nom affiché</th><th>Fenêtre de dépôt</th><th>Dépôts</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($calls as $theme => $call) : ?>
                    <?php
                    $w = CLP_Window::status_for($theme);
                    $wlabel = array(
                        'open' => 'ouverte jusqu\'au ' . CLP_Window::format_label($w['close']),
                        'before' => 'ouvre le ' . CLP_Window::format_label($w['open']),
                        'closed' => 'close depuis le ' . CLP_Window::format_label($w['close']),
                        'unconfigured' => 'non configurée',
                    );
                    ?>
                    <tr>
                        <td><code><?php echo esc_html($theme); ?></code></td>
                        <td><?php echo esc_html((string) $call['appel_label']); ?></td>
                        <td><?php echo esc_html($wlabel[$w['status']] ?? $w['status']); ?></td>
                        <td><?php echo esc_html((string) CLP_DB::count_deposits($theme)); ?></td>
                        <td>
                            <a class="button" href="<?php echo esc_url($base . '&theme=' . rawurlencode($theme)); ?>">Modifier</a>
                            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=contribalapelle-suivi&theme=' . rawurlencode($theme))); ?>">Suivi</a>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;" onsubmit="return confirm('Supprimer l\'appel « <?php echo esc_js($theme); ?> » ET toutes ses données (tickets + journal) ?');">
                                <input type="hidden" name="action" value="clp_admin_delete_call">
                                <input type="hidden" name="theme" value="<?php echo esc_attr($theme); ?>">
                                <?php wp_nonce_field('clp_admin_delete_call'); ?>
                                <button type="submit" class="button button-link-delete">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($calls === array()) : ?>
                    <tr><td colspan="5">Aucun appel pour le moment.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>

            <h2>Créer un nouvel appel</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="clp_admin_new_call">
                <?php wp_nonce_field('clp_admin_new_call'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="clp-new-theme">Code de l'appel (thème)</label></th>
                        <td>
                            <input type="text" class="regular-text" id="clp-new-theme" name="new_theme" placeholder="ex. : vert" required>
                            <p class="description">Minuscules, chiffres, tirets (ex. <code>purple</code>, <code>appel-14</code>). Sert pour le dossier Dropbox <code>Depots-&lt;code&gt;/</code>, les shortcodes <code>theme="..."</code> (la variable <code>{theme}</code> affiche, elle, le nom affiché de l'appel). <strong>Non modifiable ensuite</strong> (supprimer puis recréer l'appel).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-new-label">Nom affiché (facultatif)</label></th>
                        <td>
                            <input type="text" class="regular-text" id="clp-new-label" name="new_label" placeholder="ex. : Vert — Pourtant couleur n°14">
                            <p class="description">Utilisé dans les messages et e-mails (variable <code>{appel}</code>). Par défaut : le code.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Créer cet appel', 'primary', 'submit', false); ?>
            </form>
            <p class="description">Le nouvel appel reprend les identifiants API HelloAsso du premier appel existant (la configuration Dropbox est commune à tous les appels, voir ci-dessous) : réglez ensuite sa fenêtre, sa billetterie et ses textes dans sa page de réglages.</p>

            <h2>Dropbox (commun à tous les appels)</h2>
            <p class="description">Cette configuration est partagée par tous les appels : chaque appel dépose dans son propre dossier <code>Depots-&lt;theme&gt;/</code> de cette même Dropbox (app « Contribalapelle », accès App folder ou Full Dropbox).</p>
            <form method="post" action="options.php">
                <?php settings_fields(self::SETTINGS_GROUP); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="clp-global-token">Access Token Dropbox (recommandé : laisser vide si refresh token rempli)</label></th>
                        <td>
                            <input type="password" class="regular-text" id="clp-global-token" name="clp_global[dropbox_token]" value="<?php echo esc_attr($g['dropbox_token']); ?>">
                            <p class="description">Token généré (court, ~4 h). Préférable : remplir plutôt les 3 champs ci-dessous (App key / App secret / Refresh token) pour un renouvellement automatique permanent — plus de blocage.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-global-cid">App Key Dropbox (client ID)</label></th>
                        <td>
                            <input type="text" class="regular-text" id="clp-global-cid" name="clp_global[dropbox_client_id]" value="<?php echo esc_attr($g['dropbox_client_id']); ?>">
                            <p class="description">App Console → ton app → Settings → « App key ».</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-global-csecret">App Secret Dropbox (client secret)</label></th>
                        <td>
                            <input type="password" class="regular-text" id="clp-global-csecret" name="clp_global[dropbox_client_secret]" value="<?php echo esc_attr($g['dropbox_client_secret']); ?>">
                            <p class="description">App Console → ton app → Settings → « App secret ».</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-global-rtoken">Refresh Token Dropbox</label></th>
                        <td>
                            <input type="password" class="regular-text" id="clp-global-rtoken" name="clp_global[dropbox_refresh_token]" value="<?php echo esc_attr($g['dropbox_refresh_token']); ?>">
                            <p class="description">Obtenu automatiquement via le formulaire « Échanger un code OAuth » ci-dessous (recommandé), ou manuellement via le flux OAuth offline — voir docs/parametrage.md §4.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <p>
                <button type="button" class="button" id="clp-test-dropbox">Tester la connexion Dropbox</button>
                <span id="clp-test-dropbox-result" style="margin-left:0.5em;"></span>
            </p>
            <p class="description">Le test lit la configuration <strong>enregistrée</strong> ci-dessus : cliquez d'abord sur « Enregistrer les modifications » de cette section Dropbox. Appel testé : <code>users/get_current_account</code> (aucun fichier envoyé).</p>
            <script>
            (function () {
                var btn = document.getElementById('clp-test-dropbox');
                var out = document.getElementById('clp-test-dropbox-result');
                if (!btn) { return; }
                btn.addEventListener('click', function () {
                    out.textContent = 'Test en cours…';
                    var fd = new FormData();
                    fd.append('action', 'clp_admin_test_dropbox');
                    fd.append('nonce', <?php echo wp_json_encode(wp_create_nonce('clp_admin_test_dropbox')); ?>);
                    fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (data) { out.textContent = data.message || 'Erreur inconnue.'; })
                        .catch(function () { out.textContent = 'Erreur réseau.'; });
                });
            })();
            </script>

            <h2>Échanger un code OAuth Dropbox (usage unique)</h2>
            <?php if (!empty($g['dropbox_client_id'])) : ?>
                <?php $clp_auth_url = 'https://www.dropbox.com/oauth2/authorize?client_id=' . rawurlencode($g['dropbox_client_id']) . '&response_type=code&token_access_type=offline&redirect_uri=' . rawurlencode(home_url('/')); ?>
                <p class="description">1) Vérifiez dans l'App Console que l'URL de redirection <code><?php echo esc_html(home_url('/')); ?></code> est bien enregistrée (Settings → OAuth 2 → Redirect URIs), et que les permissions incluent <code>files.content.write</code>, <code>files.content.read</code>, <code>files.metadata.write</code>, <code>account_info.read</code>.<br>
                2) Ouvrez cette URL dans votre navigateur (compte Dropbox propriétaire de l'app) et cliquez « Autoriser » :<br>
                <code style="word-break:break-all;"><?php echo esc_html($clp_auth_url); ?></code><br>
                3) Dropbox redirige vers <code><?php echo esc_html(home_url('/')); ?>?code=XXXX…</code> : copiez ce <code>code</code> et collez-le ci-dessous.</p>
            <?php else : ?>
                <p class="description">Renseignez d'abord l'« App Key Dropbox » dans la section ci-dessus et enregistrez : l'URL d'autorisation pré-remplie apparaîtra ici.</p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="clp_admin_dropbox_exchange">
                <?php wp_nonce_field('clp_admin_dropbox_exchange'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="clp-oauth-code">Code OAuth reçu après autorisation (<code>?code=…</code>)</label></th>
                        <td>
                            <input type="text" class="regular-text" id="clp-oauth-code" name="oauth_code" placeholder="code reçu après autorisation (?code=…)">
                            <?php submit_button('Échanger contre le refresh token', 'secondary', 'submit', false); ?>
                            <p class="description">Ouvrez l'URL d'autorisation Dropbox (App key renseignée ci-dessus, <code>token_access_type=offline</code>, redirect URI = <code><?php echo esc_html(home_url('/')); ?></code> — à enregistrer telle quelle dans l'app), autorisez, puis collez ici le <code>code</code> de l'URL de redirection. Le plugin enregistre automatiquement App key, App secret et le refresh token dans la section Dropbox ci-dessus (commun à tous les appels). Voir docs/parametrage.md §4.</p>
                        </td>
                    </tr>
                </table>
            </form>
        </div>
        <?php
    }

    /**
     * Édition des réglages d'un appel.
     */
    public static function render_edit(string $theme): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }
        $s = self::get($theme);
        $o = self::OPTION_KEY; // 'clp_calls' : les champs sont nommés clp_calls[<theme>][...]
        ?>
        <div class="wrap">
            <h1>Contribalapelle — Appel « <code><?php echo esc_html($theme); ?></code> » <span class="clp-version">v<?php echo esc_html(CLP_VERSION); ?></span>
                <a class="button" href="<?php echo esc_url(admin_url('options-general.php?page=' . self::SETTINGS_PAGE)); ?>">&larr; Tous les appels</a></h1>
            <?php if (isset($_GET['clp_msg'])) : ?>
                <div class="notice notice-info"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['clp_msg']))); ?></p></div>
            <?php endif; ?>
            <form method="post" action="options.php">
                <?php settings_fields(self::SETTINGS_GROUP); ?>

                <h2>Appel et fenêtre de dépôt</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">Code de l'appel (thème)</th>
                        <td>
                            <code><?php echo esc_html($theme); ?></code>
                            <input type="hidden" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][<?php echo esc_attr($theme); ?>][appel_name]" value="<?php echo esc_attr($theme); ?>">
                            <p class="description">Dossier Dropbox créé pour cet appel : <code>Depots-<?php echo esc_html($theme); ?>/</code> (un sous-dossier par catégorie). Microcodes : <code>[contribalapelle theme="<?php echo esc_attr($theme); ?>"]</code>, <code>[clp_verification_depot theme="<?php echo esc_attr($theme); ?>"]</code>, <code>[clp_preselection theme="<?php echo esc_attr($theme); ?>"]</code>. Variable <code>{theme}</code> = « Nom de l'appel affiché » dans les textes et e-mails. Non modifiable (supprimer/recréer l'appel pour changer de code).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-appel-label">Nom de l'appel affiché</label></th>
                        <td>
                            <input type="text" class="regular-text" id="clp-appel-label" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][appel_label]" value="<?php echo esc_attr($s['appel_label']); ?>">
                            <p class="description">Utilisé dans les e-mails et messages affichés (défaut : le nom de l'appel ci-dessus). Ex. : « Purple — Pourtant couleur n°13 ».</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-open">Ouverture du dépôt</label></th>
                        <td><input type="text" class="regular-text" id="clp-open" placeholder="JJ/MM/AAAA HH:MM" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][window_open]" value="<?php echo esc_attr($s['window_open']); ?>">
                            <p class="description">Fuseau horaire de référence : Europe/Paris.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-close">Clôture du dépôt</label></th>
                        <td><input type="text" class="regular-text" id="clp-close" placeholder="JJ/MM/AAAA HH:MM" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][window_close]" value="<?php echo esc_attr($s['window_close']); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row">Barre de progression</th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][show_progress]" value="1" <?php checked($s['show_progress'], '1'); ?>> Afficher la barre de progression des dépôts sur la page (nombre de dépôts / nombre de billets dans la billetterie HelloAsso)</label></td>
                    </tr>
                </table>

                <h2>Catégories affichées (liste des présélections)</h2>
                <table class="form-table">
                    <?php foreach (self::subcategories() as $key => $def) : ?>
                    <tr>
                        <th scope="row"><label for="clp-cat-<?php echo esc_attr($key); ?>"><?php echo esc_html($key); ?></label></th>
                        <td><input type="text" class="regular-text" id="clp-cat-<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][cat_labels][<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($s['cat_labels'][$key] ?? $key); ?>">
                            <p class="description">Affichée dans le microcode <code>[clp_preselection]</code> à la place du code de sous-catégorie.</p>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>

                <h2>Liste des présélectionnées — [clp_preselection]</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="clp-preselect-color">Couleur du texte de la liste</label></th>
                        <td>
                            <input type="color" id="clp-preselect-color" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][preselect_color]" value="<?php echo esc_attr($s['preselect_color'] !== '' ? $s['preselect_color'] : '#000000'); ?>">
                            <p class="description">Couleur appliquée au texte de la liste <code>[clp_preselection]</code> (et au texte affiché quand la liste est vide). <strong>Noir (#000000) = hériter de la couleur du thème du site.</strong></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-preselect-empty">Texte quand aucune présélection</label></th>
                        <td>
                            <input type="text" class="regular-text" id="clp-preselect-empty" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][preselect_empty]" value="<?php echo esc_attr($s['preselect_empty']); ?>">
                            <p class="description">Affiché à la place de la liste quand aucune contribution n'est encore présélectionnée, <strong>avec la même couleur que la liste</strong>. <strong>Laisser vide pour ne rien afficher.</strong> Variables <code>{theme}</code>/<code>{appel}</code> possibles.</p>
                        </td>
                    </tr>
                </table>

                <h2>Libellés des sous-catégories</h2>
                <table class="form-table">
                    <?php foreach (self::label_keys() as $key => $label_key) : ?>
                    <tr>
                        <th scope="row"><label for="clp-<?php echo esc_attr($key); ?>"><?php echo esc_html(ucfirst(str_replace('_', ' ', $key))); ?></label></th>
                        <td><input type="text" class="regular-text" id="clp-<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][<?php echo esc_attr($label_key); ?>]" value="<?php echo esc_attr($s[$label_key]); ?>"></td>
                    </tr>
                    <?php endforeach; ?>
                </table>

                <h2>Textes affichés (boutons et messages)</h2>
                <p class="description">Variables disponibles dans tous ces textes, <strong>y compris les intitulés de boutons</strong> : <code>{theme}</code> (nom affiché de l'appel), <code>{appel}</code> (idem), <code>{date}</code> (date de la fenêtre de dépôt).</p>
                <table class="form-table">
                    <?php
                    $clp_text_fields = array(
                        'label_depose' => 'Bouton principal quand le dépôt est ouvert',
                        'label_ferme' => "Bouton quand l'appel est clos (désactivé, grisé)",
                        'label_check' => 'Bouton « Vérification dépôt » (microcode [clp_verification_depot])',
                        'label_verify_btn' => 'Bouton « Vérifier mon inscription »',
                        'label_continuer' => 'Bouton « Continuer » (étape catégorie → fichier)',
                        'label_valider' => 'Bouton « Valider le dépôt »',
                        'label_envoyer' => 'Bouton « Envoyer la vérification »',
                        'notice_ouvert' => 'Message quand le dépôt est ouvert — {date} = date de clôture',
                        'notice_avant' => "Message avant l'ouverture — {date} = date d'ouverture",
                        'notice_clos' => 'Message après la clôture — {date} = date de clôture',
                        'notice_rien' => "Message si aucune fenêtre de dépôt n'est configurée",
                        'msg_verify_ok' => "Message après vérification réussie — {theme} ou {appel} = nom de l'appel affiché",
                        'msg_check_aucun' => "Message « Vérification dépôt » quand aucun dépôt n'est trouvé pour l'e-mail saisi",
                    );
                    foreach ($clp_text_fields as $key => $label) : ?>
                    <tr>
                        <th scope="row"><label for="clp-txt-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                        <td><input type="text" class="regular-text" id="clp-txt-<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($s[$key] ?? ''); ?>"></td>
                    </tr>
                    <?php endforeach; ?>
                </table>

                <h2>Codes humains d'anonymisation (nommage des fichiers)</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="clp-codes-count">Taille de la liste de codes</label></th>
                        <td>
                            <input type="number" min="10" max="50000" id="clp-codes-count" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][codes_count]" value="<?php echo esc_attr((string) $s['codes_count']); ?>">
                            <p class="description">Mots français de 6 lettres échantillonnés dans <code>assets/mots-francais.json</code> (déposé dans le plugin ; remplaçable par le <code>words.json</code> complet du dépôt an-array-of-french-words, ~44 600 mots de 6 lettres). Le tirage d'un code se fait de préférence <strong>sans doublon</strong> avec les codes déjà attribués. Nom des fichiers déposés : <code>date-numero_ticket-code_humain.ext</code>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Liste de codes</th>
                        <td>
                            <button type="button" class="button" id="clp-regen-codes">Régénérer la liste de codes</button>
                            <span id="clp-regen-result" style="margin-left:0.5em;"></span>
                            <p class="description">Actuellement <?php echo esc_html((string) count(CLP_Codes::list())); ?> code(s) en liste. Le test lit les réglages enregistrés : enregistrez d'abord avant de régénérer.</p>
                            <script>
                            (function () {
                                var btn = document.getElementById('clp-regen-codes');
                                var out = document.getElementById('clp-regen-result');
                                if (!btn) { return; }
                                btn.addEventListener('click', function () {
                                    out.textContent = 'Génération…';
                                    var fd = new FormData();
                                    fd.append('action', 'clp_admin_regen_codes');
                                    fd.append('theme', <?php echo wp_json_encode($theme); ?>);
                                    fd.append('nonce', <?php echo wp_json_encode(wp_create_nonce('clp_admin_regen_codes')); ?>);
                                    fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
                                        .then(function (r) { return r.json(); })
                                        .then(function (data) { out.textContent = data.message || 'Erreur inconnue.'; })
                                        .catch(function () { out.textContent = 'Erreur réseau.'; });
                                });
                            })();
                            </script>
                        </td>
                    </tr>
                </table>

                <h2>HelloAsso</h2>
                <table class="form-table">
                    <tr><th scope="row">URL de l'API</th><td><input type="text" class="regular-text" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][helloasso_api_url]" value="<?php echo esc_attr($s['helloasso_api_url']); ?>"></td></tr>
                    <tr><th scope="row">Client ID</th><td><input type="text" class="regular-text" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][helloasso_client_id]" value="<?php echo esc_attr($s['helloasso_client_id']); ?>"></td></tr>
                    <tr><th scope="row">Client Secret</th><td><input type="password" class="regular-text" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][helloasso_client_secret]" value="<?php echo esc_attr($s['helloasso_client_secret']); ?>"></td></tr>
                    <tr><th scope="row">Slug de l'organisation</th><td><input type="text" class="regular-text" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][helloasso_org_slug]" value="<?php echo esc_attr($s['helloasso_org_slug']); ?>"></td></tr>
                    <tr>
                        <th scope="row">Type de formulaire</th>
                        <td>
                            <select name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][helloasso_form_type]">
                                <?php foreach (array('Event', 'Donation', 'Membership', 'PaymentForm', 'Shop', 'CrowdFunding', 'Checkout') as $type) : ?>
                                    <option value="<?php echo esc_attr($type); ?>" <?php selected($s['helloasso_form_type'], $type); ?>><?php echo esc_html($type); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr><th scope="row">Slug de la billetterie (formulaire)</th><td><input type="text" class="regular-text" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][helloasso_form_slug]" value="<?php echo esc_attr($s['helloasso_form_slug']); ?>"></td></tr>
                    <tr>
                        <th scope="row">Champ de vérification du ticket</th>
                        <td>
                            <select name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][helloasso_ticket_field]">
                                <option value="item_id" <?php selected($s['helloasso_ticket_field'], 'item_id'); ?>>Numéro d'article acheté (ID item)</option>
                                <option value="order_id" <?php selected($s['helloasso_ticket_field'], 'order_id'); ?>>Numéro de commande</option>
                                <option value="custom_field" <?php selected($s['helloasso_ticket_field'], 'custom_field'); ?>>Champ personnalisé de la campagne</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Identification par e-mail</th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][allow_email]" value="1" <?php checked($s['allow_email'], '1'); ?>> Les déposants peuvent aussi s'identifier avec l'adresse e-mail utilisée pour l'achat du billet HelloAsso (en plus du numéro de ticket)</label></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-test-ids">Identifiants de test</label></th>
                        <td>
                            <textarea id="clp-test-ids" class="large-text" rows="3" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][test_ids]"><?php echo esc_textarea($s['test_ids']); ?></textarea>
                            <p class="description">Un n° de billet ou e-mail par ligne (ou séparés par virgule / point-virgule). Ces identifiants sont acceptés <strong>sans appeler l'API HelloAsso</strong> (commande fictive « TEST ») : pour retester le parcours de dépôt en recette. <strong>Laisser vide en production.</strong></p>
                        </td>
                    </tr>
                </table>
                <p>
                    <button type="button" class="button" id="clp-test-ha">Tester la connexion à la billetterie</button>
                    <span id="clp-test-ha-result" style="margin-left:0.5em;"></span>
                </p>
                <p class="description">Le test lit les réglages <strong>enregistrés</strong> : cliquez d'abord sur « Enregistrer les modifications » en bas de page.</p>
                <script>
                (function () {
                    var btn = document.getElementById('clp-test-ha');
                    var out = document.getElementById('clp-test-ha-result');
                    if (!btn) { return; }
                    btn.addEventListener('click', function () {
                        out.textContent = 'Test en cours…';
                        var fd = new FormData();
                        fd.append('action', 'clp_admin_test_ha');
                        fd.append('theme', <?php echo wp_json_encode($theme); ?>);
                        fd.append('nonce', <?php echo wp_json_encode(wp_create_nonce('clp_admin_test_ha')); ?>);
                        fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function (r) { return r.json(); })
                            .then(function (data) { out.textContent = data.message || 'Erreur inconnue.'; })
                            .catch(function () { out.textContent = 'Erreur réseau.'; });
                    });
                })();
                </script>

                <h2>Dropbox</h2>
                <p class="description">La configuration Dropbox (jetons, app OAuth) est <strong>commune à tous les appels</strong> : elle se règle sur la <a href="<?php echo esc_url(admin_url('options-general.php?page=' . self::SETTINGS_PAGE)); ?>">liste des appels</a>, section « Dropbox (commun à tous les appels) ». Chaque appel dépose dans son propre dossier <code>Depots-<?php echo esc_html($theme); ?>/</code> de cette même Dropbox.</p>

                <h2>Limites</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">Poids maximum par fichier (Mo)</th>
                        <td><input type="number" min="1" max="500" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][max_file_mb]" value="<?php echo esc_attr((string) $s['max_file_mb']); ?>"></td>
                    </tr>
                </table>

                <h2>Message de réussite et confidentialité</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">Envoi de l'e-mail de confirmation</th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][email_enabled]" value="1" <?php checked($s['email_enabled'], '1'); ?>> Envoyer un e-mail de confirmation après chaque dépôt réussi (repli à l'écran si l'e-mail est introuvable)</label></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="clp-privacy">Avis affiché sur le formulaire (RGPD)</label></th>
                        <td><textarea id="clp-privacy" class="large-text" rows="5" name="<?php echo esc_attr($o); ?>[<?php echo esc_attr($theme); ?>][privacy_notice]"><?php echo esc_textarea($s['privacy_notice']); ?></textarea></td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>

        </div>
        <?php
    }
}
