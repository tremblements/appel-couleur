<?php
if (!defined('ABSPATH')) {
    exit;
}

class CLP_Shortcode
{
    const SHORTCODE = 'contribalapelle';
    const SHORTCODE_CHECK = 'clp_verification_depot';
    const SHORTCODE_PRESELECT = 'clp_preselection';

    public static function register(): void
    {
        add_shortcode(self::SHORTCODE, array(__CLASS__, 'render'));
        add_shortcode(self::SHORTCODE_CHECK, array(__CLASS__, 'render_check'));
        add_shortcode(self::SHORTCODE_PRESELECT, array(__CLASS__, 'render_preselection'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
    }

    /**
     * Libellé de bouton configurable, avec variables ({theme}, {appel}, {date}).
     */
    private static function label(string $key, string $theme): string
    {
        return CLP_Settings::apply_placeholders(CLP_Settings::text($key), $theme);
    }

    /**
     * Résout le thème de l'appel visé par l'attribut theme="...".
     * Si l'attribut est absent et qu'un seul appel existe, celui-ci est utilisé.
     * @return array{0: string, 1: string} [theme, message d'erreur]
     */
    private static function resolve_theme($atts): array
    {
        $atts = shortcode_atts(array('theme' => ''), is_array($atts) ? $atts : array(), 'clp');
        $theme = CLP_Settings::sanitize_code((string) $atts['theme']);
        if ($theme === '') {
            $calls = CLP_Settings::calls();
            if (count($calls) === 1) {
                $theme = (string) array_key_first($calls);
            } else {
                return array('', 'Plusieurs appels sont déclarés : précisez le thème, ex. [contribalapelle theme="purple"].');
            }
        }
        if (!CLP_Settings::theme_exists($theme)) {
            return array('', 'Appel « ' . $theme . ' » inconnu : vérifiez l\'attribut theme="..." du microcode.');
        }
        return array($theme, '');
    }

    public static function enqueue_assets(): void
    {
        if (!is_singular()) {
            return;
        }
        $post = get_post();
        if (!$post instanceof WP_Post) {
            return;
        }
        $content = (string) ($post->post_content ?? '');
        $found = false;
        foreach (array(self::SHORTCODE, self::SHORTCODE_CHECK, self::SHORTCODE_PRESELECT) as $tag) {
            if (has_shortcode($content, $tag)) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            return;
        }
        wp_enqueue_style('clp-style', CLP_PLUGIN_URL . 'assets/clp.css', array(), CLP_VERSION);
        wp_enqueue_script('clp-script', CLP_PLUGIN_URL . 'assets/clp.js', array(), CLP_VERSION, true);

        // Config publique (sans aucun secret) de chaque appel déclaré.
        $themes = array();
        foreach (CLP_Settings::calls() as $theme => $settings) {
            CLP_Settings::set_current($theme);
            $window = CLP_Window::status($theme);
            $subs = array();
            foreach (CLP_Settings::subcategories() as $key => $def) {
                $subs[] = array(
                    'key' => $key,
                    'type' => $def['type'],
                    'label' => CLP_Settings::subcategory_label($key),
                );
            }
            $themes[$theme] = array(
                'theme' => $theme,
                'read_only' => $window['status'] !== 'open',
                'window' => array(
                    'status' => $window['status'],
                    'open_label' => CLP_Window::format_label($window['open']),
                    'close_label' => CLP_Window::format_label($window['close']),
                ),
                'subcategories' => $subs,
                'max_mb' => max(1, (int) $settings['max_file_mb']),
                'ext' => array(
                    'texte' => CLP_Settings::allowed_extensions('texte'),
                    'image' => CLP_Settings::allowed_extensions('image'),
                ),
                'appel_label' => CLP_Settings::appel_label(),
                'msg_verify_ok' => CLP_Settings::apply_placeholders(CLP_Settings::text('msg_verify_ok'), $theme),
            );
        }

        wp_localize_script('clp-script', 'CLP_DATA', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce_verify' => wp_create_nonce('clp_verify'),
            'nonce_deposit' => wp_create_nonce('clp_deposit'),
            'nonce_check' => wp_create_nonce('clp_check_deposit'),
            'themes' => $themes,
        ));
    }

    public static function render($atts = array()): string
    {
        list($theme, $err) = self::resolve_theme($atts);
        if ($err !== '') {
            return '<p class="clp-error">' . esc_html($err) . '</p>';
        }
        CLP_Settings::set_current($theme);
        $window = CLP_Window::status($theme);
        $settings = CLP_Settings::get($theme);
        $read_only = $window['status'] !== 'open';

        if ($window['status'] === 'before') {
            $notice = str_replace('{date}', CLP_Window::format_label($window['open']), $settings['notice_avant']);
        } elseif ($window['status'] === 'closed') {
            $notice = str_replace('{date}', CLP_Window::format_label($window['close']), $settings['notice_clos']);
        } elseif ($window['status'] === 'open') {
            $notice = str_replace('{date}', CLP_Window::format_label($window['close']), $settings['notice_ouvert']);
        } else {
            $notice = $settings['notice_rien'];
        }
        $notice = CLP_Settings::apply_placeholders($notice, $theme);

        ob_start();
        ?>
        <div class="clp-depot" id="clp-depot" data-clp-theme="<?php echo esc_attr($theme); ?>">
            <p class="clp-notice" id="clp-notice"><?php echo esc_html($notice); ?></p>
            <?php if (($settings['show_progress'] ?? '') === '1') : ?>
                <?php
                $deposits = CLP_DB::count_deposits($theme);
                $total_items = CLP_HelloAsso::count_items_cached();
                $pct = $total_items > 0 ? min(100, (int) round($deposits / $total_items * 100)) : 0;
                ?>
                <div class="clp-progress-wrap">
                    <div class="clp-progress"><div class="clp-progress-bar" style="width: <?php echo esc_attr((string) $pct); ?>%;"></div></div>
                    <p class="clp-progress-text"><?php echo esc_html($deposits . ' dépôt(s) effectué(s)' . ($total_items > 0 ? ' sur ' . $total_items . ' billet(s)' : '')); ?></p>
                </div>
            <?php endif; ?>
            <?php if ($read_only) : ?>
                <button type="button" class="clp-toggle clp-toggle-closed" id="clp-toggle" disabled><?php echo esc_html(self::label($window['status'] === 'closed' ? 'label_ferme' : 'label_depose', $theme)); ?></button>
            <?php else : ?>
                <button type="button" class="clp-toggle" id="clp-toggle"><?php echo esc_html(self::label('label_depose', $theme)); ?></button>
            <?php endif; ?>
            <?php if (!$read_only) : ?>
            <form class="clp-form clp-hidden" id="clp-form" enctype="multipart/form-data" method="post">
                <div class="clp-step" id="clp-step-ticket">
                    <label class="clp-label" for="clp-ticket">Numéro de ticket ou e-mail HelloAsso</label>
                    <input type="text" id="clp-ticket" name="ticket" class="clp-input" required>
                    <p class="clp-hint">Saisissez le numéro figurant sur votre billet HelloAsso, ou l'adresse e-mail utilisée lors de l'achat du billet.</p>
                    <button type="button" class="clp-btn" id="clp-verify-btn"><?php echo esc_html(self::label('label_verify_btn', $theme)); ?></button>
                    <p class="clp-message" id="clp-verify-message" aria-live="polite"></p>
                </div>

                <div class="clp-step clp-hidden" id="clp-step-cat">
                    <label class="clp-label" for="clp-subcategory">Catégorie de contribution</label>
                    <select id="clp-subcategory" name="subcategory" class="clp-input"></select>
                    <button type="button" class="clp-btn clp-next" id="clp-to-file"><?php echo esc_html(self::label('label_continuer', $theme)); ?></button>
                </div>

                <div class="clp-step clp-hidden" id="clp-step-file">
                    <label class="clp-label" for="clp-file">Fichier</label>
                    <input type="file" id="clp-file" name="file" class="clp-file" required>
                    <p class="clp-hint" id="clp-file-hint"></p>
                    <label class="clp-confirm clp-hidden" id="clp-confirm-wrap"><input type="checkbox" id="clp-confirm-replace" value="1"> J'ai déjà déposé une contribution avec ce billet : je confirme vouloir l'effacer et la remplacer par ce nouveau fichier (la catégorie peut changer).</label>
                    <button type="submit" class="clp-btn clp-submit" id="clp-submit"><?php echo esc_html(self::label('label_valider', $theme)); ?></button>
                    <p class="clp-message" id="clp-deposit-message" aria-live="polite"></p>
                    <p class="clp-message clp-detail" id="clp-deposit-detail" aria-live="polite"></p>
                </div>

                <p class="clp-privacy"><?php echo wp_kses_post(CLP_Settings::apply_placeholders((string) $settings['privacy_notice'], $theme)); ?></p>
            </form>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public static function render_check($atts = array()): string
    {
        list($theme, $err) = self::resolve_theme($atts);
        if ($err !== '') {
            return '<p class="clp-error">' . esc_html($err) . '</p>';
        }
        CLP_Settings::set_current($theme);
        $window = CLP_Window::status($theme);
        $check_disabled = in_array($window['status'], array('before', 'unconfigured'), true);
        static $instance = 0;
        $instance++;
        $uid = 'clp-check-' . $instance;
        ob_start();
        ?>
        <div class="clp-check-wrap" id="<?php echo esc_attr($uid); ?>" data-clp-theme="<?php echo esc_attr($theme); ?>">
            <button type="button" class="clp-check-toggle"<?php echo $check_disabled ? ' disabled title="Inactif avant l\'ouverture du dépôt"' : ''; ?>><?php echo esc_html(self::label('label_check', $theme)); ?></button>
            <div class="clp-check clp-hidden">
                <label class="clp-label" for="<?php echo esc_attr($uid); ?>-email">Adresse e-mail utilisée pour l'achat du billet HelloAsso</label>
                <input type="email" id="<?php echo esc_attr($uid); ?>-email" class="clp-input clp-check-email" required>
                <button type="button" class="clp-btn clp-check-btn"><?php echo esc_html(self::label('label_envoyer', $theme)); ?></button>
                <p class="clp-message clp-check-message" aria-live="polite"></p>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public static function render_preselection($atts = array()): string
    {
        list($theme, $err) = self::resolve_theme($atts);
        if ($err !== '') {
            return '<p class="clp-error">' . esc_html($err) . '</p>';
        }
        CLP_Settings::set_current($theme);
        $settings = CLP_Settings::get($theme);
        $color = (string) ($settings['preselect_color'] ?? '');
        $style = $color !== '' ? ' style="color:' . esc_attr($color) . ';"' : '';
        $rows = CLP_DB::preselected_list($theme);
        if ($rows === array()) {
            // Champ vide => on n'affiche rien du tout.
            $empty_text = trim(CLP_Settings::text('preselect_empty'));
            if ($empty_text === '') {
                return '';
            }
            return '<p class="clp-preselect-empty"' . $style . '>'
                . esc_html(CLP_Settings::apply_placeholders($empty_text, $theme)) . '</p>';
        }
        ob_start();
        ?>
        <div class="clp-preselect" data-clp-theme="<?php echo esc_attr($theme); ?>"<?php echo $style; ?>>
            <ul class="clp-preselect-list">
                <?php foreach ($rows as $row) : ?>
                    <li><strong><?php echo esc_html((string) ($row['human_code'] ?? '')); ?></strong> — <?php echo esc_html(CLP_Settings::cat_label((string) ($row['subcategory'] ?? ''))); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
