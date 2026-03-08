<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('sgdl_client_id');
delete_option('sgdl_client_secret');
delete_option('sgdl_token');
delete_option('sgdl_libraries');

// Best-effort cleanup for legacy oauth state transient.
delete_transient('sgdl_oauth_state');
