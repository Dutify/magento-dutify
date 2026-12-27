<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCostGraphQl\Test\Unit\Model;

use Dutify\LandedCost\Model\Order\DutiesException;
use Dutify\LandedCostGraphQl\Model\DutiesExceptionFormatter;
use GraphQL\Error\ClientAware;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\TestCase;

class DutiesExceptionFormatterTest extends TestCase
{
    public function testShowsTheReasonForDutiesExceptions(): void
    {
        $result = $this->format(new DutiesException(__('No duties for this address.')));

        self::assertInstanceOf(ClientAware::class, $result);
        self::assertSame('Unable to place order: No duties for this address.', $result->getMessage());
    }

    public function testLeavesOtherExceptionsToMagento(): void
    {
        self::assertNull($this->format(new LocalizedException(__('Something internal'))));
    }

    private function format(LocalizedException $exception): ?ClientAware
    {
        return (new DutiesExceptionFormatter())->getFormatted(
            $exception,
            'Unable to place order',
            $this->createStub(Field::class),
            $this->createStub(ContextInterface::class),
            $this->createStub(ResolveInfo::class)
        );
    }
}
