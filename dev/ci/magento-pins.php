<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Prints Composer "--with" options that pin every magento/* package to the versions shipped with a
 * Magento release, including its security patches:
 *
 *     composer update -W $(php dev/ci/magento-pins.php 2.4.7)
 *
 * Remote storage is left out: the version in 2.4.7 needs a league/flysystem release that Composer
 * blocks for a security advisory, and this module does not use it.
 *
 * Without the pins Composer mixes releases, because modules accept any newer patch of each other.
 */
declare(strict_types=1);

$release = $argv[1] ?? '';
$url = 'https://mirror.mage-os.org/p2/magento/product-community-edition.json';
$json = file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 60]]));
$versions = json_decode((string)$json, true)['packages']['magento/product-community-edition'] ?? [];

// Composer metadata is minified: each entry only lists what changed since the previous one.
$package = [];
foreach ($versions as $changes) {
    foreach ($changes as $key => $value) {
        if ($value === '__unset') {
            unset($package[$key]);
        } else {
            $package[$key] = $value;
        }
    }
    if ($package['version'] === $release) {
        unset($package['require']['magento/module-remote-storage'], $package['require']['magento/module-aws-s3']);
        foreach ($package['require'] as $name => $version) {
            if (preg_match('#^magento/(framework|module-)#', $name) && preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                echo '--with ', $name, ':', $version, '.* ';
            }
        }
        exit(0);
    }
}

fwrite(STDERR, "Magento release '$release' was not found at $url\n");
exit(1);
