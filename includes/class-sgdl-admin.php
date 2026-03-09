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

    public function __construct(SGDL_Token_Store $tokens, SGDL_Library_Store $libraries, SGDL_Drive $drive)
    {
        $this->tokens = $tokens;
        $this->libraries = $libraries;
        $this->drive = $drive;
    }

    public function register_menu(): void
    {
        add_management_page(
            'seljeDrive Document Library for Google Drive',
            'seljeDrive Document Library for Google Drive',
            'manage_options',
            self::ADMIN_PAGE_SLUG,
            [$this, 'render_settings_page']
        );
    }

    public function enqueue_assets(string $hook): void
    {
        if ($hook !== 'tools_page_' . self::ADMIN_PAGE_SLUG) {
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
        return admin_url('tools.php?page=' . self::ADMIN_PAGE_SLUG);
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
            update_option(SGDL_OPTIONS_CLIENT_SECRET, sanitize_text_field((string)($post['client_secret'] ?? '')), false);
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

            $hide_open = false;
            $hide_download = false;
            $remove_header = false;
            $use_thumbnails = false;
            $frontend_locale = '';
            $root_label = '';
            $allowed_exts = [];

            $hide_open = !empty($post['hide_open']);
            $hide_download = !empty($post['hide_download']);
            $remove_header = !empty($post['remove_header']);
            $use_thumbnails = !empty($post['use_thumbnails']);

            $frontend_locale = sanitize_text_field((string)($post['frontend_locale'] ?? ''));
            $allowed_locales = array_values(array_unique(array_filter(array_merge([
                'en_US',
                (string)get_locale(),
            ], function_exists('get_available_languages') ? (array)get_available_languages() : []))));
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

        $client_id = (string)get_option(SGDL_OPTIONS_CLIENT_ID, '');
        $client_secret = (string)get_option(SGDL_OPTIONS_CLIENT_SECRET, '');
        $token = $this->tokens->get();
        $connected = is_array($token) && !empty($token['access_token']);

        $libraries = $this->libraries->all();
        $libraries_for_table = $libraries;
        $roles = wp_roles()->roles;

        $get = wp_unslash($_GET);

        $edit_id = isset($get['edit_library']) ? sanitize_text_field((string)$get['edit_library']) : '';
        $edit_lib = $edit_id ? $this->libraries->get($edit_id) : null;

        $lib_id = $edit_id ?: '';
        $lib_name = (string)($edit_lib['name'] ?? '');
        $lib_share = (string)($edit_lib['share_url'] ?? '');
        $lib_mode = (string)($edit_lib['access_mode'] ?? 'public');
        $lib_roles = $edit_lib && isset($edit_lib['allowed_roles']) && is_array($edit_lib['allowed_roles']) ? $edit_lib['allowed_roles'] : [];

        $lib_hide_open = !empty($edit_lib['hide_open']);
        $lib_hide_download = !empty($edit_lib['hide_download']);
        $lib_remove_header = !empty($edit_lib['remove_header']);
        $lib_use_thumbnails = !empty($edit_lib['use_thumbnails']);
        $lib_frontend_locale = (string)($edit_lib['frontend_locale'] ?? '');
        $lib_root_label = (string)($edit_lib['root_label'] ?? '');
        $lib_allowed_exts = $edit_lib && isset($edit_lib['allowed_exts']) && is_array($edit_lib['allowed_exts']) ? implode(',', $edit_lib['allowed_exts']) : '';

        $confirm_delete = __('Delete this library?', 'seljedrive-document-library-for-google-drive');
        $copy_label = __('Copy', 'seljedrive-document-library-for-google-drive');
        $copy_shortcode_title = __('Copy shortcode', 'seljedrive-document-library-for-google-drive');

        $edit_nonce = isset($get['_wpnonce']) ? sanitize_text_field((string)$get['_wpnonce']) : '';
        if ($edit_id !== '' && !wp_verify_nonce($edit_nonce, 'sgdl_edit_library')) {
            $edit_id = '';
            $edit_lib = null;
            $lib_id = '';
            $lib_name = '';
            $lib_share = '';
            $lib_mode = 'public';
            $lib_roles = [];
            $lib_hide_open = false;
            $lib_hide_download = false;
            $lib_remove_header = false;
            $lib_use_thumbnails = false;
            $lib_frontend_locale = '';
            $lib_root_label = '';
            $lib_allowed_exts = '';
        }

        echo '<div class="wrap">';
        echo '<div style="float:right;margin-top:4px">';
        echo '<a class="button sgdl-donate-button" href="' . esc_url(SGDL_DONATION_URL) . '" target="_blank" rel="noopener" title="' . esc_attr__('Support development by making a donation.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Donate', 'seljedrive-document-library-for-google-drive') . '</a>';
        echo '</div>';
        echo '<h1>seljeDrive Document Library for Google Drive</h1>';

        echo '<h2>' . esc_html__('Google OAuth', 'seljedrive-document-library-for-google-drive') . '</h2>';
        echo '<form method="post">';
        wp_nonce_field('sgdl_settings');
        echo '<input type="hidden" name="sgdl_action" value="save_app" />';
        echo '<table class="form-table" role="presentation">';
        echo '<tr><th scope="row"><label for="sgdl_client_id" title="' . esc_attr__('Paste the OAuth Client ID from your Google Cloud project.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Client ID', 'seljedrive-document-library-for-google-drive') . '</label></th><td><input id="sgdl_client_id" name="client_id" type="text" class="regular-text" value="' . esc_attr($client_id) . '" title="' . esc_attr__('Paste the OAuth Client ID from your Google Cloud project.', 'seljedrive-document-library-for-google-drive') . '" /></td></tr>';
        echo '<tr><th scope="row"><label for="sgdl_client_secret" title="' . esc_attr__('Paste the OAuth Client Secret from your Google Cloud project.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Client Secret', 'seljedrive-document-library-for-google-drive') . '</label></th><td><input id="sgdl_client_secret" name="client_secret" type="password" class="regular-text" value="' . esc_attr($client_secret) . '" autocomplete="new-password" title="' . esc_attr__('Paste the OAuth Client Secret from your Google Cloud project.', 'seljedrive-document-library-for-google-drive') . '" /></td></tr>';
        echo '</table>';
        submit_button(__('Save', 'seljedrive-document-library-for-google-drive'), 'primary', 'submit', true, 'title="' . esc_attr__('Save the Google OAuth application settings.', 'seljedrive-document-library-for-google-drive') . '"');
        echo '</form>';

        echo '<p><strong>' . esc_html__('Redirect URI:', 'seljedrive-document-library-for-google-drive') . '</strong> <code>' . esc_html($this->redirect_uri()) . '</code></p>';

        if ($connected) {
            echo '<p>' . esc_html__('Status:', 'seljedrive-document-library-for-google-drive') . ' <strong>' . esc_html__('Connected', 'seljedrive-document-library-for-google-drive') . '</strong></p>';
            echo '<form method="post" style="display:inline-block">';
            wp_nonce_field('sgdl_settings');
            echo '<input type="hidden" name="sgdl_action" value="disconnect" />';
            submit_button(__('Disconnect', 'seljedrive-document-library-for-google-drive'), 'secondary', 'submit', false, 'title="' . esc_attr__('Disconnect your WordPress site from Google.', 'seljedrive-document-library-for-google-drive') . '"');
            echo '</form>';
        } else {
            echo '<p>' . esc_html__('Status:', 'seljedrive-document-library-for-google-drive') . ' <strong>' . esc_html__('Not connected', 'seljedrive-document-library-for-google-drive') . '</strong></p>';
            echo '<a class="button button-primary" href="' . esc_url($this->connect_url()) . '" title="' . esc_attr__('Start the Google authorization flow and connect this site.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Connect Google', 'seljedrive-document-library-for-google-drive') . '</a>';
        }

        echo '<hr />';
        echo '<h2>' . esc_html__('Libraries', 'seljedrive-document-library-for-google-drive') . '</h2>';

        if (empty($libraries_for_table)) {
            echo '<p>' . esc_html__('No libraries yet.', 'seljedrive-document-library-for-google-drive') . '</p>';
        } else {
            echo '<table class="widefat striped">';
            echo '<thead><tr><th title="' . esc_attr__('A label for your own reference (not shown on the frontend).', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Name', 'seljedrive-document-library-for-google-drive') . '</th><th title="' . esc_attr__('Who can access this library via REST calls.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Access', 'seljedrive-document-library-for-google-drive') . '</th><th title="' . esc_attr__('Use this shortcode to embed the library on a page.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Shortcode', 'seljedrive-document-library-for-google-drive') . '</th><th></th></tr></thead><tbody>';
            foreach ($libraries_for_table as $id => $lib) {
                if (!is_array($lib)) {
                    continue;
                }
                $name = (string)($lib['name'] ?? '');
                $mode = (string)($lib['access_mode'] ?? 'public');
                $shortcode = '[sg_doc_library id="' . esc_attr((string)$id) . '"]';
                $edit_link = add_query_arg([
                    'edit_library' => (string)$id,
                    '_wpnonce' => wp_create_nonce('sgdl_edit_library'),
                ], $this->redirect_uri());

                echo '<tr>';
                echo '<td>' . esc_html($name) . '</td>';
                echo '<td>' . esc_html($mode) . '</td>';
                echo '<td><button type="button" class="button-link sgdl-copy-shortcode" data-shortcode="' . esc_attr($shortcode) . '" title="' . esc_attr($copy_shortcode_title) . '"><code>' . esc_html($shortcode) . '</code></button></td>';
                echo '<td>';
                echo '<div class="sgdl-library-actions">';
                echo '<button type="button" class="button sgdl-copy-shortcode" data-shortcode="' . esc_attr($shortcode) . '" title="' . esc_attr($copy_shortcode_title) . '">' . esc_html($copy_label) . '</button>';
                echo '<a class="button" href="' . esc_url($edit_link) . '" title="' . esc_attr__('Edit this library settings.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Edit', 'seljedrive-document-library-for-google-drive') . '</a>';
                echo '<form method="post">';
                wp_nonce_field('sgdl_settings');
                echo '<input type="hidden" name="sgdl_action" value="delete_library" />';
                echo '<input type="hidden" name="library_id" value="' . esc_attr((string)$id) . '" />';
                echo '<button type="submit" class="button button-link-delete" onclick="return confirm(\'' . esc_js($confirm_delete) . '\');" title="' . esc_attr__('Delete this library.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Delete', 'seljedrive-document-library-for-google-drive') . '</button>';
                echo '</form>';
                echo '</div>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }

        echo '<h3>' . esc_html($edit_lib ? __('Edit Library', 'seljedrive-document-library-for-google-drive') : __('Add Library', 'seljedrive-document-library-for-google-drive')) . '</h3>';
        echo '<form method="post">';
        wp_nonce_field('sgdl_settings');
        echo '<input type="hidden" name="library_id" value="' . esc_attr($lib_id) . '" />';

        echo '<table class="form-table" role="presentation">';
        echo '<tr><th scope="row"><label for="sgdl_library_name" title="' . esc_attr__('A label for your own reference (not shown on the frontend).', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Name', 'seljedrive-document-library-for-google-drive') . '</label></th><td><input id="sgdl_library_name" name="library_name" type="text" class="regular-text" value="' . esc_attr($lib_name) . '" title="' . esc_attr__('A label for your own reference (not shown on the frontend).', 'seljedrive-document-library-for-google-drive') . '" /></td></tr>';
        echo '<tr><th scope="row"><label for="sgdl_share_url" title="' . esc_attr__('Paste the share link to a public Google Drive folder.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Public Folder Share URL', 'seljedrive-document-library-for-google-drive') . '</label></th><td><input id="sgdl_share_url" name="share_url" type="url" class="large-text" value="' . esc_attr($lib_share) . '" title="' . esc_attr__('Paste the share link to a public Google Drive folder.', 'seljedrive-document-library-for-google-drive') . '" /></td></tr>';
        echo '<tr><th scope="row"><label for="sgdl_access_mode" title="' . esc_attr__('Choose who can access this library.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Access', 'seljedrive-document-library-for-google-drive') . '</label></th><td>';
        echo '<select id="sgdl_access_mode" name="access_mode" title="' . esc_attr__('Choose who can access this library.', 'seljedrive-document-library-for-google-drive') . '">';
        echo '<option value="public"' . selected($lib_mode, 'public', false) . '>' . esc_html__('Public', 'seljedrive-document-library-for-google-drive') . '</option>';
        echo '<option value="logged_in"' . selected($lib_mode, 'logged_in', false) . '>' . esc_html__('Logged-in users', 'seljedrive-document-library-for-google-drive') . '</option>';
        echo '<option value="roles"' . selected($lib_mode, 'roles', false) . '>' . esc_html__('Specific roles', 'seljedrive-document-library-for-google-drive') . '</option>';
        echo '</select>';
        echo '</td></tr>';

        echo '<tr class="sgdl-roles-row"><th scope="row" title="' . esc_attr__('If access is restricted to roles, select which roles can use the library.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Allowed roles', 'seljedrive-document-library-for-google-drive') . '</th><td>';
        foreach ($roles as $role_key => $role) {
            $role_name = (string)($role['name'] ?? $role_key);
            // translators: %s is the role name.
            $allow_role_title = sprintf(__('Allow users with the %s role to access this library.', 'seljedrive-document-library-for-google-drive'), $role_name);
            echo '<label style="display:block" title="' . esc_attr($allow_role_title) . '"><input type="checkbox" name="allowed_roles[]" value="' . esc_attr((string)$role_key) . '"';
            checked(in_array((string)$role_key, $lib_roles, true), true);
            echo ' /> ' . esc_html((string)$role['name']) . '</label>';
        }
        echo '</td></tr>';

        echo '<tr><th scope="row" title="' . esc_attr__('Optional UI tweaks for the frontend library view.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Customization', 'seljedrive-document-library-for-google-drive') . '</th><td>';
        echo '<label style="display:block" title="' . esc_attr__('Hide the Open action button on the frontend.', 'seljedrive-document-library-for-google-drive') . '"><input type="checkbox" name="hide_open" value="1"' . checked($lib_hide_open, true, false) . ' /> ' . esc_html__('Hide Open button', 'seljedrive-document-library-for-google-drive') . '</label>';
        echo '<label style="display:block" title="' . esc_attr__('Hide the Download action button on the frontend.', 'seljedrive-document-library-for-google-drive') . '"><input type="checkbox" name="hide_download" value="1"' . checked($lib_hide_download, true, false) . ' /> ' . esc_html__('Hide Download button', 'seljedrive-document-library-for-google-drive') . '</label>';
        echo '<label style="display:block" title="' . esc_attr__('Remove the breadcrumbs and search header area from the frontend.', 'seljedrive-document-library-for-google-drive') . '"><input type="checkbox" name="remove_header" value="1"' . checked($lib_remove_header, true, false) . ' /> ' . esc_html__('Remove header from frontend', 'seljedrive-document-library-for-google-drive') . '</label>';
        echo '<label style="display:block" title="' . esc_attr__('Use Google Drive file preview thumbnails as icons in the frontend list.', 'seljedrive-document-library-for-google-drive') . '"><input type="checkbox" name="use_thumbnails" value="1"' . checked($lib_use_thumbnails, true, false) . ' /> ' . esc_html__('Icon is preview of file content', 'seljedrive-document-library-for-google-drive') . '</label>';
        $available_locales = array_values(array_unique(array_filter(array_merge([
            'en_US',
            (string)get_locale(),
        ], function_exists('get_available_languages') ? (array)get_available_languages() : []))));
        echo '<label style="display:block" title="' . esc_attr__('Choose the language for this library UI on the frontend.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Frontend language', 'seljedrive-document-library-for-google-drive') . ' <select name="frontend_locale">';
        echo '<option value=""' . selected($lib_frontend_locale, '', false) . '>' . esc_html__('Default (site language)', 'seljedrive-document-library-for-google-drive') . '</option>';
        foreach ($available_locales as $loc) {
            if ($loc === '') {
                continue;
            }
            echo '<option value="' . esc_attr((string)$loc) . '"' . selected($lib_frontend_locale, (string)$loc, false) . '>' . esc_html((string)$loc) . '</option>';
        }
        echo '</select></label>';
        echo '<label style="display:block" title="' . esc_attr__('Optional label for the root folder breadcrumb. Leave empty to use the default.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Root folder label', 'seljedrive-document-library-for-google-drive') . ' <input name="root_label" type="text" class="regular-text" value="' . esc_attr($lib_root_label) . '" /></label>';
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="sgdl_allowed_exts" title="' . esc_attr__('Comma-separated list. Leave empty to allow all file types.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Allowed file extensions', 'seljedrive-document-library-for-google-drive') . '</label></th><td>';
        echo '<input id="sgdl_allowed_exts" name="allowed_exts" type="text" class="regular-text" value="' . esc_attr($lib_allowed_exts) . '" title="' . esc_attr__('Comma-separated list. Leave empty to allow all file types.', 'seljedrive-document-library-for-google-drive') . '" />';
        echo '</td></tr>';

        echo '</table>';

        echo '<p class="submit">';
        echo '<button type="submit" class="button button-primary" name="sgdl_action" value="save_library" title="' . esc_attr__('Save this library configuration.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html($edit_lib ? __('Update Library', 'seljedrive-document-library-for-google-drive') : __('Add Library', 'seljedrive-document-library-for-google-drive')) . '</button> ';
        if ($edit_lib) {
            echo '<a class="button" href="' . esc_url($this->redirect_uri()) . '" title="' . esc_attr__('Cancel editing and return to the list.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Cancel', 'seljedrive-document-library-for-google-drive') . '</a> ';
            echo '<button type="submit" class="button button-link-delete" name="sgdl_action" value="delete_library" onclick="return confirm(\'' . esc_js($confirm_delete) . '\');" title="' . esc_attr__('Delete this library.', 'seljedrive-document-library-for-google-drive') . '">' . esc_html__('Delete', 'seljedrive-document-library-for-google-drive') . '</button>';
        }
        echo '</p>';

        echo '</form>';

        echo '</div>';
    }
}
