<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Order;

use Dutify\LandedCost\Model\Order\ChangedTotalGuard;
use Dutify\LandedCost\Model\Order\DutiesException;
use Dutify\LandedCost\Test\Unit\ItemBuilderTrait;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Model\Quote\Address;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ChangedTotalGuardTest extends TestCase
{
    use ItemBuilderTrait;

    /**
     * @var array<string, string>
     */
    private array $cached = [];

    private ChangedTotalGuard $guard;

    protected function setUp(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn ($id) => $this->cached[$id] ?? false);
        $cache->method('save')->willReturnCallback(function ($data, $id) {
            $this->cached[$id] = $data;

            return true;
        });
        $priceCurrency = $this->createMock(PriceCurrencyInterface::class);
        $priceCurrency->method('format')->willReturnCallback(static fn ($amount) => sprintf('$%.2F', $amount));
        $this->guard = new ChangedTotalGuard($cache, $priceCurrency);
    }

    private function shippingAddress(int $id, float $amount): Address
    {
        return $this->address(['id' => $id, 'dutify_amount' => $amount, 'dutify_handling_amount' => 3]);
    }

    private function isRefused(Address $address): bool
    {
        try {
            $this->guard->check($this->quote(), $address);

            return false;
        } catch (DutiesException $e) {
            $amount = $address->getData('dutify_amount') + 3;
            $this->assertStringContainsString(sprintf('$%.2F', $amount), $e->getMessage());

            return true;
        }
    }

    public function testRefusesAChangedAddressOnce(): void
    {
        $address = $this->shippingAddress(5, 31);
        $this->assertFalse($this->isRefused($address), 'Nothing changed yet');

        $this->guard->markChanged($address);
        $this->assertTrue($this->isRefused($address));
        $this->assertFalse($this->isRefused($address), 'The shopper has now seen this amount');
    }

    public function testRefusesAgainForAnotherAmount(): void
    {
        $address = $this->shippingAddress(5, 31);
        $this->guard->markChanged($address);
        $this->assertTrue($this->isRefused($address));

        $address->setData('dutify_amount', 50);
        $this->assertTrue($this->isRefused($address));
    }

    public function testOnlyConcernsTheChangedAddress(): void
    {
        $this->guard->markChanged($this->shippingAddress(5, 31));
        $this->assertFalse($this->isRefused($this->shippingAddress(6, 31)));
    }

    public function testForgetsChangesAfterTheRequest(): void
    {
        $address = $this->shippingAddress(5, 31);
        $this->guard->markChanged($address);
        $this->guard->_resetState();

        $this->assertFalse($this->isRefused($address));
    }
}
