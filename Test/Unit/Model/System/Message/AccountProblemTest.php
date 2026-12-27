<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\System\Message;

use Dutify\LandedCost\Model\Calculation\Calculator;
use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\System\Message\AccountProblem;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Escaper;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class AccountProblemTest extends TestCase
{
    /**
     * Store 1 is switched off, stores 2 and 3 use different accounts.
     *
     * @param array<string, string> $problems Problem by account
     */
    private function message(array $problems): AccountProblem
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(
            static fn ($key) => $problems[str_replace(Calculator::ACCOUNT_PROBLEM_KEY, '', $key)] ?? false
        );
        $config = $this->createMock(Config::class);
        $config->method('getAccountId')->willReturnCallback(static fn ($storeId) => 'account' . $storeId);
        $config->method('isActive')->willReturnCallback(static fn ($storeId) => $storeId !== 1);
        $stores = array_map(function (int $id) {
            $store = $this->createMock(StoreInterface::class);
            $store->method('getId')->willReturn($id);

            return $store;
        }, [1, 2, 3]);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);
        $escaper = $this->createMock(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(static fn ($text) => htmlspecialchars((string)$text));

        return new AccountProblem($cache, $config, $storeManager, $escaper);
    }

    public function testStaysHiddenWithoutProblems(): void
    {
        $this->assertFalse($this->message([])->isDisplayed());
        $this->assertFalse($this->message(['account1' => 'No credits'])->isDisplayed(), 'The store is switched off');
    }

    public function testShowsTheProblemOfAnyActiveStore(): void
    {
        $message = $this->message(['account3' => 'No <b>credits</b>']);

        $this->assertTrue($message->isDisplayed());
        $this->assertStringContainsString('No &lt;b&gt;credits', $message->getText());
        $this->assertNotSame(
            $message->getIdentity(),
            $this->message(['account3' => 'Unknown key'])->getIdentity(),
            'A new problem must show again after the old one was dismissed'
        );
    }
}
