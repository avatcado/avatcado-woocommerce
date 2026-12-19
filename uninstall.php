<?php

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

// Retain order history under the merchant's existing WooCommerce retention policy.
delete_option('woocommerce_avatcado_settings');
