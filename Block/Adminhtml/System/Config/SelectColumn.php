<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Block\Adminhtml\System\Config;

use Magento\Framework\View\Element\Html\Select;

/**
 * Dropdown cell for the transport mode table.
 */
abstract class SelectColumn extends Select
{
    /**
     * Options for the dropdown.
     *
     * @return array<int, array{value: string, label: mixed}>
     */
    abstract protected function getSourceOptions(): array;

    /**
     * Set the input name, as called by the table.
     *
     * @param string $value
     * @return $this
     */
    public function setInputName(string $value): self
    {
        return $this->setData('name', $value);
    }

    /**
     * Set the input ID, as called by the table.
     *
     * @param string $value
     * @return $this
     */
    public function setInputId(string $value): self
    {
        return $this->setId($value);
    }

    /**
     * @inheritdoc
     */
    protected function _toHtml(): string
    {
        if (!$this->getOptions()) {
            $this->setOptions($this->getSourceOptions());
        }
        $this->setExtraParams('style="min-width: 13rem"');

        return parent::_toHtml();
    }
}
