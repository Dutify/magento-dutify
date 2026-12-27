<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Block\Adminhtml\Sales;

use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\Order\DutyBalance;
use Dutify\LandedCost\Plugin\UseAdminRefundInput;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Currency\Data\Currency;
use Magento\Framework\DataObject;
use Magento\Framework\Phrase;
use Magento\Sales\Block\Adminhtml\Order\Creditmemo\Totals;
use Magento\Sales\Model\Order\Creditmemo;

/**
 * "Refund Duties & Taxes" input in the new credit memo form.
 */
class RefundDuties extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Dutify_LandedCost::sales/creditmemo/refund-duties.phtml';

    /**
     * @param Context $context
     * @param DutyBalance $dutyBalance
     * @param array $data
     */
    public function __construct(Context $context, private readonly DutyBalance $dutyBalance, array $data = [])
    {
        parent::__construct($context, $data);
    }

    /**
     * Called by the parent totals block after it has set up its own lines.
     *
     * @return $this
     */
    public function initTotals(): self
    {
        if ($this->canRefund()) {
            $this->getTotalsBlock()->addTotalBefore(
                new DataObject(['code' => 'dutify_refund', 'block_name' => $this->getNameInLayout()]),
                'grand_total'
            );
        }

        return $this;
    }

    /**
     * Name of the form field.
     *
     * @return string
     */
    public function getInputName(): string
    {
        return 'creditmemo[' . UseAdminRefundInput::INPUT . ']';
    }

    /**
     * Amount now on the credit memo, in base currency, formatted for the input.
     *
     * @return string
     */
    public function getInputValue(): string
    {
        $creditmemo = $this->getCreditmemo();
        $amount = (float)$creditmemo->getData('base_dutify_amount')
            + (float)$creditmemo->getData('base_dutify_handling_amount');

        return $creditmemo->getOrder()->getBaseCurrency()->formatPrecision(
            $amount,
            2,
            ['display' => Currency::NO_SYMBOL],
            false,
            false
        );
    }

    /**
     * Label for the input. It names the handling fee when the order was charged one separately.
     *
     * @return Phrase
     */
    public function getLabel(): Phrase
    {
        return (float)$this->getCreditmemo()->getOrder()->getData('base_dutify_handling_amount') > 0
            ? __('Refund Duties, Taxes & Handling Fee')
            : __('Refund Duties & Taxes');
    }

    /**
     * Whether any invoiced duties are left to refund.
     *
     * @return bool
     */
    private function canRefund(): bool
    {
        $creditmemo = $this->getCreditmemo();
        if ($creditmemo->getOrder()->getData('dutify_mode') !== Config::MODE_DDP) {
            return false;
        }
        $left = $this->dutyBalance->getRefundable($creditmemo->getOrder(), $creditmemo->getInvoice() ?: null);

        return $left['base_dutify_amount'] + $left['base_dutify_handling_amount'] > 0;
    }

    /**
     * Credit memo being created.
     *
     * @return Creditmemo
     */
    private function getCreditmemo(): Creditmemo
    {
        return $this->getTotalsBlock()->getSource();
    }

    /**
     * Magento's totals block that this block belongs to.
     *
     * @return Totals
     */
    private function getTotalsBlock(): Totals
    {
        /** @var Totals $parent */
        $parent = $this->getParentBlock();

        return $parent;
    }
}
