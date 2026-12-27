<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model;

use Dutify\LandedCost\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ConfigTest extends TestCase
{
    /**
     * @param array<string, mixed> $values
     */
    private function config(array $values): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope, $code) use ($values) {
                $this->assertSame(['store', 3], [$scope, $code], 'Settings must be read for the given store');

                return $values[$path] ?? null;
            }
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path) => (bool)($values[$path] ?? false)
        );

        return new Config($scopeConfig, new Json());
    }

    public function testIsActiveNeedsTheSwitchAndAKey(): void
    {
        $this->assertFalse($this->config([])->isActive(3));
        $this->assertFalse($this->config(['dutify/general/enabled' => '1'])->isActive(3));
        $this->assertFalse($this->config(['dutify/general/api_key' => 'k'])->isActive(3));
        $this->assertTrue(
            $this->config(['dutify/general/enabled' => '1', 'dutify/general/api_key' => ' k '])->isActive(3)
        );
    }

    public function testShipFromCountryFallsBackToShippingOrigin(): void
    {
        $origin = ['shipping/origin/country_id' => 'us'];
        $this->assertSame('US', $this->config($origin)->getShipFromCountry(3));
        $this->assertSame(
            'DE',
            $this->config($origin + ['dutify/calculation/ship_from_country' => 'DE'])->getShipFromCountry(3)
        );
    }

    public function testDestinationRestriction(): void
    {
        $this->assertTrue($this->config([])->isDestinationAllowed('CA', 3));

        $restricted = ['dutify/calculation/restrict_destinations' => '1'];
        $this->assertFalse($this->config($restricted)->isDestinationAllowed('CA', 3));

        $config = $this->config($restricted + ['dutify/calculation/allowed_countries' => 'AU,CA']);
        $this->assertTrue($config->isDestinationAllowed('ca', 3));
        $this->assertFalse($config->isDestinationAllowed('GB', 3));
    }

    public function testWithinEuUsesMagentosCountryList(): void
    {
        $config = $this->config(['general/country/eu_countries' => 'DE,FR,IE']);
        $this->assertTrue($config->isWithinEu('DE', 'FR', 3));
        $this->assertFalse($config->isWithinEu('DE', 'GB', 3));
        $this->assertFalse($config->isWithinEu('GB', 'DE', 3));
    }

    public function testAccountIdDependsOnKeyAndServer(): void
    {
        $base = ['dutify/general/api_base_url' => 'https://a.test', 'dutify/general/api_key' => 'secret'];
        $id = $this->config($base)->getAccountId(3);

        $this->assertStringNotContainsString('secret', $id);
        $this->assertSame($id, $this->config($base)->getAccountId(3));
        $this->assertNotSame($id, $this->config(['dutify/general/api_key' => 'other'] + $base)->getAccountId(3));
    }

    #[DataProvider('transportModes')]
    public function testTransportMode(?string $map, string $method, string $expected): void
    {
        $config = $this->config([
            'dutify/calculation/transport_mode_map' => $map,
            'dutify/calculation/default_transport_mode' => 'courier',
        ]);

        $this->assertSame($expected, $config->getTransportMode($method, 3));
    }

    /**
     * @return array<string, array{?string, string, string}>
     */
    public static function transportModes(): array
    {
        $map = '{"_1":{"carrier":"my_express","mode":"freight"},"_2":{"carrier":"my","mode":"postal"},"__empty":""}';

        return [
            'no map' => [null, 'flatrate_flatrate', 'courier'],
            'broken map' => ['{oops', 'flatrate_flatrate', 'courier'],
            'unlisted carrier' => [$map, 'flatrate_flatrate', 'courier'],
            'listed carrier' => [$map, 'my_ground', 'postal'],
            'carrier code with an underscore' => [$map, 'my_express_air', 'freight'],
            'carrier that only shares a prefix' => [$map, 'mypost_ground', 'courier'],
            'no method yet' => [$map, '', 'courier'],
        ];
    }

    public function testLabelsFallBackWhenBlank(): void
    {
        $config = $this->config(['dutify/checkout/duty_label' => '  ']);
        $this->assertSame('Import duties & taxes', $config->getDutyLabel(3));
        $this->assertSame('', $config->getHandlingLabel(3));
        $this->assertSame('Import duties & taxes (payable on delivery)', $config->getDduLabel(3));
    }

    public function testModeAndFailureAction(): void
    {
        $this->assertFalse($this->config([])->isDdu(3));
        $this->assertTrue($this->config(['dutify/checkout/mode' => 'ddu'])->isDdu(3));
        $this->assertFalse($this->config(['dutify/checkout/on_failure' => 'allow'])->isCheckoutBlockedOnFailure(3));
        $this->assertTrue($this->config(['dutify/checkout/on_failure' => 'block'])->isCheckoutBlockedOnFailure(3));
    }

    public function testBaseUrlHasNoTrailingSlash(): void
    {
        $config = $this->config(['dutify/general/api_base_url' => 'https://dutify.com/']);
        $this->assertSame('https://dutify.com', $config->getApiBaseUrl(3));
    }
}
