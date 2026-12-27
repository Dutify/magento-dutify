<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Config\Backend;

use Dutify\LandedCost\Model\Api\ApiException;
use Dutify\LandedCost\Model\Api\Client;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

/**
 * Encrypted API key that is checked with Dutify before it is saved.
 */
class ApiKey extends Encrypted
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param EncryptorInterface $encryptor
     * @param Client $client
     * @param ManagerInterface $messageManager
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param array $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        EncryptorInterface $encryptor,
        private readonly Client $client,
        private readonly ManagerInterface $messageManager,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $registry,
            $config,
            $cacheTypeList,
            $encryptor,
            $resource,
            $resourceCollection,
            $data
        );
    }

    /**
     * Check a new key, then encrypt it.
     *
     * @return void
     * @throws LocalizedException When Dutify rejects the key
     */
    public function beforeSave()
    {
        $key = trim((string)$this->getValue());
        $this->setValue($key);

        // A value of only asterisks is the masked, unchanged key.
        if ($key !== '' && !preg_match('/^\*+$/', $key)) {
            $this->checkKey($key);
        }

        parent::beforeSave();
    }

    /**
     * Ask Dutify about the key. An outage does not stop the merchant from saving.
     *
     * @param string $key
     * @return void
     * @throws LocalizedException
     */
    private function checkKey(string $key): void
    {
        try {
            $this->client->validateKey($key);
        } catch (ApiException $e) {
            if (!$e->isOutage()) {
                throw new LocalizedException(__('The Dutify API key was not saved. %1', $e->getMessage()), $e);
            }
            $this->messageManager->addWarningMessage(
                __('The Dutify API key was saved but could not be checked. %1', $e->getMessage())
            );
        }
    }
}
