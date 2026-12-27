<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

// Settings for Magento's integration test framework. Copy to dev/tests/integration/etc/ of a Magento
// installation. The database named here is dropped and recreated on every run.
$env = static fn (string $name, string $default): string => getenv($name) ?: $default;

return [
    'db-host' => $env('TESTS_DB_HOST', '127.0.0.1'),
    'db-user' => $env('TESTS_DB_USER', 'root'),
    'db-password' => $env('TESTS_DB_PASSWORD', 'magento'),
    'db-name' => $env('TESTS_DB_NAME', 'magento_integration_tests'),
    'db-prefix' => '',
    'backend-frontname' => 'backend',
    'search-engine' => 'opensearch',
    'opensearch-host' => $env('TESTS_OPENSEARCH_HOST', '127.0.0.1'),
    'opensearch-port' => 9200,
    'opensearch-index-prefix' => 'dutify_integration_tests',
    'admin-user' => \Magento\TestFramework\Bootstrap::ADMIN_NAME,
    'admin-password' => \Magento\TestFramework\Bootstrap::ADMIN_PASSWORD,
    'admin-email' => \Magento\TestFramework\Bootstrap::ADMIN_EMAIL,
    'admin-firstname' => \Magento\TestFramework\Bootstrap::ADMIN_FIRSTNAME,
    'admin-lastname' => \Magento\TestFramework\Bootstrap::ADMIN_LASTNAME,
    'consumers-wait-for-messages' => '0',
] + array_filter(['disable-modules' => $env('TESTS_DISABLE_MODULES', '')]);
