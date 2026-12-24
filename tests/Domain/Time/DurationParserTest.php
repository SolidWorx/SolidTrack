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

namespace App\Tests\Domain\Time;

use const JSON_THROW_ON_ERROR;
use App\Domain\Time\DurationParser;
use App\Domain\Time\InvalidDuration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function file_get_contents;
use function json_decode;

/**
 * The vectors in tests/fixtures/duration-cases.json are shared with the browser's parser
 * (tests/js/duration_parser.test.ts), so the two read the same text the same way.
 */
#[CoversClass(DurationParser::class)]
#[CoversClass(InvalidDuration::class)]
final class DurationParserTest extends TestCase
{
    #[DataProvider('validCases')]
    public function testReadsALengthOfTime(string $input, int $seconds): void
    {
        self::assertSame($seconds, DurationParser::parse($input));
    }

    #[DataProvider('invalidCases')]
    public function testRefusesWhatIsNotALengthOfTime(string $input): void
    {
        $this->expectException(InvalidDuration::class);

        DurationParser::parse($input);
    }

    public function testABareNumberIsHoursUpToTheLimitAndMinutesAboveIt(): void
    {
        $limit = DurationParser::BARE_HOURS_UP_TO;

        self::assertSame($limit * 3600, DurationParser::parse((string) $limit));
        self::assertSame(($limit + 1) * 60, DurationParser::parse((string) ($limit + 1)));
    }

    public function testAtMostADay(): void
    {
        self::assertSame(DurationParser::MAX_SECONDS, DurationParser::parse('24h'));
        self::assertSame(DurationParser::MAX_SECONDS, DurationParser::parse('1440m'));

        $this->expectException(InvalidDuration::class);
        DurationParser::parse('24:00:01');
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function validCases(): iterable
    {
        foreach (self::cases()['valid'] as $case) {
            yield '"' . $case['input'] . '"' => [$case['input'], $case['seconds']];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCases(): iterable
    {
        foreach (self::cases()['invalid'] as $input) {
            yield '"' . $input . '"' => [$input];
        }
    }

    /**
     * @return array{valid: list<array{input: string, seconds: int}>, invalid: list<string>}
     */
    private static function cases(): array
    {
        /** @var array{valid: list<array{input: string, seconds: int}>, invalid: list<string>} $cases */
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../../fixtures/duration-cases.json'), true, flags: JSON_THROW_ON_ERROR);

        return $cases;
    }
}
