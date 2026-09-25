<?php
if (!defined('ABSPATH')) {
  exit;
}
/**
 * Admin settings page template.
 *
 * Variables injected by SGDL_Admin::render_settings_page():
 *
 * @var string      $client_id
 * @var string      $client_secret          Already decrypted for display
 * @var bool        $connected
 * @var string      $connect_url            Empty when already connected
 * @var string      $redirect_uri
 * @var string      $donation_url
 * @var string      $plugin_version
 * @var array       $libraries_for_table
 * @var array       $roles
 * @var array|null  $edit_lib
 * @var string      $lib_id
 * @var string      $lib_name
 * @var string      $lib_share
 * @var string      $lib_mode
 * @var array       $lib_roles
 * @var bool        $lib_hide_open
 * @var bool        $lib_hide_download
 * @var bool        $lib_remove_header
 * @var bool        $lib_use_thumbnails
 * @var string      $lib_frontend_locale
 * @var string      $lib_root_label
 * @var string      $lib_allowed_exts
 * @var array       $available_locales
 * @var string      $notice
 * @var string      $notice_type            'success' | 'warning' | 'error'
 * @var string      $confirm_delete
 * @var string      $copy_label
 * @var string      $copy_shortcode_title
 */

$sgdl_readme_path = SGDL_PLUGIN_DIR . 'readme.txt';
$sgdl_readme_content = file_exists($sgdl_readme_path) ? file_get_contents($sgdl_readme_path) : '';
?>
<div class="wrap svf-settings-page">

  <!-- ── README modal ──────────────────────────────────────────────── -->
  <div id="sgdl-readme-modal" class="sgdl-modal-overlay" style="display:none" role="dialog" aria-modal="true"
    aria-labelledby="sgdl-modal-title">
    <div class="sgdl-modal-box">
      <div class="sgdl-modal-header">
        <h2 id="sgdl-modal-title" style="margin:0;font-size:1.1em">
          <?php echo esc_html__('Documentation', 'seljedrive-document-library-for-google-drive'); ?>
        </h2>
        <button type="button" class="sgdl-modal-close" id="sgdl-readme-close"
          aria-label="<?php echo esc_attr__('Close', 'seljedrive-document-library-for-google-drive'); ?>">&times;</button>
      </div>
      <div class="sgdl-modal-body">
        <pre class="sgdl-readme-pre"><?php echo esc_html($sgdl_readme_content); ?></pre>
      </div>
    </div>
  </div>

  <!-- ── Header ─────────────────────────────────────────────────── -->
  <div class="svf-settings-header">
    <div class="svf-settings-header__title">
      <h1>
        <?php echo esc_html__('seljeDrive Document Library for Google Drive', 'seljedrive-document-library-for-google-drive'); ?>
      </h1>
      <div class="svf-settings-header__subtitle">
        <?php echo esc_html__('Connect a public Google Drive folder as an embedded document library via shortcode.', 'seljedrive-document-library-for-google-drive'); ?>
      </div>
    </div>
    <div class="svf-settings-header__meta">
      <span class="svf-version"><?php echo esc_html($plugin_version); ?></span>
      <a class="button button-secondary svf-donate-button sgdl-donate-button"
        href="<?php echo esc_url($donation_url); ?>" target="_blank" rel="noopener noreferrer"
        title="<?php echo esc_attr__('Support development by making a donation.', 'seljedrive-document-library-for-google-drive'); ?>">
        <?php echo esc_html__('Donate', 'seljedrive-document-library-for-google-drive'); ?>
      </a>
    </div>
  </div>

  <!-- ── Admin notices ──────────────────────────────────────────── -->
  <?php if ($notice !== ''): ?>
    <div class="notice notice-<?php echo esc_attr($notice_type); ?> is-dismissible">
      <p><?php echo esc_html($notice); ?></p>
    </div>
  <?php endif; ?>

  <!-- ── Two-column layout ──────────────────────────────────────── -->
  <div class="svf-settings-layout">

    <!-- Main content -->
    <div class="svf-settings-main">

      <!-- Google OAuth -->
      <div class="svf-settings-card" style="margin-bottom:16px">
        <h2 style="margin-top:0">
          <?php echo esc_html__('Google OAuth', 'seljedrive-document-library-for-google-drive'); ?></h2>

        <form method="post">
          <?php wp_nonce_field('sgdl_settings'); ?>
          <input type="hidden" name="sgdl_action" value="save_app" />
          <table class="form-table" role="presentation">
            <tr>
              <th scope="row">
                <label for="sgdl_client_id">
                  <?php echo esc_html__('Client ID', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('The OAuth 2.0 Client ID from your Google Cloud project. Find it under APIs & Services > Credentials > OAuth 2.0 Client IDs in the Google Cloud Console.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
              </th>
              <td>
                <input id="sgdl_client_id" name="client_id" type="text" class="regular-text"
                  value="<?php echo esc_attr($client_id); ?>"
                  title="<?php echo esc_attr__('Paste the OAuth Client ID from your Google Cloud project.', 'seljedrive-document-library-for-google-drive'); ?>" />
              </td>
            </tr>
            <tr>
              <th scope="row">
                <label for="sgdl_client_secret">
                  <?php echo esc_html__('Client Secret', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('The OAuth 2.0 Client Secret from your Google Cloud project. It is stored encrypted in the WordPress database. Leave blank to keep the existing stored secret.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
              </th>
              <td>
                <input id="sgdl_client_secret" name="client_secret" type="password" class="regular-text"
                  value="<?php echo esc_attr($client_secret); ?>" autocomplete="new-password"
                  title="<?php echo esc_attr__('Paste the OAuth Client Secret. Leave blank to keep the existing secret.', 'seljedrive-document-library-for-google-drive'); ?>" />
              </td>
            </tr>
          </table>
          <?php submit_button(
            __('Save', 'seljedrive-document-library-for-google-drive'),
            'primary',
            'submit',
            true,
            'title="' . esc_attr__('Save the Google OAuth application settings.', 'seljedrive-document-library-for-google-drive') . '"'
          ); ?>
        </form>

        <p class="sgdl-redirect-uri-row">
          <strong>
            <?php echo esc_html__('Redirect URI:', 'seljedrive-document-library-for-google-drive'); ?>
            <span class="sgdl-tip"
              data-tooltip="<?php echo esc_attr__('Copy this URI and add it as an Authorized Redirect URI in your Google Cloud Console OAuth client settings. This is required for the Google authorization flow to work.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
          </strong>
          <code id="sgdl-redirect-uri-value"><?php echo esc_html($redirect_uri); ?></code>
          <button type="button" class="button sgdl-copy-uri" data-uri="<?php echo esc_attr($redirect_uri); ?>"
            title="<?php echo esc_attr__('Click to copy the Redirect URI to your clipboard.', 'seljedrive-document-library-for-google-drive'); ?>">
            <?php echo esc_html__('Copy', 'seljedrive-document-library-for-google-drive'); ?>
          </button>
        </p>

        <?php if ($connected): ?>
          <p>
            <?php echo esc_html__('Status:', 'seljedrive-document-library-for-google-drive'); ?>
            <strong><?php echo esc_html__('Connected', 'seljedrive-document-library-for-google-drive'); ?></strong>
          </p>
          <form method="post" style="display:inline-block">
            <?php wp_nonce_field('sgdl_settings'); ?>
            <input type="hidden" name="sgdl_action" value="disconnect" />
            <?php submit_button(
              __('Disconnect', 'seljedrive-document-library-for-google-drive'),
              'secondary',
              'submit',
              false,
              'title="' . esc_attr__('Disconnect your WordPress site from Google.', 'seljedrive-document-library-for-google-drive') . '"'
            ); ?>
          </form>
        <?php else: ?>
          <p>
            <?php echo esc_html__('Status:', 'seljedrive-document-library-for-google-drive'); ?>
            <strong><?php echo esc_html__('Not connected', 'seljedrive-document-library-for-google-drive'); ?></strong>
          </p>
          <a class="button button-primary" href="<?php echo esc_url($connect_url); ?>"
            title="<?php echo esc_attr__('Start the Google authorization flow and connect this site.', 'seljedrive-document-library-for-google-drive'); ?>">
            <?php echo esc_html__('Connect Google', 'seljedrive-document-library-for-google-drive'); ?>
          </a>
        <?php endif; ?>
      </div><!-- /.svf-settings-card (OAuth) -->

      <!-- Libraries -->
      <div class="svf-settings-card">
        <h2 style="margin-top:0"><?php echo esc_html__('Libraries', 'seljedrive-document-library-for-google-drive'); ?>
        </h2>

        <?php if (empty($libraries_for_table)): ?>
          <p><?php echo esc_html__('No libraries yet.', 'seljedrive-document-library-for-google-drive'); ?></p>
        <?php else: ?>
          <table class="widefat striped">
            <thead>
              <tr>
                <th
                  title="<?php echo esc_attr__('A label for your own reference (not shown on the frontend).', 'seljedrive-document-library-for-google-drive'); ?>">
                  <?php echo esc_html__('Name', 'seljedrive-document-library-for-google-drive'); ?>
                </th>
                <th
                  title="<?php echo esc_attr__('Who can access this library via REST calls.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <?php echo esc_html__('Access', 'seljedrive-document-library-for-google-drive'); ?>
                </th>
                <th
                  title="<?php echo esc_attr__('Use this shortcode to embed the library on a page.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <?php echo esc_html__('Shortcode', 'seljedrive-document-library-for-google-drive'); ?>
                </th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($libraries_for_table as $sgdl_id => $sgdl_lib):
                if (!is_array($sgdl_lib)) {
                  continue;
                }
                $sgdl_name = (string) ($sgdl_lib['name'] ?? '');
                $sgdl_mode = (string) ($sgdl_lib['access_mode'] ?? 'public');
                $sgdl_shortcode = '[sg_doc_library id="' . esc_attr((string) $sgdl_id) . '"]';
                $sgdl_edit_link = add_query_arg([
                  'edit_library' => (string) $sgdl_id,
                  '_wpnonce' => wp_create_nonce('sgdl_edit_library'),
                ], $redirect_uri);
                ?>
                <tr>
                  <td><?php echo esc_html($sgdl_name); ?></td>
                  <td><?php echo esc_html($sgdl_mode); ?></td>
                  <td>
                    <button type="button" class="button-link sgdl-copy-shortcode"
                      data-shortcode="<?php echo esc_attr($sgdl_shortcode); ?>"
                      title="<?php echo esc_attr($copy_shortcode_title); ?>">
                      <code><?php echo esc_html($sgdl_shortcode); ?></code>
                    </button>
                  </td>
                  <td>
                    <div class="sgdl-library-actions">
                      <button type="button" class="button sgdl-copy-shortcode"
                        data-shortcode="<?php echo esc_attr($sgdl_shortcode); ?>"
                        title="<?php echo esc_attr($copy_shortcode_title); ?>">
                        <?php echo esc_html($copy_label); ?>
                      </button>
                      <a class="button" href="<?php echo esc_url($sgdl_edit_link); ?>"
                        title="<?php echo esc_attr__('Edit this library settings.', 'seljedrive-document-library-for-google-drive'); ?>">
                        <?php echo esc_html__('Edit', 'seljedrive-document-library-for-google-drive'); ?>
                      </a>
                      <form method="post">
                        <?php wp_nonce_field('sgdl_settings'); ?>
                        <input type="hidden" name="sgdl_action" value="delete_library" />
                        <input type="hidden" name="library_id" value="<?php echo esc_attr((string) $sgdl_id); ?>" />
                        <button type="submit" class="button button-link-delete"
                          onclick="return confirm('<?php echo esc_js($confirm_delete); ?>');"
                          title="<?php echo esc_attr__('Delete this library.', 'seljedrive-document-library-for-google-drive'); ?>">
                          <?php echo esc_html__('Delete', 'seljedrive-document-library-for-google-drive'); ?>
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>

        <!-- Add / Edit Library form -->
        <h3 style="margin-top:20px">
          <?php echo esc_html(
            $edit_lib
            ? __('Edit Library', 'seljedrive-document-library-for-google-drive')
            : __('Add Library', 'seljedrive-document-library-for-google-drive')
          ); ?>
        </h3>

        <form method="post">
          <?php wp_nonce_field('sgdl_settings'); ?>
          <input type="hidden" name="library_id" value="<?php echo esc_attr($lib_id); ?>" />

          <table class="form-table" role="presentation">
            <tr>
              <th scope="row">
                <label for="sgdl_library_name">
                  <?php echo esc_html__('Name', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('A label for your own reference to identify this library. It is not displayed on the frontend.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
              </th>
              <td>
                <input id="sgdl_library_name" name="library_name" type="text" class="regular-text"
                  value="<?php echo esc_attr($lib_name); ?>"
                  title="<?php echo esc_attr__('A label for your own reference (not shown on the frontend).', 'seljedrive-document-library-for-google-drive'); ?>" />
              </td>
            </tr>
            <tr>
              <th scope="row">
                <label for="sgdl_share_url">
                  <?php echo esc_html__('Public Folder Share URL', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('The sharing URL of the Google Drive folder. The folder must be shared with "Anyone with the link can view" in Google Drive.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
              </th>
              <td>
                <input id="sgdl_share_url" name="share_url" type="url" class="large-text"
                  value="<?php echo esc_attr($lib_share); ?>"
                  title="<?php echo esc_attr__('Paste the share link to a public Google Drive folder.', 'seljedrive-document-library-for-google-drive'); ?>" />
              </td>
            </tr>
            <tr>
              <th scope="row">
                <label for="sgdl_access_mode">
                  <?php echo esc_html__('Access', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('Controls who can browse this library. Public: anyone, including non-logged-in visitors. Logged-in users: only authenticated WordPress users. Specific roles: only users with selected roles.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
              </th>
              <td>
                <select id="sgdl_access_mode" name="access_mode"
                  title="<?php echo esc_attr__('Choose who can access this library.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <option value="public" <?php selected($lib_mode, 'public'); ?>>
                    <?php echo esc_html__('Public', 'seljedrive-document-library-for-google-drive'); ?>
                  </option>
                  <option value="logged_in" <?php selected($lib_mode, 'logged_in'); ?>>
                    <?php echo esc_html__('Logged-in users', 'seljedrive-document-library-for-google-drive'); ?>
                  </option>
                  <option value="roles" <?php selected($lib_mode, 'roles'); ?>>
                    <?php echo esc_html__('Specific roles', 'seljedrive-document-library-for-google-drive'); ?>
                  </option>
                </select>
              </td>
            </tr>
            <tr class="sgdl-roles-row">
              <th scope="row">
                <?php echo esc_html__('Allowed roles', 'seljedrive-document-library-for-google-drive'); ?>
                <span class="sgdl-tip"
                  data-tooltip="<?php echo esc_attr__('Only shown when Access is set to "Specific roles". Check all WordPress user roles that should be allowed to view this library.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
              </th>
              <td>
                <?php foreach ($roles as $sgdl_role_key => $sgdl_role):
                  $sgdl_role_name = (string) ($sgdl_role['name'] ?? $sgdl_role_key);
                  // translators: %s is the role name.
                  $sgdl_allow_role_title = sprintf(__('Allow users with the %s role to access this library.', 'seljedrive-document-library-for-google-drive'), $sgdl_role_name);
                  ?>
                  <label style="display:block" title="<?php echo esc_attr($sgdl_allow_role_title); ?>">
                    <input type="checkbox" name="allowed_roles[]" value="<?php echo esc_attr((string) $sgdl_role_key); ?>"
                      <?php checked(in_array((string) $sgdl_role_key, $lib_roles, true), true); ?> />
                    <?php echo esc_html((string) $sgdl_role['name']); ?>
                  </label>
                <?php endforeach; ?>
              </td>
            </tr>
            <tr>
              <th scope="row">
                <?php echo esc_html__('Customization', 'seljedrive-document-library-for-google-drive'); ?>
                <span class="sgdl-tip"
                  data-tooltip="<?php echo esc_attr__('Optional display settings for this library\'s frontend view. Each option can be toggled independently.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
              </th>
              <td>
                <label style="display:block"
                  title="<?php echo esc_attr__('Hide the Open action button on the frontend.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <input type="checkbox" name="hide_open" value="1" <?php checked($lib_hide_open, true); ?> />
                  <?php echo esc_html__('Hide Open button', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('When checked, the "Open" button is hidden from the file list. Visitors cannot open files in a new tab from the library.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
                <label style="display:block"
                  title="<?php echo esc_attr__('Hide the Download action button on the frontend.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <input type="checkbox" name="hide_download" value="1" <?php checked($lib_hide_download, true); ?> />
                  <?php echo esc_html__('Hide Download button', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('When checked, the "Download" button is hidden from the file list. Visitors cannot download files directly from the library.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
                <label style="display:block"
                  title="<?php echo esc_attr__('Remove the breadcrumbs and search header area from the frontend.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <input type="checkbox" name="remove_header" value="1" <?php checked($lib_remove_header, true); ?> />
                  <?php echo esc_html__('Remove header from frontend', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('When checked, the breadcrumb navigation and the search bar at the top of the library are removed from the frontend display.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
                <label style="display:block"
                  title="<?php echo esc_attr__('Use Google Drive file preview thumbnails as icons in the frontend list.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <input type="checkbox" name="use_thumbnails" value="1" <?php checked($lib_use_thumbnails, true); ?> />
                  <?php echo esc_html__('Icon is preview of file content', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('When checked, Google Drive preview thumbnails are used as file icons instead of generic file type icons. Provides a visual preview of each file but may slightly increase page load time.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
                <label style="display:block"
                  title="<?php echo esc_attr__('Choose the language for this library UI on the frontend.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <?php echo esc_html__('Frontend language', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('Sets the display language for this library\'s UI elements (buttons, status messages). Defaults to the site\'s language if not set.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                  <select name="frontend_locale">
                    <option value="" <?php selected($lib_frontend_locale, ''); ?>>
                      <?php echo esc_html__('Default (site language)', 'seljedrive-document-library-for-google-drive'); ?>
                    </option>
                    <?php foreach ($available_locales as $sgdl_loc):
                      if ($sgdl_loc === '') {
                        continue;
                      }
                      ?>
                      <option value="<?php echo esc_attr((string) $sgdl_loc); ?>" <?php selected($lib_frontend_locale, (string) $sgdl_loc); ?>>
                        <?php echo esc_html((string) $sgdl_loc); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label style="display:block"
                  title="<?php echo esc_attr__('Optional label for the root folder breadcrumb. Leave empty to use the default.', 'seljedrive-document-library-for-google-drive'); ?>">
                  <?php echo esc_html__('Root folder label', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('Custom text shown as the label for the top-level breadcrumb in the file explorer. Leave empty to use the plugin\'s default root label.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                  <input name="root_label" type="text" class="regular-text"
                    value="<?php echo esc_attr($lib_root_label); ?>" />
                </label>
              </td>
            </tr>
            <tr>
              <th scope="row">
                <label for="sgdl_allowed_exts">
                  <?php echo esc_html__('Allowed file extensions', 'seljedrive-document-library-for-google-drive'); ?>
                  <span class="sgdl-tip"
                    data-tooltip="<?php echo esc_attr__('Comma-separated list of file extensions to show in the library, e.g. pdf,docx,xlsx. Leave empty to display all file types from the folder.', 'seljedrive-document-library-for-google-drive'); ?>">&#x2139;</span>
                </label>
              </th>
              <td>
                <input id="sgdl_allowed_exts" name="allowed_exts" type="text" class="regular-text"
                  value="<?php echo esc_attr($lib_allowed_exts); ?>" placeholder="pdf,docx,xlsx"
                  title="<?php echo esc_attr__('Comma-separated list. Leave empty to allow all file types.', 'seljedrive-document-library-for-google-drive'); ?>" />
              </td>
            </tr>
          </table>

          <p class="submit">
            <button type="submit" class="button button-primary" name="sgdl_action" value="save_library"
              title="<?php echo esc_attr__('Save this library configuration.', 'seljedrive-document-library-for-google-drive'); ?>">
              <?php echo esc_html(
                $edit_lib
                ? __('Update Library', 'seljedrive-document-library-for-google-drive')
                : __('Add Library', 'seljedrive-document-library-for-google-drive')
              ); ?>
            </button>
            <?php if ($edit_lib): ?>
              <a class="button" href="<?php echo esc_url($redirect_uri); ?>"
                title="<?php echo esc_attr__('Cancel editing and return to the list.', 'seljedrive-document-library-for-google-drive'); ?>">
                <?php echo esc_html__('Cancel', 'seljedrive-document-library-for-google-drive'); ?>
              </a>
              <button type="submit" class="button button-link-delete" name="sgdl_action" value="delete_library"
                onclick="return confirm('<?php echo esc_js($confirm_delete); ?>');"
                title="<?php echo esc_attr__('Delete this library.', 'seljedrive-document-library-for-google-drive'); ?>">
                <?php echo esc_html__('Delete', 'seljedrive-document-library-for-google-drive'); ?>
              </button>
            <?php endif; ?>
          </p>
        </form>

      </div><!-- /.svf-settings-card (Libraries) -->

    </div><!-- /.svf-settings-main -->

    <!-- ── Sidebar ──────────────────────────────────────────────── -->
    <div class="svf-settings-sidebar">

      <div class="svf-sidebar-box">
        <h3 class="sgdl-dev-section-heading">
          <?php echo esc_html__('-FROM THE DEVELOPER-', 'seljedrive-document-library-for-google-drive'); ?>
        </h3>

        <ul class="svf-doc-links">
          <li>
            <a href="https://seljenes.no/" target="_blank" rel="noopener noreferrer">
              <?php echo esc_html__('Developer webpage', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
          <li>
            <a href="#" id="sgdl-open-readme" class="sgdl-readme-link">
              <?php echo esc_html__('Documentation', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
        </ul>

        <h4 class="sgdl-sidebar-heading">
          <?php echo esc_html__('Other plugins', 'seljedrive-document-library-for-google-drive'); ?></h4>
        <ul class="svf-doc-links">
          <li>
            <a href="https://wordpress.org/plugins/seljedrive-document-library-for-google-drive/" target="_blank"
              rel="noopener noreferrer">
              <?php echo esc_html__('seljeDrive Document Library for Google Drive', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
          <li>
            <a href="https://wordpress.org/plugins/seljevisitorsflags/" target="_blank" rel="noopener noreferrer">
              <?php echo esc_html__('seljeVisitorsFlags', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
        </ul>

        <h4 class="sgdl-sidebar-heading">
          <?php echo esc_html__('Other software', 'seljedrive-document-library-for-google-drive'); ?></h4>
        <ul class="svf-doc-links">
          <li>
            <a href="https://play.google.com/store/apps/details?id=no.league4friends.app" target="_blank"
              rel="noopener noreferrer">
              <?php echo esc_html__('Leagues 4 Friends - Run any league or tournament with your friends or foes', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
          <li>
            <a href="https://stimeflow.org" target="_blank" rel="noopener noreferrer">
              <?php echo esc_html__('sTimeFlow - forensic timeline generator', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
          <li>
            <a href="https://skrivline.com" target="_blank" rel="noopener noreferrer">
              <?php echo esc_html__('skrivline - your notetaking app', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
        </ul>

        <h4 class="sgdl-sidebar-heading">
          <?php echo esc_html__('Contact', 'seljedrive-document-library-for-google-drive'); ?></h4>
        <ul class="svf-doc-links">
          <li>
            <a href="https://discord.gg/CAdgskTt6Q" target="_blank" rel="noopener noreferrer">
              <?php echo esc_html__('Discord', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
          <li>
            <a href="https://seljenes.no" target="_blank" rel="noopener noreferrer">
              <?php echo esc_html__('seljeSoft', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
        </ul>

        <h4 class="sgdl-sidebar-heading">
          <?php echo esc_html__('Visit our vacation homes', 'seljedrive-document-library-for-google-drive'); ?></h4>
        <ul class="svf-doc-links">
          <li>
            <a href="https://en.sansel.no" target="_blank" rel="noopener noreferrer">
              <?php echo esc_html__('Sansel Rental - your vacation homes in Norway and Spain', 'seljedrive-document-library-for-google-drive'); ?>
            </a>
          </li>
        </ul>

      </div><!-- /.svf-sidebar-box -->

    </div><!-- /.svf-settings-sidebar -->

  </div><!-- /.svf-settings-layout -->

</div><!-- /.wrap.svf-settings-page -->