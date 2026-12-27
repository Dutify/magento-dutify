<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

use Magento\Framework\Code\Generator\Io;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\Renderer\Placeholder;
use Magento\Framework\TestFramework\Unit\Autoloader\ExtensionAttributesInterfaceGenerator;
use Magento\Framework\TestFramework\Unit\Autoloader\FactoryGenerator;
use Magento\Framework\TestFramework\Unit\Autoloader\GeneratedClassesAutoloader;

// Bootstrap for running the unit tests from this repository, outside a Magento installation.
$vendorDir = getenv('COMPOSER_VENDOR_DIR') ?: dirname(__DIR__, 2) . '/vendor';
require_once $vendorDir . '/autoload.php';

if (!function_exists('__')) {
    require_once $vendorDir . '/magento/framework/Phrase/__.php';
}
Phrase::setRenderer(new Placeholder());

// Magento generates factories and extension interfaces at runtime.
$generatedDir = sys_get_temp_dir() . '/dutify-unit-' . hash('crc32b', $vendorDir);
spl_autoload_register([
    new GeneratedClassesAutoloader(
        [new ExtensionAttributesInterfaceGenerator(), new FactoryGenerator()],
        new Io(new File(), $generatedDir)
    ),
    'load',
]);
