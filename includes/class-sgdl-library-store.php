<?php

if (!defined('ABSPATH')) {
    exit;
}

final class SGDL_Library_Store
{
    public function all(): array
    {
        $libraries = get_option(SGDL_OPTIONS_LIBRARIES, []);
        return is_array($libraries) ? $libraries : [];
    }

    public function get(string $id): ?array
    {
        $libraries = $this->all();
        if (!isset($libraries[$id]) || !is_array($libraries[$id])) {
            return null;
        }
        $lib = $libraries[$id];
        $lib['id'] = $id;
        return $lib;
    }

    public function upsert(string $id, array $library): void
    {
        $libraries = $this->all();
        $libraries[$id] = $library;
        update_option(SGDL_OPTIONS_LIBRARIES, $libraries, false);
    }

    public function delete(string $id): void
    {
        $libraries = $this->all();
        if (isset($libraries[$id]) && is_array($libraries[$id])) {
            $cache_key = 'sgdl_root_' . md5($id . '|' . (string)($libraries[$id]['share_url'] ?? ''));
            delete_transient($cache_key);
        }
        unset($libraries[$id]);
        update_option(SGDL_OPTIONS_LIBRARIES, $libraries, false);
    }

    public function new_id(): string
    {
        return wp_generate_uuid4();
    }
}
