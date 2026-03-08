<?php

if (!defined('ABSPATH')) {
    exit;
}

final class SGDL_Crypto
{
    private function key(): string
    {
        $material = (string)wp_salt('auth') . '|' . (string)wp_salt('secure_auth');
        return hash('sha256', $material, true);
    }

    public function encrypt(string $plaintext): string
    {
        $iv_len = openssl_cipher_iv_length('aes-256-cbc');
        $iv = random_bytes($iv_len);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-cbc', $this->key(), OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            return '';
        }
        return base64_encode($iv . $ciphertext);
    }

    public function decrypt(string $payload): string
    {
        $raw = base64_decode($payload, true);
        if ($raw === false) {
            return '';
        }

        $iv_len = openssl_cipher_iv_length('aes-256-cbc');
        if (strlen($raw) <= $iv_len) {
            return '';
        }

        $iv = substr($raw, 0, $iv_len);
        $ciphertext = substr($raw, $iv_len);

        $plaintext = openssl_decrypt($ciphertext, 'aes-256-cbc', $this->key(), OPENSSL_RAW_DATA, $iv);
        return $plaintext === false ? '' : $plaintext;
    }
}
