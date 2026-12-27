<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Integration;

use Dutify\LandedCost\Block\Adminhtml\System\Config\TransportModeMap;
use Dutify\LandedCost\Block\Adminhtml\System\Config\Usage;
use Dutify\LandedCost\Model\Config\Backend\ApiKey;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Text;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * Settings page and installed product attributes.
 */
#[AppArea(Area::AREA_ADMINHTML)]
class ConfigurationTest extends IntegrationTestCase
{
    /**
     * @param class-string $block
     */
    private function render(string $block, mixed $value = null): string
    {
        $element = $this->objectManager->create(Text::class);
        $element->setForm($this->objectManager->create(Form::class));
        $element->setData('html_id', 'dutify_field')->setData('name', 'field')->setValue($value);

        return $this->objectManager->get(LayoutInterface::class)->createBlock($block)->render($element);
    }

    public function testSettingsSectionIsValid(): void
    {
        $structure = $this->objectManager->get(Structure::class);
        foreach (['general/api_key', 'calculation/transport_mode_map', 'checkout/mode'] as $field) {
            $this->assertNotNull($structure->getElement('dutify/' . $field)->getLabel(), $field);
        }
    }

    public function testTransportModeTable(): void
    {
        $html = $this->render(TransportModeMap::class, ['_1' => ['carrier' => 'flatrate', 'mode' => 'freight']]);

        // Dropdowns are embedded as escaped JavaScript strings.
        $html = (string)preg_replace_callback(
            '/\\\\u([0-9A-F]{4})/',
            static fn (array $match) => mb_chr((int)hexdec($match[1])),
            $html
        );
        $this->assertStringContainsString('name="field[<%- _id %>][carrier]"', $html);
        $this->assertStringContainsString('name="field[<%- _id %>][mode]"', $html);
        $this->assertStringContainsString('(flatrate)</option>', $html);
        $this->assertStringContainsString('Freight</option>', $html);
        $this->assertSame(1, preg_match('/arrayRow\w+\.add\((\{.*\})\);/', $html, $row));
        $this->assertCount(2, json_decode($row[1], true)['option_extra_attrs'], 'Saved choices are selected');
        $this->assertStringContainsString('Add Carrier', $html);
    }

    public function testUsage(): void
    {
        $config = $this->objectManager->get(\Magento\Framework\App\Config\MutableScopeConfigInterface::class);
        $config->setValue('dutify/general/api_key', 'test-key', ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
        $this->assertStringContainsString('3 of 10 landed cost calculations used, 7 left', $this->render(Usage::class));

        $config->setValue('dutify/general/api_key', '', ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
        $this->assertStringContainsString('Save an API key', $this->render(Usage::class));
    }

    #[DbIsolation(true)]
    public function testApiKeyIsStoredEncryptedAndReadBack(): void
    {
        $model = $this->objectManager->create(ApiKey::class);
        $model->setPath('dutify/general/api_key')->setScope('default')->setScopeId(0)->setValue('test-key')->save();

        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
        $stored = $connection->fetchOne(
            $connection->select()->from('core_config_data', 'value')->where('path = ?', 'dutify/general/api_key')
        );
        $this->assertNotEmpty($stored);
        $this->assertStringNotContainsString('test-key', $stored);

        $config = $this->objectManager->get(\Magento\Framework\App\Config\ReinitableConfigInterface::class);
        $config->reinit();
        $this->assertSame('test-key', $config->getValue('dutify/general/api_key'));

        $this->expectException(LocalizedException::class);
        $this->objectManager->create(ApiKey::class)
            ->setPath('dutify/general/api_key')->setScope('default')->setScopeId(0)->setValue('wrong')->save();
    }

    public function testProductAttributesAreInstalled(): void
    {
        $repository = $this->objectManager->get(ProductAttributeRepositoryInterface::class);
        $expected = [
            'dutify_hs_code' => 'text',
            'dutify_hs_country' => 'select',
            'dutify_exempt' => 'boolean',
            'dutify_classification_id' => 'text',
        ];
        foreach ($expected as $code => $input) {
            $this->assertSame($input, $repository->get($code)->getFrontendInput(), $code);
        }
        $values = array_column($repository->get('dutify_hs_country')->getSource()->getAllOptions(), 'value');
        $this->assertContains('US', $values);
    }
}
