<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Countryofmanufacture;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Model\Entity\Attribute\Source\Boolean;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;

/**
 * Adds the customs attributes to products.
 */
class AddProductAttributes implements DataPatchInterface, PatchRevertableInterface
{
    private const GROUP = 'Dutify';

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param EavSetupFactory $eavSetupFactory
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply(): self
    {
        $eavSetup = $this->getEavSetup();
        foreach ($this->getAttributes() as $code => $settings) {
            $eavSetup->addAttribute(Product::ENTITY, $code, $settings + [
                'group' => self::GROUP,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'required' => false,
                'user_defined' => false,
                'visible' => true,
                'visible_on_front' => false,
                'searchable' => false,
                'filterable' => false,
                'comparable' => false,
                'used_in_product_listing' => false,
                'is_used_in_grid' => true,
                'is_visible_in_grid' => false,
                'is_filterable_in_grid' => true,
            ]);
        }

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function revert(): void
    {
        $eavSetup = $this->getEavSetup();
        foreach (array_keys($this->getAttributes()) as $code) {
            $eavSetup->removeAttribute(Product::ENTITY, $code);
        }
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }

    /**
     * Attribute definitions by code.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getAttributes(): array
    {
        return [
            'dutify_hs_code' => [
                'type' => 'varchar',
                'label' => 'HS Code',
                'input' => 'text',
                'note' => 'Leave empty to let Dutify classify the product by its name.',
                'sort_order' => 10,
            ],
            'dutify_hs_country' => [
                'type' => 'varchar',
                'label' => 'HS Code Country',
                'input' => 'select',
                'source' => Countryofmanufacture::class,
                'note' => 'Country whose tariff the HS code comes from. Leave empty for the destination country.',
                'sort_order' => 20,
            ],
            'dutify_exempt' => [
                'type' => 'int',
                'label' => 'Exempt From Duties and Taxes',
                'input' => 'boolean',
                'source' => Boolean::class,
                'default' => '0',
                'note' => 'Leave this product out of duty and import tax calculations.',
                'sort_order' => 30,
            ],
            'dutify_classification_id' => [
                'type' => 'varchar',
                'label' => 'Dutify Classification ID',
                'input' => 'text',
                'frontend_class' => 'validate-digits',
                'note' => 'Optional. Takes priority over the HS code.',
                'sort_order' => 40,
            ],
        ];
    }

    /**
     * EAV setup bound to the current connection.
     *
     * @return EavSetup
     */
    private function getEavSetup(): EavSetup
    {
        return $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
    }
}
