<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\DataObject;

/**
 * Editable table that maps shipping carriers to Dutify transport modes.
 */
class TransportModeMap extends AbstractFieldArray
{
    /**
     * @var array<string, SelectColumn>
     */
    private array $renderers = [];

    /**
     * @inheritdoc
     */
    protected function _prepareToRender()
    {
        $this->addColumn('carrier', ['label' => __('Carrier'), 'renderer' => $this->getRenderer('carrier')]);
        $this->addColumn('mode', ['label' => __('Transport Mode'), 'renderer' => $this->getRenderer('mode')]);
        $this->_addAfter = false;
        $this->_addButtonLabel = (string)__('Add Carrier');
    }

    /**
     * @inheritdoc
     */
    protected function _prepareArrayRow(DataObject $row): void
    {
        $options = [];
        foreach (['carrier', 'mode'] as $column) {
            $value = $row->getData($column);
            if ($value !== null) {
                $options['option_' . $this->getRenderer($column)->calcOptionHash($value)] = 'selected="selected"';
            }
        }
        $row->setData('option_extra_attrs', $options);
    }

    /**
     * Dropdown for a column.
     *
     * @param string $column
     * @return SelectColumn
     */
    private function getRenderer(string $column): SelectColumn
    {
        if (!isset($this->renderers[$column])) {
            /** @var SelectColumn $renderer */
            $renderer = $this->getLayout()->createBlock(
                $column === 'carrier' ? CarrierColumn::class : TransportModeColumn::class,
                '',
                ['data' => ['is_render_to_js_template' => true]]
            );
            $this->renderers[$column] = $renderer;
        }

        return $this->renderers[$column];
    }
}
