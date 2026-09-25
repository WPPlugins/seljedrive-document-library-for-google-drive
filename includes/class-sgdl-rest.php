<?php

if (!defined('ABSPATH')) {
    exit;
}

final class SGDL_Rest
{
    private SGDL_Library_Store $libraries;
    private SGDL_Drive $drive;

    public function __construct(SGDL_Library_Store $libraries, SGDL_Drive $drive)
    {
        $this->libraries = $libraries;
        $this->drive = $drive;
    }

    public function register_routes(): void
    {
        register_rest_route('sgdl/v1', '/library/(?P<id>[a-f0-9\-]{36})/children', [
            'methods' => 'GET',
            'callback' => [$this, 'children'],
            'permission_callback' => [$this, 'permission'],
            'args' => [
                'ref' => [
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route('sgdl/v1', '/library/(?P<id>[a-f0-9\-]{36})/search', [
            'methods' => 'GET',
            'callback' => [$this, 'search'],
            'permission_callback' => [$this, 'permission'],
            'args' => [
                'q' => [
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route('sgdl/v1', '/library/(?P<id>[a-f0-9\-]{36})/open', [
            'methods' => 'GET',
            'callback' => [$this, 'open'],
            'permission_callback' => [$this, 'permission'],
            'args' => [
                'ref' => [
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route('sgdl/v1', '/library/(?P<id>[a-f0-9\-]{36})/download', [
            'methods' => 'GET',
            'callback' => [$this, 'download'],
            'permission_callback' => [$this, 'permission'],
            'args' => [
                'ref' => [
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    private function check_rate_limit()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        if ($ip === '') {
            return true;
        }
        $key = 'sgdl_rl_' . md5($ip);
        $now = time();

        // Fixed one-minute window: the expiry must not be extended on every request,
        // otherwise steady browsing would never reset the counter.
        $window = get_transient($key);
        if (!is_array($window) || !isset($window['start'], $window['count']) || (int)$window['start'] + MINUTE_IN_SECONDS <= $now) {
            $window = ['start' => $now, 'count' => 0];
        }

        if ((int)$window['count'] >= 60) {
            return new WP_Error(
                'rate_limit_exceeded',
                __('Too many requests. Please try again later.', 'seljedrive-document-library-for-google-drive'),
                ['status' => 429]
            );
        }

        $window['count'] = (int)$window['count'] + 1;
        set_transient($key, $window, max(1, (int)$window['start'] + MINUTE_IN_SECONDS - $now));
        return true;
    }

    public function permission(WP_REST_Request $request)
    {
        $rate = $this->check_rate_limit();
        if (is_wp_error($rate)) {
            return $rate;
        }

        $id = (string)$request['id'];

        $library = $this->libraries->get($id);
        if (!$library) {
            return false;
        }

        if (!self::current_user_can_access_library($library)) {
            return false;
        }

        $mode = (string)($library['access_mode'] ?? 'public');
        if ($mode === 'public') {
            return true;
        }

        $nonce = (string)$request->get_header('X-WP-Nonce');
        return $nonce !== '' && wp_verify_nonce($nonce, 'wp_rest');
    }

    public static function current_user_can_access_library(array $library): bool
    {
        $mode = (string)($library['access_mode'] ?? 'public');
        if ($mode === 'public') {
            return true;
        }

        if ($mode === 'logged_in') {
            return is_user_logged_in();
        }

        if ($mode === 'roles') {
            if (!is_user_logged_in()) {
                return false;
            }
            $allowed = $library['allowed_roles'] ?? [];
            if (!is_array($allowed) || empty($allowed)) {
                return false;
            }
            $user = wp_get_current_user();
            $roles = is_array($user->roles) ? $user->roles : [];
            return (bool)array_intersect($allowed, $roles);
        }

        return false;
    }

    private function sign_ref(string $library_id, array $payload): string
    {
        $payload['libraryId'] = $library_id;
        $json = wp_json_encode($payload);
        if (!is_string($json)) {
            return '';
        }
        $b64 = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $b64, wp_salt('auth'));
        return $b64 . '.' . $sig;
    }

    private function verify_ref(string $library_id, string $ref): ?array
    {
        $parts = explode('.', $ref);
        if (count($parts) !== 2) {
            return null;
        }
        [$b64, $sig] = $parts;
        $expected = hash_hmac('sha256', $b64, wp_salt('auth'));
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $json = base64_decode(strtr($b64, '-_', '+/'), true);
        if ($json === false) {
            return null;
        }
        $payload = json_decode($json, true);
        if (!is_array($payload)) {
            return null;
        }

        $ref_library_id = (string)($payload['libraryId'] ?? '');
        if ($ref_library_id === '' || !hash_equals($library_id, $ref_library_id)) {
            return null;
        }

        return $payload;
    }

    private function get_root_folder(array $library): array
    {
        $cache_key = 'sgdl_root_' . md5($library['id'] . '|' . (string)($library['share_url'] ?? ''));
        $cached = (string)get_transient($cache_key);
        if ($cached !== '') {
            return ['folderId' => $cached];
        }

        $folder_id = $this->drive->extract_folder_id((string)($library['share_url'] ?? ''));
        if ($folder_id === '') {
            return ['error' => 'invalid_share_url'];
        }

        $status = $this->drive->public_folder_status($folder_id);
        if (!empty($status['error'])) {
            return ['error' => (string)$status['error'], 'detail' => $status['detail'] ?? null];
        }

        if (empty($status['isPublic'])) {
            return ['error' => 'folder_not_public'];
        }

        set_transient($cache_key, $folder_id, 5 * MINUTE_IN_SECONDS);
        return ['folderId' => $folder_id];
    }

    public function children(WP_REST_Request $request)
    {
        $id = (string)$request['id'];
        $library = $this->libraries->get($id);
        if (!$library) {
            return new WP_REST_Response(['error' => 'library_not_found'], 404);
        }
        $library['id'] = $id;

        $ref = (string)$request->get_param('ref');
        $folder_id = '';

        if ($ref !== '') {
            $payload = $this->verify_ref($id, $ref);
            if ($payload && !empty($payload['folderId'])) {
                $folder_id = (string)$payload['folderId'];
            }
        } else {
            $root = $this->get_root_folder($library);
            $folder_id = (string)($root['folderId'] ?? '');
        }

        if ($folder_id === '') {
            if (!isset($root)) {
                $root = $this->get_root_folder($library);
            }
            return new WP_REST_Response([
                'error' => 'invalid_root_folder',
                'reason' => (string)($root['error'] ?? 'unknown'),
                'detail' => $root['detail'] ?? null,
            ], 400);
        }

        $data = $this->drive->list_children($folder_id);
        if (!empty($data['error'])) {
            return new WP_REST_Response($data, 500);
        }

        $items = [];
        foreach (($data['files'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $mime = (string)($item['mimeType'] ?? '');
            $is_folder = $mime === 'application/vnd.google-apps.folder';

            $items[] = [
                'name' => (string)($item['name'] ?? ''),
                'isFolder' => $is_folder,
                'size' => (int)($item['size'] ?? 0),
                'modified' => (string)($item['modifiedTime'] ?? ''),
                'webUrl' => (string)($item['webViewLink'] ?? ''),
                'downloadUrl' => (string)($item['webContentLink'] ?? ''),
                'thumbnailUrl' => (string)($item['thumbnailLink'] ?? ''),
                'mimeType' => $mime,
                'ref' => $this->sign_ref($id, [
                    'fileId' => (string)($item['id'] ?? ''),
                    'mimeType' => $mime,
                    'folderId' => $is_folder ? (string)($item['id'] ?? '') : '',
                ]),
            ];
        }

        $allowed_exts = isset($library['allowed_exts']) && is_array($library['allowed_exts']) ? $library['allowed_exts'] : [];
        if (!empty($allowed_exts)) {
            $allowed_exts = array_map('strtolower', $allowed_exts);
            $items = array_values(array_filter($items, static function ($it) use ($allowed_exts) {
                if (!is_array($it)) {
                    return false;
                }
                if (!empty($it['isFolder'])) {
                    return true;
                }
                $mime = (string)($it['mimeType'] ?? '');
                if (strpos($mime, 'application/vnd.google-apps.') === 0) {
                    return true;
                }
                $name = (string)($it['name'] ?? '');
                $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
                if ($ext === '') {
                    return false;
                }
                return in_array($ext, $allowed_exts, true);
            }));
        }

        usort($items, static function ($a, $b) {
            if ($a['isFolder'] && !$b['isFolder']) {
                return -1;
            }
            if (!$a['isFolder'] && $b['isFolder']) {
                return 1;
            }
            return strcasecmp((string)$a['name'], (string)$b['name']);
        });

        return new WP_REST_Response(['items' => $items], 200);
    }

    public function search(WP_REST_Request $request)
    {
        $id = (string)$request['id'];
        $library = $this->libraries->get($id);
        if (!$library) {
            return new WP_REST_Response(['error' => 'library_not_found'], 404);
        }
        $library['id'] = $id;

        $q = sanitize_text_field((string)$request->get_param('q'));
        if ($q === '') {
            return new WP_REST_Response(['items' => []], 200);
        }

        $root = $this->get_root_folder($library);
        $folder_id = (string)($root['folderId'] ?? '');
        if ($folder_id === '') {
            return new WP_REST_Response([
                'error' => 'invalid_root_folder',
                'reason' => (string)($root['error'] ?? 'unknown'),
                'detail' => $root['detail'] ?? null,
            ], 400);
        }

        $data = $this->drive->search_in_folder($folder_id, $q, true);
        if (!empty($data['error'])) {
            return new WP_REST_Response($data, 500);
        }

        $items = [];
        foreach (($data['files'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $mime = (string)($item['mimeType'] ?? '');
            $is_folder = $mime === 'application/vnd.google-apps.folder';

            $items[] = [
                'name' => (string)($item['name'] ?? ''),
                'isFolder' => $is_folder,
                'size' => (int)($item['size'] ?? 0),
                'modified' => (string)($item['modifiedTime'] ?? ''),
                'webUrl' => (string)($item['webViewLink'] ?? ''),
                'downloadUrl' => (string)($item['webContentLink'] ?? ''),
                'thumbnailUrl' => (string)($item['thumbnailLink'] ?? ''),
                'mimeType' => $mime,
                'ref' => $this->sign_ref($id, [
                    'fileId' => (string)($item['id'] ?? ''),
                    'mimeType' => $mime,
                    'folderId' => $is_folder ? (string)($item['id'] ?? '') : '',
                ]),
            ];
        }

        $allowed_exts = isset($library['allowed_exts']) && is_array($library['allowed_exts']) ? $library['allowed_exts'] : [];
        if (!empty($allowed_exts)) {
            $allowed_exts = array_map('strtolower', $allowed_exts);
            $items = array_values(array_filter($items, static function ($it) use ($allowed_exts) {
                if (!is_array($it)) {
                    return false;
                }
                if (!empty($it['isFolder'])) {
                    return true;
                }
                $mime = (string)($it['mimeType'] ?? '');
                if (strpos($mime, 'application/vnd.google-apps.') === 0) {
                    return true;
                }
                $name = (string)($it['name'] ?? '');
                $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
                if ($ext === '') {
                    return false;
                }
                return in_array($ext, $allowed_exts, true);
            }));
        }

        return new WP_REST_Response(['items' => $items], 200);
    }

    public function open(WP_REST_Request $request)
    {
        $id = (string)$request['id'];
        $library = $this->libraries->get($id);
        if (!$library) {
            return new WP_REST_Response(['error' => 'library_not_found'], 404);
        }

        if (!empty($library['hide_open'])) {
            return new WP_REST_Response(['error' => 'open_disabled'], 403);
        }

        $ref = (string)$request->get_param('ref');
        $payload = $this->verify_ref($id, $ref);
        if (!$payload || empty($payload['fileId'])) {
            return new WP_REST_Response(['error' => 'invalid_ref'], 400);
        }

        $item = $this->drive->get_item((string)$payload['fileId']);
        if (!empty($item['error'])) {
            return new WP_REST_Response($item, 500);
        }

        $web = (string)($item['webViewLink'] ?? '');
        if ($web === '') {
            return new WP_REST_Response(['error' => 'no_web_url'], 400);
        }

        return new WP_REST_Response(['redirect' => $web], 200);
    }

    public function download(WP_REST_Request $request)
    {
        $id = (string)$request['id'];
        $library = $this->libraries->get($id);
        if (!$library) {
            return new WP_REST_Response(['error' => 'library_not_found'], 404);
        }

        if (!empty($library['hide_download'])) {
            return new WP_REST_Response(['error' => 'download_disabled'], 403);
        }

        $ref = (string)$request->get_param('ref');
        $payload = $this->verify_ref($id, $ref);
        if (!$payload || empty($payload['fileId'])) {
            return new WP_REST_Response(['error' => 'invalid_ref'], 400);
        }

        $file_id = (string)$payload['fileId'];
        $mime = (string)($payload['mimeType'] ?? '');
        $url = $this->drive->public_download_url($file_id, $mime);

        return new WP_REST_Response(['redirect' => $url], 200);
    }
}
