<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Block\Adminhtml\System\Config;

use Dutify\LandedCost\Model\Api\ApiException;
use Dutify\LandedCost\Model\Api\Client;
use Dutify\LandedCost\Model\Cache\Type\LandedCost as LandedCostCache;
use Dutify\LandedCost\Model\Config;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Phrase;
use Magento\Store\Model\ScopeInterface;

/**
 * Shows the landed cost credits left in the current billing period.
 */
class Usage extends Field
{
    private const CACHE_LIFETIME = 120;

    /**
     * @param Context $context
     * @param Client $client
     * @param LandedCostCache $cache
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Client $client,
        private readonly LandedCostCache $cache,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        return '<span id="' . $this->escapeHtmlAttr($element->getHtmlId()) . '">'
            . $this->escapeHtml((string)$this->getSummary()) . '</span>';
    }

    /**
     * Describe the usage for the scope being edited.
     *
     * @return Phrase|string
     */
    private function getSummary(): Phrase|string
    {
        $apiKey = trim((string)$this->getScopedValue(Config::XML_PATH_API_KEY));
        if ($apiKey === '') {
            return __('Save an API key to see your usage.');
        }

        $baseUrl = (string)$this->getScopedValue(Config::XML_PATH_API_BASE_URL);
        $cacheKey = 'dutify_usage_' . hash('sha256', $baseUrl . '|' . $apiKey);
        $cached = $this->cache->load($cacheKey);
        if ($cached) {
            return (string)$cached;
        }

        try {
            $usage = $this->client->getUsage($apiKey, $baseUrl);
        } catch (ApiException $e) {
            return $e->getMessage();
        }

        $summary = (string)__(
            '%1 of %2 landed cost calculations used, %3 left',
            $usage['used'],
            $usage['allowance'],
            $usage['remaining']
        );
        $this->cache->save($summary, $cacheKey, [], self::CACHE_LIFETIME);

        return $summary;
    }

    /**
     * Read a setting for the scope selected at the top of the page.
     *
     * @param string $path
     * @return mixed
     */
    private function getScopedValue(string $path): mixed
    {
        $website = $this->getRequest()->getParam('website');
        $store = $this->getRequest()->getParam('store');

        return match (true) {
            (bool)$store => $this->_scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $store),
            (bool)$website => $this->_scopeConfig->getValue($path, ScopeInterface::SCOPE_WEBSITE, $website),
            default => $this->_scopeConfig->getValue($path),
        };
    }
}
