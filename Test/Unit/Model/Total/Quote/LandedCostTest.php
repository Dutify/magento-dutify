<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Total\Quote;

use Dutify\LandedCost\Model\Calculation\Calculator;
use Dutify\LandedCost\Model\Calculation\Request;
use Dutify\LandedCost\Model\Calculation\RequestBuilder;
use Dutify\LandedCost\Model\Calculation\Result;
use Dutify\LandedCost\Model\Calculation\UnavailableException;
use Dutify\LandedCost\Model\CartEstimateContext;
use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\Order\ChangedTotalGuard;
use Dutify\LandedCost\Model\Total\Quote\LandedCost;
use Dutify\LandedCost\Test\Unit\ItemBuilderTrait;
use Magento\Framework\Phrase;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Api\Data\ShippingInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Item;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class LandedCostTest extends TestCase
{
    use ItemBuilderTrait;

    private const SETTINGS = [
        'isActive' => true,
        'getShipFromCountry' => 'US',
        'isDestinationAllowed' => true,
        'isWithinEu' => false,
        'isDutyIncluded' => true,
        'isSalesTaxIncluded' => true,
        'isAdditionalTaxIncluded' => true,
        'isExciseIncluded' => true,
        'isCalculatedOnCart' => false,
        'isDdu' => false,
        'getDutyLabel' => 'Duties',
        'getHandlingLabel' => '',
        'getDduLabel' => 'Estimate',
    ];

    private Calculator&MockObject $calculator;
    private ChangedTotalGuard&MockObject $guard;
    private CartEstimateContext $context;
    private Total $total;
    private Quote $quote;
    private Item $item;

    protected function setUp(): void
    {
        $this->calculator = $this->createMock(Calculator::class);
        $this->calculator->method('getHash')->willReturn('hash');
        $this->guard = $this->createMock(ChangedTotalGuard::class);
        $this->context = new CartEstimateContext();
        $this->total = new Total([], new Json());
        $this->quote = $this->quote();
        $this->item = $this->item($this->product(), []);
    }

    private function landedCost(): Result
    {
        return new Result('77', 10.0, 20.0, 5.0, 2.0, 3.0, [0 => '4202.92'], 1);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function collector(array $settings = []): LandedCost
    {
        $config = $this->createMock(Config::class);
        foreach ($settings + self::SETTINGS as $method => $value) {
            $config->method($method)->willReturn($value);
        }
        $builder = $this->createMock(RequestBuilder::class);
        $builder->method('build')->willReturnCallback(
            fn ($quote, $address, $items, $shipping) => $items === [$this->item] || $items === []
                ? new Request(['shipping' => $shipping, 'line_items' => []], [$this->item], 'USD')
                : null
        );
        // One base currency unit buys two units of the quote currency.
        $priceCurrency = $this->createMock(PriceCurrencyInterface::class);
        $priceCurrency->method('convert')->willReturnCallback(
            static fn ($amount, $scope = null, $currency = null) => $currency === null ? $amount * 2 : $amount
        );
        $priceCurrency->method('round')->willReturnCallback(static fn ($amount) => round((float)$amount, 2));

        return new LandedCost(
            $config,
            $builder,
            $this->calculator,
            $priceCurrency,
            $this->context,
            new Json(),
            $this->guard
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @param Item[]|null $items
     */
    private function collect(array $settings = [], ?Address $address = null, ?array $items = null): LandedCost
    {
        $shipping = $this->createMock(ShippingInterface::class);
        $shipping->method('getAddress')->willReturn($address ?? $this->address());
        $assignment = $this->createMock(ShippingAssignmentInterface::class);
        $assignment->method('getShipping')->willReturn($shipping);
        $assignment->method('getItems')->willReturn($items ?? [$this->item]);

        $collector = $this->collector($settings);
        $collector->collect($this->quote, $assignment, $this->total);

        return $collector;
    }

    /**
     * @return array<int, array{string, string, float}>
     */
    private function lines(LandedCost $collector): array
    {
        return array_map(function (array $line) {
            $this->assertInstanceOf(Phrase::class, $line['title'], 'The REST API drops plain string titles');

            return [$line['code'], (string)$line['title'], $line['value']];
        }, $collector->fetch($this->quote, $this->total));
    }

    public function testChargesDutiesIncludingHandling(): void
    {
        $this->calculator->method('calculate')->willReturn($this->landedCost());
        $collector = $this->collect();

        $this->assertSame(40.0, $this->total->getBaseTotalAmount('dutify'));
        $this->assertSame(80.0, $this->total->getTotalAmount('dutify'));
        $this->assertSame(0.0, $this->total->getBaseTotalAmount('dutify_handling'));
        $this->assertSame('ddp', $this->total->getData('dutify_mode'));
        $this->assertSame('calculated', $this->total->getData('dutify_status'));
        $this->assertSame('77', $this->total->getData('dutify_calculation_id'));
        $this->assertSame('hash', $this->total->getData('dutify_request_hash'));
        $this->assertSame([['dutify', 'Duties', 80.0]], $this->lines($collector));
        $this->assertSame('4202.92', $this->item->getData('dutify_hs_code'));
    }

    public function testShowsHandlingSeparatelyWhenLabelled(): void
    {
        $this->calculator->method('calculate')->willReturn($this->landedCost());
        $collector = $this->collect(['getHandlingLabel' => 'Handling']);

        $this->assertSame(37.0, $this->total->getBaseTotalAmount('dutify'));
        $this->assertSame(3.0, $this->total->getBaseTotalAmount('dutify_handling'));
        $this->assertSame(
            [['dutify', 'Duties', 74.0], ['dutify_handling', 'Handling', 6.0]],
            $this->lines($collector)
        );
    }

    public function testDduIsNotPartOfTheGrandTotal(): void
    {
        $this->calculator->method('calculate')->willReturn($this->landedCost());
        $collector = $this->collect(['isDdu' => true]);

        $this->assertSame(0.0, (float)array_sum($this->total->getAllTotalAmounts()));
        $this->assertSame(0.0, (float)array_sum($this->total->getAllBaseTotalAmounts()));
        $this->assertSame(37.0, $this->total->getData('base_dutify_amount'), 'The merchant fee is not a duty');
        $this->assertSame([['dutify_ddu', 'Estimate', 74.0]], $this->lines($collector));
    }

    #[DataProvider('toggles')]
    public function testLeavesOutDisabledComponents(string $setting, float $expected): void
    {
        $this->calculator->method('calculate')->willReturn($this->landedCost());
        $this->collect([$setting => false]);

        $this->assertSame($expected, $this->total->getBaseTotalAmount('dutify'));
    }

    /**
     * @return array<string, array{string, float}>
     */
    public static function toggles(): array
    {
        return [
            'duty' => ['isDutyIncluded', 30.0],
            'import tax' => ['isSalesTaxIncluded', 20.0],
            'additional taxes' => ['isAdditionalTaxIncluded', 35.0],
            'excise' => ['isExciseIncluded', 38.0],
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $address
     */
    #[DataProvider('notApplicable')]
    public function testDoesNotCallDutifyWhenNotApplicable(array $settings, array $address): void
    {
        $this->calculator->expects($this->never())->method('calculate');
        $collector = $this->collect($settings, $this->address($address));

        $this->assertSame([], $this->lines($collector));
        $this->assertNull($this->total->getData('dutify_status'));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function notApplicable(): array
    {
        return [
            'switched off' => [['isActive' => false], []],
            'billing address' => [[], ['address_type' => 'billing']],
            'no destination' => [['isCalculatedOnCart' => true], ['country_id' => null]],
            'domestic' => [[], ['country_id' => 'US']],
            'destination not enabled' => [['isDestinationAllowed' => false], []],
            'within the EU' => [['isWithinEu' => true], []],
            'no shipping method' => [[], ['shipping_method' => null]],
            'shipping method without a rate' => [[], ['shipping_method' => 'gone_gone']],
            'cart page estimate saved earlier' => [[], ['street' => '']],
            'unknown origin' => [['getShipFromCountry' => ''], []],
        ];
    }

    public function testDoesNotCallDutifyWithoutDutiableItems(): void
    {
        $this->calculator->expects($this->never())->method('calculate');
        $this->collect([], null, []);
        $this->collect([], null, [$this->item($this->product(), [])]);
        $this->assertSame(0, $this->total->getTotalAmount('dutify'));
    }

    public function testCartEstimatesAreOptional(): void
    {
        $this->calculator->expects($this->once())->method('calculate')->willReturn($this->landedCost());

        $this->context->run(fn () => $this->collect());
        $this->assertSame(0, $this->total->getTotalAmount('dutify'));

        $this->context->run(
            fn () => $this->collect(['isCalculatedOnCart' => true], $this->address(['shipping_method' => null]))
        );
        $this->assertSame(80.0, $this->total->getTotalAmount('dutify'));
    }

    public function testListingShippingRatesNeverCalculates(): void
    {
        $this->calculator->expects($this->never())->method('calculate');
        $this->context->runRatesOnly(fn () => $this->collect(['isCalculatedOnCart' => true]));
        $this->assertFalse($this->context->isRatesOnly());
    }

    public function testShippingCostIsNeverNegative(): void
    {
        $this->total->setData('base_shipping_amount', 5);
        $this->total->setData('base_shipping_discount_amount', 6);
        $this->calculator->expects($this->once())->method('calculate')
            ->with($this->callback(static fn (Request $request) => $request->payload['shipping'] === 0.0))
            ->willReturn($this->landedCost());
        $this->collect();
    }

    #[TestWith([true, 'failed'])]
    #[TestWith([false, 'rejected'])]
    public function testAFailureClearsEarlierAmounts(bool $temporary, string $status): void
    {
        $answers = [$this->landedCost(), new UnavailableException($temporary)];
        $this->calculator->method('calculate')->willReturnCallback(static function () use (&$answers) {
            $answer = array_shift($answers);

            return $answer instanceof Result ? $answer : throw $answer;
        });
        $this->collect(['getHandlingLabel' => 'Handling']);
        $collector = $this->collect(['getHandlingLabel' => 'Handling']);

        $this->assertSame(0.0, (float)array_sum($this->total->getAllTotalAmounts()));
        $this->assertSame($status, $this->total->getData('dutify_status'));
        $this->assertNull($this->total->getData('dutify_calculation_id'));
        $this->assertSame([], $this->lines($collector));
    }

    public function testPassesTheSavedResultAlong(): void
    {
        $this->total->setData('base_shipping_amount', 20);
        $this->total->setData('base_shipping_discount_amount', 7.5);
        $this->calculator->expects($this->once())->method('calculate')
            ->with(
                $this->callback(static fn (Request $request) => $request->payload['shipping'] === 12.5),
                1,
                'saved',
                '{}'
            )->willReturn($this->landedCost());

        $this->collect([], $this->address(['dutify_request_hash' => 'saved', 'dutify_breakdown' => '{}']));
    }

    /**
     * The new result is 40.00 in total, and its request hash is "hash".
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $address What the shopper was last shown
     */
    #[DataProvider('changes')]
    public function testReportsIncreasesTheShopperHasNotSeen(array $settings, array $address, bool $reported): void
    {
        $this->calculator->method('calculate')->willReturn($this->landedCost());
        $shown = $this->address($address);
        $this->guard->expects($reported ? $this->once() : $this->never())->method('markChanged')->with($shown);

        $this->collect($settings, $shown);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, bool}>
     */
    public static function changes(): array
    {
        $shown = ['dutify_status' => 'calculated', 'dutify_mode' => 'ddp'];

        return [
            'first calculation' => [[], [], false],
            'recovered from an outage' => [[], ['dutify_status' => 'failed'], true],
            'accepted after a rejection' => [[], ['dutify_status' => 'rejected'], true],
            'same amount' => [[], $shown + ['base_dutify_amount' => '40.0000'], false],
            'same amount with a separate fee' => [
                ['getHandlingLabel' => 'Fee'],
                $shown + ['base_dutify_amount' => '37', 'base_dutify_handling_amount' => '3'],
                false,
            ],
            'higher than shown' => [[], $shown + ['base_dutify_amount' => '35'], true],
            'lower than shown' => [[], $shown + ['base_dutify_amount' => '45'], false],
            'was only an estimate' => [[], ['dutify_mode' => 'ddu', 'base_dutify_amount' => '40'] + $shown, true],
            'estimates are not charged' => [['isDdu' => true], ['dutify_status' => 'failed'], false],
        ];
    }

    public function testZeroDutiesShowNoLine(): void
    {
        $this->calculator->method('calculate')->willReturn(new Result('1', 0.0, 0.0, 0.0, 0.0, 0.0, [], 1));
        $collector = $this->collect();

        $this->assertSame([], $this->lines($collector));
        $this->assertSame('calculated', $this->total->getData('dutify_status'));
        $this->assertNull($this->item->getData('dutify_hs_code'));
    }
}
