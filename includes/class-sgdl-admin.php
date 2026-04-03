<?php

if (!defined('ABSPATH')) {
    exit;
}

final class SGDL_Admin
{
    private const ADMIN_PAGE_SLUG = 'seljedrive-document-library-for-google-drive';

    private SGDL_Token_Store $tokens;
    private SGDL_Library_Store $libraries;
    private SGDL_Drive $drive;
    private SGDL_Crypto $crypto;

    public function __construct(SGDL_Token_Store $tokens, SGDL_Library_Store $libraries, SGDL_Drive $drive, SGDL_Crypto $crypto)
    {
        $this->tokens = $tokens;
        $this->libraries = $libraries;
        $this->drive = $drive;
        $this->crypto = $crypto;
    }

    private function available_locales(): array
    {
        $locales = ['en_US', (string)get_locale()];

        // WordPress-installed language packs
        if (function_exists('get_available_languages')) {
            $locales = array_merge($locales, (array)get_available_languages());
        }

        // Plugin's own bundled translations (e.g. nb_NO shipped with the plugin)
        $prefix = SGDL_TEXT_DOMAIN . '-';
        $mo_files = glob(SGDL_PLUGIN_DIR . 'languages/' . $prefix . '*.mo');
        if (is_array($mo_files)) {
            foreach ($mo_files as $mo) {
                $locale = substr(basename($mo, '.mo'), strlen($prefix));
                if ($locale !== '') {
                    $locales[] = $locale;
                }
            }
        }

        return array_values(array_unique(array_filter($locales)));
    }

    private function get_decrypted_secret(): string
    {
        $raw = (string)get_option(SGDL_OPTIONS_CLIENT_SECRET, '');
        if (strpos($raw, 'sgdl_enc:') === 0) {
            return $this->crypto->decrypt(substr($raw, 9));
        }
        return $raw;
    }

    public function register_menu(): void
    {
        add_options_page(
            'seljeDrive Document Library for Google Drive',
            'seljeDrive Document Library for Google Drive',
            'manage_options',
            self::ADMIN_PAGE_SLUG,
            [$this, 'render_settings_page']
        );
    }

    public function enqueue_assets(string $hook): void
    {
        if ($hook !== 'settings_page_' . self::ADMIN_PAGE_SLUG) {
            return;
        }
        wp_enqueue_style('sgdl-admin', SGDL_PLUGIN_URL . 'assets/admin.css', [], SGDL_PLUGIN_VERSION);
        wp_enqueue_script('sgdl-admin', SGDL_PLUGIN_URL . 'assets/admin.js', [], SGDL_PLUGIN_VERSION, true);
        wp_localize_script('sgdl-admin', 'sgdlAdmin', [
            'copy' => __('Copy', 'seljedrive-document-library-for-google-drive'),
            'copied' => __('Copied', 'seljedrive-document-library-for-google-drive'),
            'copy_shortcode' => __('Copy shortcode', 'seljedrive-document-library-for-google-drive'),
        ]);
    }

    private function redirect_uri(): string
    {
        return admin_url('options-general.php?page=' . self::ADMIN_PAGE_SLUG);
    }

    private function connect_url(): string
    {
        $state = wp_create_nonce('sgdl_oauth_' . get_current_user_id());
        return $this->drive->authorize_url($this->redirect_uri(), $state);
    }

    public function handle_postbacks(): void
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        if (!isset($_POST['sgdl_action'])) {
            return;
        }

        check_admin_referer('sgdl_settings');

        $post = wp_unslash($_POST);

        $action = sanitize_text_field((string)($post['sgdl_action'] ?? ''));

        if ($action === 'save_app') {
            update_option(SGDL_OPTIONS_CLIENT_ID, sanitize_text_field((string)($post['client_id'] ?? '')), false);
            $new_secret = sanitize_text_field((string)($post['client_secret'] ?? ''));
            if ($new_secret !== '') {
                update_option(SGDL_OPTIONS_CLIENT_SECRET, 'sgdl_enc:' . $this->crypto->encrypt($new_secret), false);
            }
            wp_safe_redirect($this->redirect_uri() . '&updated=1');
            exit;
        }

