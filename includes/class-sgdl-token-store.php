<?php

if (!defined('ABSPATH')) {
    exit;
}

final class SGDL_Token_Store
{
    private SGDL_Crypto $crypto;

    public function __construct(SGDL_Crypto $crypto)
    {
        $this->crypto = $crypto;
    }

    public function get(): ?array
    {
        $enc = (string)get_option(SGDL_OPTIONS_TOKEN, '');
        if ($enc === '') {
            return null;
        }
        $json = $this->crypto->decrypt($enc);
        if ($json === '') {
            return null;
        }
        $data = json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    public function set(array $token): void
    {
        $json = wp_json_encode($token);
        if (!is_string($json)) {
            return;
        }
        $enc = $this->crypto->encrypt($json);
        if ($enc === '') {
            return;
        }
        update_option(SGDL_OPTIONS_TOKEN, $enc, false);
    }

    public function clear(): void
    {
        delete_option(SGDL_OPTIONS_TOKEN);
    }
}
