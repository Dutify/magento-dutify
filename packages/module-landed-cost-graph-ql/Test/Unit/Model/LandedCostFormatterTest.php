<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCostGraphQl\Test\Unit\Model;

use Dutify\LandedCostGraphQl\Model\LandedCostFormatter;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class LandedCostFormatterTest extends TestCase
{
    public function testFormatsChargedDutiesWithoutHandlingFee(): void
    {
        $result = $this->format([
            'dutify_mode' => 'ddp',
            'dutify_amount' => '30.4000',
            'dutify_handling_amount' => '0.0000',
            'dutify_label' => 'Import duties & taxes',
        ]);

        self::assertSame([
            'label' => 'Import duties & taxes',
            'amount' => ['value' => 30.4, 'currency' => 'CAD'],
            'mode' => 'DDP',
            'handling_fee' => null,
        ], $result);
    }

    public function testFormatsSeparateHandlingFee(): void
    {
        $result = $this->format([
            'dutify_mode' => 'ddp',
            'dutify_amount' => 27.4,
            'dutify_handling_amount' => 3,
            'dutify_label' => 'Duties',
            'dutify_handling_label' => 'Customs handling',
        ]);

        self::assertSame(27.4, $result['amount']['value']);
        self::assertSame(
            ['label' => 'Customs handling', 'amount' => ['value' => 3.0, 'currency' => 'CAD']],
            $result['handling_fee']
        );
    }

    public function testKeepsHandlingFeeWhenThereAreNoDuties(): void
    {
        $result = $this->format([
            'dutify_mode' => 'ddp',
            'dutify_amount' => 0,
            'dutify_handling_amount' => 3,
            'dutify_label' => 'Duties',
            'dutify_handling_label' => 'Customs handling',
        ]);

        self::assertSame(0.0, $result['amount']['value']);
        self::assertSame(3.0, $result['handling_fee']['amount']['value']);
    }

    public function testEstimateNeverHasHandlingFee(): void
    {
        $result = $this->format([
            'dutify_mode' => 'ddu',
            'dutify_amount' => 27.4,
            'dutify_handling_amount' => 3,
            'dutify_label' => 'Payable on delivery',
        ]);

        self::assertSame('DDU', $result['mode']);
        self::assertNull($result['handling_fee']);
    }

    public function testReturnsNullWhenDutiesDoNotApply(): void
    {
        self::assertNull($this->format([]));
        self::assertNull($this->format(['dutify_mode' => 'ddp', 'dutify_amount' => 0]));
        self::assertNull($this->format(['dutify_mode' => 'other', 'dutify_amount' => 5]));
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private function format(array $data): ?array
    {
        return (new LandedCostFormatter())->format(new DataObject($data), 'CAD');
    }
}