        if ($action === 'disconnect') {
            $this->tokens->clear();
            wp_safe_redirect($this->redirect_uri() . '&disconnected=1');
            exit;
        }

        if ($action === 'save_library') {
            $id = sanitize_text_field((string)($post['library_id'] ?? ''));

            if ($id === '') {
                $id = $this->libraries->new_id();
            }

            $name = sanitize_text_field((string)($post['library_name'] ?? ''));
            $share_url = esc_url_raw((string)($post['share_url'] ?? ''));
            $access_mode = sanitize_text_field((string)($post['access_mode'] ?? 'public'));

            if (!in_array($access_mode, ['public', 'logged_in', 'roles'], true)) {
                $access_mode = 'public';
            }

            $allowed_roles = [];
            if ($access_mode === 'roles' && isset($post['allowed_roles']) && is_array($post['allowed_roles'])) {
                foreach ($post['allowed_roles'] as $r) {
                    $allowed_roles[] = sanitize_text_field((string)$r);
                }
            }

            $frontend_locale = '';
            $root_label = '';
            $allowed_exts = [];

            $hide_open = !empty($post['hide_open']);
            $hide_download = !empty($post['hide_download']);
            $remove_header = !empty($post['remove_header']);
            $use_thumbnails = !empty($post['use_thumbnails']);

            $frontend_locale = sanitize_text_field((string)($post['frontend_locale'] ?? ''));
            $allowed_locales = $this->available_locales();
            if ($frontend_locale !== '' && !in_array($frontend_locale, $allowed_locales, true)) {
                $frontend_locale = '';
            }

            $root_label = sanitize_text_field((string)($post['root_label'] ?? ''));

            $raw_exts = sanitize_text_field((string)($post['allowed_exts'] ?? ''));
            if ($raw_exts !== '') {
                foreach (explode(',', $raw_exts) as $ext) {
                    $ext = strtolower(trim((string)$ext));
                    $ext = preg_replace('/[^a-z0-9]/', '', $ext);
                    if ($ext !== '') {
                        $allowed_exts[] = $ext;
                    }
                }
                $allowed_exts = array_values(array_unique($allowed_exts));
            }

            $library = [
                'name' => $name,
                'share_url' => $share_url,
                'access_mode' => $access_mode,
                'allowed_roles' => $allowed_roles,
                'hide_open' => $hide_open,
                'hide_download' => $hide_download,
                'remove_header' => $remove_header,
                'use_thumbnails' => $use_thumbnails,
                'frontend_locale' => $frontend_locale,
                'root_label' => $root_label,
                'allowed_exts' => $allowed_exts,
            ];

            $this->libraries->upsert($id, $library);
            wp_safe_redirect($this->redirect_uri() . '&library_saved=1');
            exit;
        }

