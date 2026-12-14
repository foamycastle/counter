<?php
declare(strict_types=1);

namespace Foamycastle\Counter\Tests;

use Foamycastle\Counter\CounterEvents;
use Foamycastle\Counter\CounterException;
use Foamycastle\Counter\PositiveCounter;
use Foamycastle\Counter\RandomSeedCounter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The start value comes from a CSPRNG and cannot be controlled, so these tests
 * check properties that must hold for every start value rather than exact values.
 * The statistical tests use sample sizes where a false failure is astronomically
 * unlikely (noted on each test).
 */
#[CoversClass(RandomSeedCounter::class)]
final class RandomSeedCounterTest extends TestCase
{
    // ------------------------------------------------------------------
    // The random start
    // ------------------------------------------------------------------

    public static function ranges(): iterable
    {
        yield 'small positive'   => [0, 2];
        yield 'offset positive'  => [100, 110];
        yield 'negative'         => [-10, -1];
        yield 'spans zero'       => [-5, 5];
        yield 'near PHP_INT_MAX' => [PHP_INT_MAX - 5, PHP_INT_MAX];
        yield 'near PHP_INT_MIN' => [PHP_INT_MIN, PHP_INT_MIN + 5];
    }

    #[Test]
    #[DataProvider('ranges')]
    public function startIsAlwaysWithinRange(int $from, int $to): void
    {
        for ($i = 0; $i < 500; $i++) {
            $value = (new RandomSeedCounter($from, $to))->getValue();

            self::assertGreaterThanOrEqual($from, $value);
            self::assertLessThanOrEqual($to, $value);
        }
    }

    /**
     * Catches off-by-one errors at the bounds, e.g. drawing from $from..$to-1.
     * Chance of a false failure: about 3 * (2/3)^3000, effectively zero.
     */
    #[Test]
    public function everyValueInASmallRangeCanBeTheStart(): void
    {
        $seen = [];
        for ($i = 0; $i < 3000; $i++) {
            $seen[(new RandomSeedCounter(0, 2))->getValue()] = true;
        }
        ksort($seen);

        self::assertSame([0, 1, 2], array_keys($seen));
    }

    /**
     * Catches a heavily biased draw. Each of 3 values is expected about 1000 times
     * out of 3000 (standard deviation ~26); the allowed band is about 7.7 standard
     * deviations wide on each side, so a fair RNG essentially never fails it.
     */
    #[Test]
    public function startIsRoughlyUniform(): void
    {
        $counts = [0 => 0, 1 => 0, 2 => 0];
        for ($i = 0; $i < 3000; $i++) {
            $counts[(new RandomSeedCounter(0, 2))->getValue()]++;
        }

        foreach ($counts as $value => $count) {
            self::assertGreaterThan(800, $count, "value $value drawn too rarely");
            self::assertLessThan(1200, $count, "value $value drawn too often");
        }
    }

    /**
     * Catches an accidental constant start (e.g. always $from).
     * Chance of a false failure: 20 draws from a billion values all being equal.
     */
    #[Test]
    public function startVariesBetweenInstances(): void
    {
        $values = [];
        for ($i = 0; $i < 20; $i++) {
            $values[] = (new RandomSeedCounter(0, 1_000_000_000))->getValue();
        }

        self::assertGreaterThan(1, count(array_unique($values)));
    }

    #[Test]
    public function defaultConstructorStartsAtZeroOrOne(): void
    {
        self::assertContains((new RandomSeedCounter())->getValue(), [0, 1]);
    }

    // ------------------------------------------------------------------
    // Validation is inherited from PositiveCounter
    // ------------------------------------------------------------------

    public static function invalidArguments(): iterable
    {
        //                         from, to, step
        yield 'to equals from'     => [5, 5, 1];
        yield 'to below from'      => [10, 5, 1];
        yield 'zero step'          => [0, 10, 0];
        yield 'negative step'      => [0, 10, -1];
        yield 'step exceeds range' => [0, 10, 11];
        yield 'range too large'    => [PHP_INT_MIN, PHP_INT_MAX, 1];
    }

