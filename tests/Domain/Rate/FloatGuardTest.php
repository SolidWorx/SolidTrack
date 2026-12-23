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

use const T_DNUMBER;
use const T_DOUBLE_CAST;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use function array_map;
use function dirname;
use function file_get_contents;
use function implode;
use function is_array;
use function is_file;
use function preg_match_all;
use function sort;
use function str_replace;
use function token_get_all;

/**
 * Money, hours and rates are exact: nothing in the code that works them out may use a float.
 *
 * The guard reads the source of the rate, report and usage-summary code and fails on the word "float",
 * a float cast, a float literal or the float functions, comments and docblock types included.
 */
#[CoversNothing]
final class FloatGuardTest extends TestCase
{
    /**
     * @var list<string> directories and files, relative to the project root
     */
    private const array GUARDED = [
        'src/Domain/Rate',
        'src/Domain/Report',
        'src/Stats/UsageSummary.php',
    ];

    public function testTheMoneyCodeHasNoFloats(): void
    {
        $violations = [];
        foreach ($this->guardedFiles() as $file) {
            $source = file_get_contents($file);
            self::assertIsString($source);
            foreach (self::violations($source) as $violation) {
                $violations[] = str_replace($this->root() . '/', '', $file) . ': ' . $violation;
            }
        }

        self::assertSame([], $violations, "Floats are not allowed in money code:\n" . implode("\n", $violations));
    }

    public function testTheGuardCoversTheCodeItClaimsTo(): void
    {
        $files = array_map(fn (string $file): string => str_replace($this->root() . '/', '', $file), $this->guardedFiles());

        self::assertContains('src/Domain/Rate/AmountCalculator.php', $files);
        self::assertContains('src/Domain/Report/ReportQuery.php', $files);
        self::assertContains('src/Stats/UsageSummary.php', $files);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function floatsThatMustBeCaught(): iterable
    {
        yield 'a float type' => ['<?php function f(float $x): void {}'];
        yield 'a float return type' => ['<?php function f(): ?float { return null; }'];
        yield 'a docblock type' => ["<?php\n/** @var array<string, float> \$amounts */\n\$amounts = [];"];
        yield 'a float cast' => ['<?php $x = (float) "1.5";'];
        yield 'a double cast' => ['<?php $x = (double) "1.5";'];
        yield 'a float literal' => ['<?php $x = 0.0;'];
        yield 'an exponent literal' => ['<?php $x = 1e3;'];
        yield 'is_float' => ['<?php if (is_float($x)) {}'];
        yield 'floatval' => ['<?php $x = floatval("1");'];
        yield 'a mixed case type' => ['<?php function f(Float $x): void {}'];
    }

    #[DataProvider('floatsThatMustBeCaught')]
    public function testTheGuardFailsWhenAFloatIsReintroduced(string $source): void
    {
        self::assertNotSame([], self::violations($source));
    }

    public function testTheGuardAcceptsExactCode(): void
    {
        $source = <<<'PHP'
            <?php
            /** @param list<int> $minor integers and decimal strings are exact */
            function f(int $minor, string $decimal): int { return $minor + (int) $decimal + 3600; }
            PHP;

        self::assertSame([], self::violations($source));
    }

    /**
     * @return list<string>
     */
    private static function violations(string $source): array
    {
        $violations = [];

        if (preg_match_all('/\b(?:float|double|is_float|is_double|floatval|doubleval)\b/i', $source, $matches) > 0) {
            foreach ($matches[0] as $word) {
                $violations[] = 'uses "' . $word . '"';
            }
        }

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && ($token[0] === T_DNUMBER || $token[0] === T_DOUBLE_CAST)) {
                $violations[] = 'has the float ' . ($token[0] === T_DNUMBER ? 'literal ' : 'cast ') . $token[1] . ' on line ' . $token[2];
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function guardedFiles(): array
    {
        $files = [];
        foreach (self::GUARDED as $path) {
            $absolute = $this->root() . '/' . $path;
            if (is_file($absolute)) {
                $files[] = $absolute;

                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
