<?php

declare(strict_types=1);

/*
 * This file is part of SolidTrack project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace App\Tests\Domain\Rate;

use App\Domain\Rate\AmountCalculator;
use App\Domain\Rate\RateBucket;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use function array_map;
use function strval;

#[CoversClass(AmountCalculator::class)]
#[CoversClass(RateBucket::class)]
final class AmountCalculatorTest extends TestCase
{
    private AmountCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new AmountCalculator();
    }

    /**
     * @return iterable<string, array{int, Money, string}>
     */
    public static function bucketCases(): iterable
    {
        yield 'a whole hour' => [3600, Money::of('100', 'USD'), '100.00 USD'];
        yield 'ninety minutes' => [5400, Money::of('80', 'EUR'), '120.00 EUR'];
        yield 'no time' => [0, Money::of('100', 'USD'), '0.00 USD'];
        // 1 second is 0.000278 hours once rounded to six places; 0.000278 * 100.00 = 0.0278, which is 0.03.
        yield 'a second is worth a few cents' => [1, Money::of('100', 'USD'), '0.03 USD'];
        // 100 seconds = 0.027778 hours; at 85.55 that is 2.3764... and rounds to 2.38.
        yield 'hours are rounded to six places before the rate applies' => [100, Money::of('85.55', 'USD'), '2.38 USD'];
        // Half an hour at 0.01 USD is 0.005 USD, exactly between 0.00 and 0.01: the even cent wins.
        yield 'a tie rounds down to an even minor unit' => [1800, Money::ofMinor(1, 'USD'), '0.00 USD'];
        // Half an hour at 0.03 USD is 0.015 USD, between 0.01 and 0.02: the even cent wins.
        yield 'a tie rounds up to an even minor unit' => [1800, Money::ofMinor(3, 'USD'), '0.02 USD'];
        // JPY has no minor digits: 1.5 hours at 1001 yen is 1501.5, a tie that goes to the even yen.
        yield 'yen has no decimals' => [5400, Money::of('1001', 'JPY'), '1502 JPY'];
        yield 'yen tie to even down' => [5400, Money::of('1003', 'JPY'), '1504 JPY'];
        // KWD has three digits: 20 minutes at 1.250 is 0.41666...
        yield 'dinar has three decimals' => [1200, Money::of('1.250', 'KWD'), '0.417 KWD'];
    }

    #[DataProvider('bucketCases')]
    public function testABucketIsWorthItsHoursTimesItsRate(int $seconds, Money $rate, string $expected): void
    {
        self::assertSame($expected, (string) $this->calculator->bucketAmount(new RateBucket($seconds, $rate)));
    }

    public function testTimeAtTheSameRateIsRoundedOnceAndNotPerEntry(): void
    {
        // Three entries of 100 seconds at 85.55 USD. Rounded one by one each is worth 2.38, which would
        // give 7.14. As one bucket it is 300 seconds = 0.083333 hours = 7.129... and rounds to 7.13.
        $rate = Money::of('85.55', 'USD');
        $amounts = $this->calculator->amounts([
            new RateBucket(100, $rate),
            new RateBucket(100, $rate),
            new RateBucket(100, $rate),
        ]);

        self::assertSame(['7.13 USD'], array_map(strval(...), $amounts));
    }

    public function testBucketsAtDifferentRatesAreRoundedSeparatelyAndAdded(): void
    {
        $amounts = $this->calculator->amounts([
            new RateBucket(3600, Money::of('100', 'USD')),
            new RateBucket(1800, Money::of('50', 'USD')),
        ]);

        self::assertSame(['125.00 USD'], array_map(strval(...), $amounts));
    }

    public function testCurrenciesAreNeverAddedTogether(): void
    {
        $amounts = $this->calculator->amounts([
            new RateBucket(3600, Money::of('100', 'USD')),
            new RateBucket(3600, Money::of('100', 'EUR')),
            new RateBucket(7200, Money::of('1000', 'JPY')),
            new RateBucket(3600, Money::of('1.500', 'KWD')),
        ]);

        // One amount per currency, ordered by currency code.
        self::assertSame(['100.00 EUR', '2000 JPY', '1.500 KWD', '100.00 USD'], array_map(strval(...), $amounts));
    }

    public function testNoBucketsGiveNoAmounts(): void
    {
        self::assertSame([], $this->calculator->amounts([]));
    }

    public function testTotalAddsPerCurrency(): void
    {
        $totals = $this->calculator->total([
            Money::of('10.10', 'USD'),
            Money::of('5', 'EUR'),
            Money::of('0.20', 'USD'),
        ]);

        self::assertSame(['5.00 EUR', '10.30 USD'], array_map(strval(...), $totals));
    }
}
