<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Tenant and audit data are intentionally retained on uninstall. A separately
// authorized data-erasure workflow will be introduced with privacy tooling.
delete_option('stoqenta_schema_version');