        if ($action === 'delete_library') {
            $id = sanitize_text_field((string)($post['library_id'] ?? ''));
            if ($id !== '') {
                $this->libraries->delete($id);
            }
            wp_safe_redirect($this->redirect_uri() . '&library_deleted=1');
            exit;
        }
    }

    public function handle_oauth_callback(): void
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        $get = wp_unslash($_GET);

        $page = isset($get['page']) ? sanitize_text_field((string)$get['page']) : '';
        if ($page !== self::ADMIN_PAGE_SLUG) {
            return;
        }

        if (!isset($get['code'], $get['state'])) {
            return;
        }

        $state = sanitize_text_field((string)($get['state'] ?? ''));
        if (!wp_verify_nonce($state, 'sgdl_oauth_' . get_current_user_id())) {
            wp_safe_redirect($this->redirect_uri() . '&oauth_error=state');
            exit;
        }

        $code = sanitize_text_field((string)($get['code'] ?? ''));
        $token = $this->drive->exchange_code($code, $this->redirect_uri());

        if (!empty($token['access_token'])) {
            $this->tokens->set($token);
            wp_safe_redirect($this->redirect_uri() . '&connected=1');
            exit;
        }

        wp_safe_redirect($this->redirect_uri() . '&oauth_error=token');
        exit;
    }

    public function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $client_id     = (string)get_option(SGDL_OPTIONS_CLIENT_ID, '');
        $client_secret = $this->get_decrypted_secret();
        $token         = $this->tokens->get();
        $connected     = is_array($token) && !empty($token['access_token']);

        $libraries_for_table = $this->libraries->all();
        $roles        = wp_roles()->roles;
        $redirect_uri = $this->redirect_uri();
        $connect_url  = $connected ? '' : $this->connect_url();
        $donation_url = SGDL_DONATION_URL;
        $plugin_version = SGDL_PLUGIN_VERSION;

        $get     = wp_unslash($_GET);
        $edit_id = isset($get['edit_library']) ? sanitize_text_field((string)$get['edit_library']) : '';
        $edit_lib = $edit_id ? $this->libraries->get($edit_id) : null;

        $lib_id             = $edit_id ?: '';
        $lib_name           = (string)($edit_lib['name'] ?? '');
        $lib_share          = (string)($edit_lib['share_url'] ?? '');
        $lib_mode           = (string)($edit_lib['access_mode'] ?? 'public');
        $lib_roles          = $edit_lib && isset($edit_lib['allowed_roles']) && is_array($edit_lib['allowed_roles']) ? $edit_lib['allowed_roles'] : [];
        $lib_hide_open      = !empty($edit_lib['hide_open']);
        $lib_hide_download  = !empty($edit_lib['hide_download']);
        $lib_remove_header  = !empty($edit_lib['remove_header']);
        $lib_use_thumbnails = !empty($edit_lib['use_thumbnails']);
        $lib_frontend_locale = (string)($edit_lib['frontend_locale'] ?? '');
        $lib_root_label     = (string)($edit_lib['root_label'] ?? '');
        $lib_allowed_exts   = $edit_lib && isset($edit_lib['allowed_exts']) && is_array($edit_lib['allowed_exts']) ? implode(',', $edit_lib['allowed_exts']) : '';

        $edit_nonce = isset($get['_wpnonce']) ? sanitize_text_field((string)$get['_wpnonce']) : '';
        if ($edit_id !== '' && !wp_verify_nonce($edit_nonce, 'sgdl_edit_library')) {
            $edit_id = $lib_id = $lib_name = $lib_share = $lib_frontend_locale = $lib_root_label = $lib_allowed_exts = '';
            $edit_lib = null;
            $lib_mode = 'public';
            $lib_roles = [];
            $lib_hide_open = $lib_hide_download = $lib_remove_header = $lib_use_thumbnails = false;
        }

        $available_locales = $this->available_locales();

        $notice      = '';
        $notice_type = 'success';
        if (isset($get['updated'])) {
            $notice = __('Settings saved.', 'seljedrive-document-library-for-google-drive');
        } elseif (isset($get['connected'])) {
            $notice = __('Connected to Google successfully.', 'seljedrive-document-library-for-google-drive');
        } elseif (isset($get['disconnected'])) {
            $notice = __('Disconnected from Google.', 'seljedrive-document-library-for-google-drive');
            $notice_type = 'warning';
        } elseif (isset($get['library_saved'])) {
            $notice = __('Library saved.', 'seljedrive-document-library-for-google-drive');
        } elseif (isset($get['library_deleted'])) {
            $notice = __('Library deleted.', 'seljedrive-document-library-for-google-drive');
        } elseif (isset($get['oauth_error'])) {
            $oauth_err = sanitize_text_field((string)($get['oauth_error'] ?? ''));
            $notice    = $oauth_err === 'state'
                ? __('OAuth error: invalid state. Please try connecting again.', 'seljedrive-document-library-for-google-drive')
                : __('OAuth error: failed to obtain token. Check your credentials and try again.', 'seljedrive-document-library-for-google-drive');
            $notice_type = 'error';
        }

        $confirm_delete      = __('Delete this library?', 'seljedrive-document-library-for-google-drive');
        $copy_label          = __('Copy', 'seljedrive-document-library-for-google-drive');
        $copy_shortcode_title = __('Copy shortcode', 'seljedrive-document-library-for-google-drive');

        include SGDL_PLUGIN_DIR . 'templates/admin-page.php';
    }
}
