<?php

if (!defined('ABSPATH')) {
    exit;
}

final class SGDL_Drive
{
    private const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const DRIVE_BASE = 'https://www.googleapis.com/drive/v3';

    private SGDL_Token_Store $token_store;
    private SGDL_Crypto $crypto;

    public function __construct(SGDL_Token_Store $token_store, SGDL_Crypto $crypto)
    {
        $this->token_store = $token_store;
        $this->crypto = $crypto;
    }

    private function get_client_secret(): string
    {
        $raw = (string)get_option(SGDL_OPTIONS_CLIENT_SECRET, '');
        if (strpos($raw, 'sgdl_enc:') === 0) {
            return $this->crypto->decrypt(substr($raw, 9));
        }
        return $raw;
    }

    public function authorize_url(string $redirect_uri, string $state): string
    {
        $client_id = (string)get_option(SGDL_OPTIONS_CLIENT_ID, '');
        $scope = 'https://www.googleapis.com/auth/drive.readonly';

        $params = [
            'client_id' => $client_id,
            'redirect_uri' => $redirect_uri,
            'response_type' => 'code',
            'scope' => $scope,
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent select_account',
            'state' => $state,
        ];

        return self::AUTHORIZE_URL . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange_code(string $code, string $redirect_uri): array
    {
        $client_id = (string)get_option(SGDL_OPTIONS_CLIENT_ID, '');
        $client_secret = $this->get_client_secret();

        $resp = wp_remote_post(self::TOKEN_URL, [
            'timeout' => 20,
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
            'body' => [
                'code' => $code,
                'client_id' => $client_id,
                'client_secret' => $client_secret,
                'redirect_uri' => $redirect_uri,
                'grant_type' => 'authorization_code',
            ],
        ]);

        return $this->parse_token_response($resp);
    }

    public function refresh(): ?array
    {
        $token = $this->token_store->get();
        if (!$token || empty($token['refresh_token'])) {
            return null;
        }

        $client_id = (string)get_option(SGDL_OPTIONS_CLIENT_ID, '');
        $client_secret = $this->get_client_secret();

        $resp = wp_remote_post(self::TOKEN_URL, [
            'timeout' => 20,
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
            'body' => [
                'client_id' => $client_id,
                'client_secret' => $client_secret,
                'refresh_token' => (string)$token['refresh_token'],
                'grant_type' => 'refresh_token',
            ],
        ]);

        $new = $this->parse_token_response($resp);
        if (!empty($new['access_token'])) {
            if (empty($new['refresh_token'])) {
                $new['refresh_token'] = $token['refresh_token'];
            }
            $this->token_store->set($new);
            return $new;
        }

        return null;
    }

    private function get_access_token(): ?string
    {
        $token = $this->token_store->get();
        if (!$token || empty($token['access_token'])) {
            return null;
        }

        if (!empty($token['expires_at']) && ((int)$token['expires_at'] - 60) < time()) {
            $refreshed = $this->refresh();
            if ($refreshed && !empty($refreshed['access_token'])) {
                return (string)$refreshed['access_token'];
            }
        }

        return (string)$token['access_token'];
    }

    public function request(string $method, string $path, array $query = []): array
    {
        $access_token = $this->get_access_token();
        if (!$access_token) {
            return ['error' => 'not_connected'];
        }

        $url = self::DRIVE_BASE . $path;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $resp = wp_remote_request($url, [
            'method' => $method,
            'timeout' => 20,
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Accept' => 'application/json',
            ],
        ]);

        if (is_wp_error($resp)) {
            return ['error' => 'http_error', 'message' => $resp->get_error_message()];
        }

        $code = (int)wp_remote_retrieve_response_code($resp);
        $body = (string)wp_remote_retrieve_body($resp);
        $data = json_decode($body, true);

        if ($code >= 400) {
            return ['error' => 'drive_error', 'status' => $code, 'body' => $data ?: $body];
        }

        return is_array($data) ? $data : [];
    }

    public function extract_folder_id(string $share_url): string
    {
        $url = trim($share_url);
        if ($url === '') {
            return '';
        }

        if (preg_match('~drive\.google\.com/drive/(?:u/\d+/)?folders/([a-zA-Z0-9_-]+)~', $url, $m)) {
            return (string)$m[1];
        }

        if (preg_match('~[\?&]id=([a-zA-Z0-9_-]+)~', $url, $m)) {
            return (string)$m[1];
        }

        if (preg_match('~folders/([a-zA-Z0-9_-]+)~', $url, $m)) {
            return (string)$m[1];
        }

        return '';
    }

