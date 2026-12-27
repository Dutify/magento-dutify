<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\System\Message;

use Dutify\LandedCost\Model\Calculation\Calculator;
use Dutify\LandedCost\Model\Config;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Notification\MessageInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Admin notice for problems only the merchant can solve, such as a revoked key or no credits.
 */
class AccountProblem implements MessageInterface
{
    /**
     * @var string|null
     */
    private ?string $problem = null;

    /**
     * @param CacheInterface $cache
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param Escaper $escaper
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getIdentity()
    {
        return hash('sha256', 'dutify_account_problem' . $this->getProblem());
    }

    /**
     * @inheritdoc
     */
    public function isDisplayed()
    {
        return $this->getProblem() !== '';
    }

    /**
     * @inheritdoc
     */
    public function getText()
    {
        return (string)__(
            'Dutify could not calculate import duties for recent orders. %1',
            $this->escaper->escapeHtml($this->getProblem())
        );
    }

    /**
     * @inheritdoc
     */
    public function getSeverity()
    {
        return self::SEVERITY_MAJOR;
    }

    /**
     * Problem of the first affected store, or an empty string.
     *
     * @return string
     */
    private function getProblem(): string
    {
        if ($this->problem === null) {
            $this->problem = '';
            $checked = [];
            foreach ($this->storeManager->getStores() as $store) {
                $storeId = (int)$store->getId();
                $key = Calculator::ACCOUNT_PROBLEM_KEY . $this->config->getAccountId($storeId);
                if (isset($checked[$key]) || !$this->config->isActive($storeId)) {
                    continue;
                }
                $checked[$key] = true;
                $problem = (string)$this->cache->load($key);
                if ($problem !== '') {
                    $this->problem = $problem;
                    break;
                }
            }
        }

        return $this->problem;
    }
}