    #[Test]
    #[DataProvider('invalidArguments')]
    public function rejectsInvalidArguments(int $from, int $to, int $step): void
    {
        $this->expectException(CounterException::class);

        new RandomSeedCounter($from, $to, $step);
    }

    // ------------------------------------------------------------------
    // Counting from the random start
    // ------------------------------------------------------------------

    #[Test]
    public function incMovesUpByStepFromTheRandomStart(): void
    {
        $c = new RandomSeedCounter(0, 1000, 3);
        $start = $c->getValue();

        $c->inc();

        self::assertSame(min($start + 3, 1000), $c->getValue());
    }

    #[Test]
    public function decMovesDownByStepFromTheRandomStart(): void
    {
        $c = new RandomSeedCounter(0, 1000, 3);
        $start = $c->getValue();

        $c->dec();

        self::assertSame(max($start - 3, 0), $c->getValue());
    }

    #[Test]
    public function incClampsAtToWithoutWrap(): void
    {
        $c = new RandomSeedCounter(0, 9);

        self::assertSame(9, $c->inc(100)->getValue());
    }

    #[Test]
    public function decClampsAtFromWithoutWrap(): void
    {
        $c = new RandomSeedCounter(0, 9);

        self::assertSame(0, $c->dec(100)->getValue());
    }

    /** A full lap (10 steps of 1 over 10 values) must come back to the start, wherever that is. */
    #[Test]
    public function fullLapWithWrapReturnsToTheRandomStart(): void
    {
        $c = new RandomSeedCounter(0, 9, 1, true);
        $start = $c->getValue();

        for ($i = 0; $i < 10; $i++) {
            $c->inc();
        }
        self::assertSame($start, $c->getValue(), 'after a full lap up');

        for ($i = 0; $i < 10; $i++) {
            $c->dec();
        }
        self::assertSame($start, $c->getValue(), 'after a full lap down');
    }

    #[Test]
    public function incThenDecReturnsToTheRandomStart(): void
    {
        $c = new RandomSeedCounter(0, 9, 2, true);
        $start = $c->getValue();

        $c->inc(7)->dec(7);

        self::assertSame($start, $c->getValue());
    }

    #[Test]
    public function incrementEventReportsTheRandomStartAsOldValue(): void
    {
        $c = new RandomSeedCounter(0, 1000, 1);
        $start = $c->getValue();
        $old = null;
        $c->on(CounterEvents::Increment, function ($counter, int $o) use (&$old) { $old = $o; });

        $c->inc();

        self::assertSame($start, $old);
    }

    // ------------------------------------------------------------------
    // Range and iteration
    // ------------------------------------------------------------------

    #[Test]
    public function iterationCoversTheRangeRegardlessOfStart(): void
    {
        self::assertSame([0, 3, 6, 9], iterator_to_array(new RandomSeedCounter(0, 10, 3), false));
        self::assertCount(4, new RandomSeedCounter(0, 10, 3));
    }

    #[Test]
    public function movingTheRangeAboveTheValueClampsInsteadOfRedrawing(): void
    {
        $c = (new RandomSeedCounter(0, 9))->range(20, 30);

        self::assertSame(20, $c->getValue());
    }

    #[Test]
    public function movingTheRangeBelowTheValueClampsInsteadOfRedrawing(): void
    {
        $c = (new RandomSeedCounter(0, 9))->range(-10, -1);

        self::assertSame(-1, $c->getValue());
    }

    #[Test]
    public function wideningTheRangeKeepsTheRandomStart(): void
    {
        $c = new RandomSeedCounter(0, 9);
        $start = $c->getValue();

        $c->range(-100, 100);

        self::assertSame($start, $c->getValue());
    }

    // ------------------------------------------------------------------
    // Design guarantees
    // ------------------------------------------------------------------

    #[Test]
    public function isAPositiveCounter(): void
    {
        self::assertInstanceOf(PositiveCounter::class, new RandomSeedCounter(0, 9));
    }

    /** Final, so no subclass can replace the CSPRNG draw. */
    #[Test]
    public function isFinal(): void
    {
        self::assertTrue((new ReflectionClass(RandomSeedCounter::class))->isFinal());
    }
}