    public function get_item(string $file_id): array
    {
        return $this->request('GET', '/files/' . rawurlencode($file_id), [
            'fields' => 'id,name,mimeType,modifiedTime,size,webViewLink,webContentLink',
            'supportsAllDrives' => 'true',
        ]);
    }

    public function is_public_folder(string $folder_id): bool
    {
        $status = $this->public_folder_status($folder_id);
        return !empty($status['isPublic']);
    }

    public function public_folder_status(string $folder_id): array
    {
        $data = $this->request('GET', '/files/' . rawurlencode($folder_id) . '/permissions', [
            'fields' => 'permissions(type,role)',
            'supportsAllDrives' => 'true',
        ]);

        if (!empty($data['error'])) {
            return ['error' => 'permission_check_failed', 'detail' => $data];
        }

        foreach (($data['permissions'] ?? []) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $type = (string)($p['type'] ?? '');
            $role = (string)($p['role'] ?? '');
            if ($type === 'anyone' && in_array($role, ['reader', 'commenter', 'writer'], true)) {
                return ['isPublic' => true];
            }
        }

        return ['isPublic' => false];
    }

    public function list_children(string $folder_id): array
    {
        $q = sprintf("'%s' in parents and trashed=false", str_replace("'", "\\'", $folder_id));
        $fields = 'nextPageToken,files(id,name,mimeType,modifiedTime,size,webViewLink,webContentLink,thumbnailLink,iconLink)';
        $all_files = [];
        $page_token = null;
        $page_limit = 10; // cap at 2 000 files

        do {
            $params = [
                'q' => $q,
                'pageSize' => 200,
                'fields' => $fields,
                'orderBy' => 'folder,name',
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
            ];
            if ($page_token !== null) {
                $params['pageToken'] = $page_token;
            }
            $data = $this->request('GET', '/files', $params);
            if (!empty($data['error'])) {
                return $data;
            }
            foreach (($data['files'] ?? []) as $file) {
                $all_files[] = $file;
            }
            $page_token = isset($data['nextPageToken']) ? (string)$data['nextPageToken'] : null;
            $page_limit--;
        } while ($page_token !== null && $page_limit > 0);

        return ['files' => $all_files];
    }

    public function search_in_folder(string $folder_id, string $term, bool $use_full_text = true): array
    {
        $term = trim($term);
        if ($term === '') {
            return ['files' => []];
        }

        $safe = str_replace("'", "\\'", $term);
        if ($use_full_text) {
            $q = sprintf("trashed=false and '%s' in parents and (name contains '%s' or fullText contains '%s')", str_replace("'", "\\'", $folder_id), $safe, $safe);
        } else {
            $q = sprintf("trashed=false and '%s' in parents and name contains '%s'", str_replace("'", "\\'", $folder_id), $safe);
        }

        return $this->request('GET', '/files', [
            'q' => $q,
            'pageSize' => 200,
            'fields' => 'files(id,name,mimeType,modifiedTime,size,webViewLink,webContentLink,thumbnailLink,iconLink)',
            'supportsAllDrives' => 'true',
            'includeItemsFromAllDrives' => 'true',
        ]);
    }

    public function public_download_url(string $file_id, string $mime_type): string
    {
        $mime_type = (string)$mime_type;

        if ($mime_type === 'application/vnd.google-apps.document') {
            return 'https://docs.google.com/document/d/' . rawurlencode($file_id) . '/export?format=pdf';
        }
        if ($mime_type === 'application/vnd.google-apps.spreadsheet') {
            return 'https://docs.google.com/spreadsheets/d/' . rawurlencode($file_id) . '/export?format=pdf';
        }
        if ($mime_type === 'application/vnd.google-apps.presentation') {
            return 'https://docs.google.com/presentation/d/' . rawurlencode($file_id) . '/export/pdf';
        }

        return 'https://drive.google.com/uc?export=download&id=' . rawurlencode($file_id);
    }

    private function parse_token_response($resp): array
    {
        if (is_wp_error($resp)) {
            return ['error' => 'http_error', 'message' => $resp->get_error_message()];
        }

        $code = (int)wp_remote_retrieve_response_code($resp);
        $body = (string)wp_remote_retrieve_body($resp);
        $data = json_decode($body, true);

        if ($code >= 400 || !is_array($data)) {
            return ['error' => 'token_error', 'status' => $code, 'body' => $data ?: $body];
        }

        return [
            'access_token' => (string)($data['access_token'] ?? ''),
            'refresh_token' => (string)($data['refresh_token'] ?? ''),
            'expires_at' => time() + (int)($data['expires_in'] ?? 0),
            'scope' => (string)($data['scope'] ?? ''),
            'token_type' => (string)($data['token_type'] ?? ''),
        ];
    }
}
