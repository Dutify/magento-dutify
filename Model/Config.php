<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Shipping\Model\Config as ShippingConfig;
use Magento\Store\Model\ScopeInterface;

/**
 * Typed access to the Dutify settings. Every method takes the store the value is needed for.
 */
class Config
{
    public const MODULE_VERSION = '1.0.0';

    public const MODE_DDP = 'ddp';
    public const MODE_DDU = 'ddu';

    public const ON_FAILURE_ALLOW = 'allow';
    public const ON_FAILURE_BLOCK = 'block';

    public const XML_PATH_API_KEY = 'dutify/general/api_key';
    public const XML_PATH_API_BASE_URL = 'dutify/general/api_base_url';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param Json $json
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Json $json
    ) {
    }

    /**
     * Whether the module is switched on and has an API key.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isActive(?int $storeId = null): bool
    {
        return $this->flag('dutify/general/enabled', $storeId) && $this->getApiKey($storeId) !== '';
    }

    /**
     * API key, or an empty string. Magento decrypts it because of the backend model in config.xml.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiKey(?int $storeId = null): string
    {
        return $this->value(self::XML_PATH_API_KEY, $storeId);
    }

    /**
     * Dutify base URL without a trailing slash.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiBaseUrl(?int $storeId = null): string
    {
        return rtrim($this->value(self::XML_PATH_API_BASE_URL, $storeId), '/');
    }

    /**
     * Country the goods ship from. Falls back to Magento's shipping origin.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getShipFromCountry(?int $storeId = null): string
    {
        $country = $this->value('dutify/calculation/ship_from_country', $storeId);

        return strtoupper($country ?: $this->value(ShippingConfig::XML_PATH_ORIGIN_COUNTRY_ID, $storeId));
    }

    /**
     * Whether duties should be calculated for this destination.
     *
     * @param string $countryCode
     * @param int|null $storeId
     * @return bool
     */
    public function isDestinationAllowed(string $countryCode, ?int $storeId = null): bool
    {
        if (!$this->flag('dutify/calculation/restrict_destinations', $storeId)) {
            return true;
        }

        $allowed = explode(',', $this->value('dutify/calculation/allowed_countries', $storeId));

        return in_array(strtoupper($countryCode), $allowed, true);
    }

    /**
     * Whether both countries are in the EU, where no import duty or import VAT is due.
     *
     * @param string $origin
     * @param string $destination
     * @param int|null $storeId
     * @return bool
     */
    public function isWithinEu(string $origin, string $destination, ?int $storeId = null): bool
    {
        $countries = explode(',', $this->value('general/country/eu_countries', $storeId));

        return in_array($origin, $countries, true) && in_array($destination, $countries, true);
    }

    /**
     * Identify the Dutify account without exposing its key.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAccountId(?int $storeId = null): string
    {
        return hash('sha256', $this->getApiBaseUrl($storeId) . '|' . $this->getApiKey($storeId));
    }

    /**
     * Whether import duty is charged.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isDutyIncluded(?int $storeId = null): bool
    {
        return $this->flag('dutify/calculation/include_duty', $storeId);
    }

    /**
     * Whether import VAT/GST is charged.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isSalesTaxIncluded(?int $storeId = null): bool
    {
        return $this->flag('dutify/calculation/include_sales_tax', $storeId);
    }

    /**
     * Whether additional taxes and charges are charged.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isAdditionalTaxIncluded(?int $storeId = null): bool
    {
        return $this->flag('dutify/calculation/include_additional_taxes', $storeId);
    }

    /**
     * Whether excise is charged.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isExciseIncluded(?int $storeId = null): bool
    {
        return $this->flag('dutify/calculation/include_excise', $storeId);
    }

    /**
     * Whether goods ship with a certificate of origin.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isPreferentialRatesUsed(?int $storeId = null): bool
    {
        return $this->flag('dutify/calculation/use_preferential_rates', $storeId);
    }

    /**
     * Whether duties are also calculated for cart page estimates.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isCalculatedOnCart(?int $storeId = null): bool
    {
        return $this->flag('dutify/calculation/calculate_on_cart', $storeId);
    }

    /**
     * Dutify transport mode for a Magento shipping method code such as "flatrate_flatrate".
     *
     * @param string $shippingMethod
     * @param int|null $storeId
     * @return string
     */
    public function getTransportMode(string $shippingMethod, ?int $storeId = null): string
    {
        $map = $this->value('dutify/calculation/transport_mode_map', $storeId);
        try {
            $rows = $map === '' ? [] : $this->json->unserialize($map);
        } catch (\InvalidArgumentException) {
            $rows = [];
        }

        // Carrier codes can contain underscores, so the longest match is the right carrier.
        $matchedCarrier = '';
        $mode = '';
        foreach (is_array($rows) ? $rows : [] as $row) {
            $carrier = (string)($row['carrier'] ?? '');
            if (strlen($carrier) > strlen($matchedCarrier)
                && !empty($row['mode'])
                && str_starts_with($shippingMethod, $carrier . '_')
            ) {
                $matchedCarrier = $carrier;
                $mode = (string)$row['mode'];
            }
        }

        return $mode ?: ($this->value('dutify/calculation/default_transport_mode', $storeId) ?: 'postal');
    }

    /**
     * Whether the store shows duties as an estimate instead of charging them.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isDdu(?int $storeId = null): bool
    {
        return $this->value('dutify/checkout/mode', $storeId) === self::MODE_DDU;
    }

    /**
     * Label for the charged duties line.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getDutyLabel(?int $storeId = null): string
    {
        return $this->value('dutify/checkout/duty_label', $storeId) ?: (string)__('Import duties & taxes');
    }

    /**
     * Label for the handling fee line. Empty means the fee is part of the duties line.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getHandlingLabel(?int $storeId = null): string
    {
        return $this->value('dutify/checkout/handling_label', $storeId);
    }

    /**
     * Label for the DDU estimate.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getDduLabel(?int $storeId = null): string
    {
        return $this->value('dutify/checkout/ddu_label', $storeId)
            ?: (string)__('Import duties & taxes (payable on delivery)');
    }

    /**
     * Whether an order must not be placed when duties could not be calculated.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isCheckoutBlockedOnFailure(?int $storeId = null): bool
    {
        return $this->value('dutify/checkout/on_failure', $storeId) === self::ON_FAILURE_BLOCK;
    }

    /**
     * Read a setting as a trimmed string.
     *
     * @param string $path
     * @param int|null $storeId
     * @return string
     */
    private function value(string $path, ?int $storeId): string
    {
        return trim((string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * Read a yes/no setting.
     *
     * @param string $path
     * @param int|null $storeId
     * @return bool
     */
    private function flag(string $path, ?int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
