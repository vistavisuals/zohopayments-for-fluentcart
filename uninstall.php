<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

function zpfc_purge_site_data(): void {
    global $wpdb;

    // Only delete the exact gateway settings option owned by this plugin.
    $owned_option = 'fluent_cart_payment_settings_zoho_payments';
    delete_option($owned_option);
    delete_site_option($owned_option);

    $zpfc_like           = $wpdb->esc_like('zpfc_') . '%';
    $transient_like      = $wpdb->esc_like('_transient_zpfc_') . '%';
    $transient_tout_like = $wpdb->esc_like('_transient_timeout_zpfc_') . '%';

    // Remove only exact plugin-owned keys from FluentCart's meta table if it exists.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin uninstall cleanup.
    $fct_meta_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'fct_meta'));
    if ($fct_meta_exists === $wpdb->prefix . 'fct_meta') {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin uninstall cleanup.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}fct_meta WHERE object_type = %s AND (meta_key = %s OR meta_key LIKE %s)",
                'option',
                $owned_option,
                $zpfc_like
            )
        );
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin uninstall cleanup.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
            $zpfc_like,
            $transient_like,
            $transient_tout_like
        )
    );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin uninstall cleanup.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $zpfc_like));

    if (function_exists('wp_cache_flush')) wp_cache_flush();
}

zpfc_purge_site_data();

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $zpfc_blog_id) {
        switch_to_blog((int)$zpfc_blog_id);
        zpfc_purge_site_data();
        restore_current_blog();
    }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin uninstall cleanup.
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s",
        $wpdb->esc_like('zpfc_') . '%',
        $wpdb->esc_like('_site_transient_zpfc_') . '%',
        $wpdb->esc_like('_site_transient_timeout_zpfc_') . '%'
    ));
}
