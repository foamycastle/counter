<?php
declare(strict_types=1);

namespace Foamycastle\Counter\Tests;

use Foamycastle\Counter\CounterEvents;
use Foamycastle\Counter\CounterException;
use Foamycastle\Counter\PositiveCounter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PositiveCounter::class)]
final class PositiveCounterTest extends TestCase
{
    /**
     * Call inc() or dec() $times times and collect the value before and after each call.
     *
     * @return list<int>
     */
    private static function sequence(PositiveCounter $c, string $method, int $times, ?int $step = null): array
    {
        $seq = [$c->getValue()];
        for ($i = 0; $i < $times; $i++) {
            $seq[] = $c->$method($step)->getValue();
        }
        return $seq;
    }

    // ------------------------------------------------------------------
    // Construction
    // ------------------------------------------------------------------

    #[Test]
    public function defaultConstructorWorks(): void
    {
        $c = new PositiveCounter();

        self::assertSame(0, $c->getValue());
    }

    #[Test]
    public function startsAtFrom(): void
    {
        self::assertSame(5, (new PositiveCounter(5, 10))->getValue());
        self::assertSame(-3, (new PositiveCounter(-3, 3, 2))->getValue());
    }

    #[Test]
    public function acceptsStepOfOne(): void
    {
        $c = new PositiveCounter(0, 10, 1);

        self::assertSame(1, $c->inc()->getValue());
    }

    public static function invalidRanges(): iterable
    {
        yield 'to equals from'   => [5, 5];
        yield 'to below from'    => [10, 5];
        yield 'negative, inverted' => [-1, -5];
    }

    #[Test]
    #[DataProvider('invalidRanges')]
    public function rejectsToNotGreaterThanFrom(int $from, int $to): void
    {
        $this->expectException(CounterException::class);
        $this->expectExceptionMessage("'To' must be greater than 'From'");

        new PositiveCounter($from, $to, 2);
    }

    public static function invalidSteps(): iterable
    {
        yield 'zero'     => [0];
        yield 'negative' => [-1];
    }

    #[Test]
    #[DataProvider('invalidSteps')]
    public function constructorRejectsNonPositiveStep(int $step): void
    {
        $this->expectException(CounterException::class);

        new PositiveCounter(0, 10, $step);
    }

    #[Test]
    public function rejectsRangeTooLargeForIntegerMath(): void
    {
        $this->expectException(CounterException::class);
        $this->expectExceptionMessage('Range too large');

        new PositiveCounter(PHP_INT_MIN, PHP_INT_MAX, 2);
    }

    // ------------------------------------------------------------------
    // inc()
    // ------------------------------------------------------------------

    public static function incSequences(): iterable
    {
        //                                   from, to, step, wrap, times, expected
        yield 'step 2, no wrap, clamps'     => [0, 9, 2, false, 6, [0, 2, 4, 6, 8, 9, 9]];
        yield 'step 3, wraps'               => [0, 9, 3, true, 6, [0, 3, 6, 9, 2, 5, 8]];
        yield 'step 3, lands exactly on to' => [0, 9, 3, false, 4, [0, 3, 6, 9, 9]];
        yield 'small range, wraps'          => [5, 8, 2, true, 6, [5, 7, 5, 7, 5, 7, 5]];
        yield 'negative range, wraps'       => [-3, 3, 2, true, 6, [-3, -1, 1, 3, -2, 0, 2]];
    }

    #[Test]
    #[DataProvider('incSequences')]
    public function incProducesExpectedSequence(int $from, int $to, int $step, bool $wrap, int $times, array $expected): void
    {
        $c = new PositiveCounter($from, $to, $step, $wrap);

        self::assertSame($expected, self::sequence($c, 'inc', $times));
    }

    #[Test]
    public function incStepOverridesConfiguredStep(): void
    {
        $c = new PositiveCounter(0, 20, 2);

        self::assertSame(5, $c->inc(5)->getValue());
        self::assertSame(7, $c->inc()->getValue(), 'override must not change the configured step');
    }

    #[Test]
    public function incWithStepLargerThanRangeWrapsMultipleLaps(): void
    {
        $c = new PositiveCounter(0, 9, 2, true);

        // 25 = two full laps of 10 values, plus 5
        self::assertSame([0, 5, 0, 5], self::sequence($c, 'inc', 3, 25));
    }

    #[Test]
    public function incWithStepLargerThanRangeClampsWithoutWrap(): void
    {
        $c = new PositiveCounter(0, 9, 2);

        self::assertSame(9, $c->inc(25)->getValue());
    }

    #[Test]
    #[DataProvider('invalidSteps')]
    public function incRejectsNonPositiveStep(int $step): void
    {
        $c = new PositiveCounter(0, 10, 2);

        $this->expectException(CounterException::class);
        $c->inc($step);
    }

    #[Test]
    public function incDoesNotOverflowNearIntMax(): void
    {
        $c = new PositiveCounter(0, PHP_INT_MAX - 1, 2, true);

        $c->inc(PHP_INT_MAX - 1);
        self::assertSame(PHP_INT_MAX - 1, $c->getValue());

        $c->inc(PHP_INT_MAX - 1);
        self::assertSame(PHP_INT_MAX - 2, $c->getValue());
    }

    // ------------------------------------------------------------------
    // dec()
    // ------------------------------------------------------------------

    public static function decSequences(): iterable
    {
        // Every counter starts at $from, so dec() hits the bottom immediately.
        //                                   from, to, step, wrap, times, expected
        yield 'no wrap, clamps at from'     => [0, 9, 2, false, 3, [0, 0, 0, 0]];
        yield 'step 3, wraps'               => [0, 9, 3, true, 6, [0, 7, 4, 1, 8, 5, 2]];
        yield 'small range, wraps'          => [5, 8, 2, true, 6, [5, 7, 5, 7, 5, 7, 5]];
        yield 'negative range, wraps'       => [-3, 3, 2, true, 6, [-3, 2, 0, -2, 3, 1, -1]];
    }

    #[Test]
    #[DataProvider('decSequences')]
    public function decProducesExpectedSequence(int $from, int $to, int $step, bool $wrap, int $times, array $expected): void
    {
        $c = new PositiveCounter($from, $to, $step, $wrap);

        self::assertSame($expected, self::sequence($c, 'dec', $times));
    }

    #[Test]
    public function decWithStepLargerThanRangeWrapsMultipleLaps(): void
    {
        $c = new PositiveCounter(0, 9, 2, true);

        // 25 = two full laps of 10 values, plus 5; from 0 that lands on 5
        self::assertSame([0, 5, 0, 5], self::sequence($c, 'dec', 3, 25));
    }

    #[Test]
    #[DataProvider('invalidSteps')]
    public function decRejectsNonPositiveStep(int $step): void
    {
        $c = new PositiveCounter(0, 10, 2);

        $this->expectException(CounterException::class);
        $c->dec($step);
    }

    public static function roundTripSteps(): iterable
    {
        yield 'small'        => [3];
        yield 'crosses edge' => [7];
        yield 'one full lap' => [10];
        yield 'many laps'    => [25];
    }

    #[Test]
    #[DataProvider('roundTripSteps')]
    public function incThenDecBySameStepReturnsToStart(int $step): void
    {
        $c = new PositiveCounter(0, 9, 2, true);
        $c->inc(4);

        $c->inc($step)->dec($step);

        self::assertSame(4, $c->getValue());
    }

    // ------------------------------------------------------------------
    // Events
    // ------------------------------------------------------------------

    #[Test]
    public function incrementEventReceivesCounterOldAndNewValue(): void
    {
        $calls = [];
        $c = new PositiveCounter(0, 9, 2);
        $c->on(CounterEvents::Increment, function ($counter, $old, $new) use (&$calls) {
            $calls[] = [$counter, $old, $new];
        });

        $c->inc();

        self::assertCount(1, $calls);
        self::assertSame($c, $calls[0][0]);
        self::assertSame([0, 2], [$calls[0][1], $calls[0][2]]);
    }

    #[Test]
    public function decrementEventReceivesCounterOldAndNewValue(): void
    {
        $calls = [];
        $c = new PositiveCounter(0, 9, 2);
        $c->inc(5);
        $c->on(CounterEvents::Decrement, function ($counter, $old, $new) use (&$calls) {
            $calls[] = [$old, $new];
        });

        $c->dec();

        self::assertSame([[5, 3]], $calls);
    }

    #[Test]
    public function listenersSeeTheUpdatedValue(): void
    {
        $seen = null;
        $c = new PositiveCounter(0, 9, 2);
        $c->on(CounterEvents::Increment, function (PositiveCounter $counter) use (&$seen) {
            $seen = $counter->getValue();
        });

        $c->inc();

        self::assertSame(2, $seen);
    }

    #[Test]
    public function hitMaxFiresWithZeroLapsWhenLandingOnTo(): void
    {
        $laps = [];
        $c = new PositiveCounter(0, 9, 3);
        $c->on(CounterEvents::HitMax, function ($counter, int $n) use (&$laps) { $laps[] = $n; });

        $c->inc()->inc();        // 3, 6: no event yet
        self::assertSame([], $laps);

        $c->inc();               // 9
        self::assertSame([0], $laps);
    }

    #[Test]
    public function hitMaxReportsLapCountWhenWrapping(): void
    {
        $laps = [];
        $c = new PositiveCounter(0, 9, 2, true);
        $c->on(CounterEvents::HitMax, function ($counter, int $n) use (&$laps) { $laps[] = $n; });

        $c->inc(25);             // two full laps, lands on 5
        $c->inc(5);              // passes 9, wraps once, lands on 0

        self::assertSame([2, 1], $laps);
    }

    #[Test]
    public function hitMinFiresWhenLandingOnFromAndWhenWrapping(): void
    {
        $laps = [];
        $c = new PositiveCounter(0, 9, 3, true);
        $c->inc(6);
        $c->on(CounterEvents::HitMin, function ($counter, int $n) use (&$laps) { $laps[] = $n; });

        $c->dec()->dec();        // 3, 0: lands on from
        $c->dec();               // wraps to 7

        self::assertSame([0, 1], $laps);
    }

    #[Test]
    public function listenersRunInRegistrationOrder(): void
    {
        $order = [];
        $c = (new PositiveCounter(0, 9, 2))
            ->on(CounterEvents::Increment, function () use (&$order) { $order[] = 'a'; })
            ->on(CounterEvents::Increment, function () use (&$order) { $order[] = 'b'; }, 'named')
            ->on(CounterEvents::Increment, function () use (&$order) { $order[] = 'c'; });

        $c->inc();

        self::assertSame(['a', 'b', 'c'], $order);
    }

    #[Test]
    public function offRemovesNamedListenerCaseInsensitively(): void
    {
        $fired = 0;
        $c = (new PositiveCounter(0, 9, 2))
            ->on(CounterEvents::Increment, function () use (&$fired) { $fired++; }, 'Logger');

        $c->off(CounterEvents::Increment, 'LOGGER')->inc();

        self::assertSame(0, $fired);
    }

    #[Test]
    public function numericNameDoesNotCollideWithAnonymousListener(): void
    {
        $order = [];
        $c = (new PositiveCounter(0, 9, 2))
            ->on(CounterEvents::Increment, function () use (&$order) { $order[] = 'anon'; })
            ->on(CounterEvents::Increment, function () use (&$order) { $order[] = 'named'; }, '0');

        $c->inc();
        self::assertSame(['anon', 'named'], $order);

        $order = [];
        $c->off(CounterEvents::Increment, '0')->inc();
        self::assertSame(['anon'], $order);
    }

    // ------------------------------------------------------------------
    // count() and iteration
    // ------------------------------------------------------------------

    public static function iterationCases(): iterable
    {
        yield 'step divides range'        => [0, 10, 2, [0, 2, 4, 6, 8, 10]];
        yield 'step does not divide'      => [0, 10, 3, [0, 3, 6, 9]];
        yield 'negative range'            => [-3, 3, 2, [-3, -1, 1, 3]];
        yield 'near PHP_INT_MAX'          => [PHP_INT_MAX - 10, PHP_INT_MAX, 3,
                                              [PHP_INT_MAX - 10, PHP_INT_MAX - 7, PHP_INT_MAX - 4, PHP_INT_MAX - 1]];
    }

    #[Test]
    #[DataProvider('iterationCases')]
    public function iteratesFromToInSteps(int $from, int $to, int $step, array $expected): void
    {
        $c = new PositiveCounter($from, $to, $step);

        self::assertSame($expected, iterator_to_array($c, false));
    }

    #[Test]
    #[DataProvider('iterationCases')]
    public function countMatchesNumberOfIteratedValues(int $from, int $to, int $step, array $expected): void
    {
        self::assertCount(count($expected), new PositiveCounter($from, $to, $step));
    }

    #[Test]
    public function iterationDoesNotChangeTheValue(): void
    {
        $c = new PositiveCounter(0, 10, 2);
        $c->inc();

        foreach ($c as $_) {
        }

        self::assertSame(2, $c->getValue());
    }

    #[Test]
    public function iteratingAHugeRangeIsLazy(): void
    {
        $c = new PositiveCounter(0, PHP_INT_MAX - 1, 2);

        foreach ($c as $v) {
            self::assertSame(0, $v);
            return;
        }
        self::fail('iterator yielded nothing');
    }

    // ------------------------------------------------------------------
    // Fluent setters
    // ------------------------------------------------------------------

    #[Test]
    public function settersReturnTheSameInstance(): void
    {
        $c = new PositiveCounter(0, 10, 2);

        self::assertSame($c, $c->to(20));
        self::assertSame($c, $c->from(1));
        self::assertSame($c, $c->step(3));
        self::assertSame($c, $c->autoWrap(true));
    }

    #[Test]
    public function rangeMovesBothBoundsUpwardAtOnce(): void
    {
        $c = (new PositiveCounter(0, 3, 2))->range(5, 10);

        self::assertSame(5, $c->getValue());
        self::assertSame([5, 7, 9], iterator_to_array($c, false));
    }

    #[Test]
    public function rangeMovesBothBoundsDownwardAtOnce(): void
    {
        $c = new PositiveCounter(10, 20, 2);

        $c->range(-5, 0);

        self::assertSame(0, $c->getValue());
        self::assertSame([-5, -3, -1], iterator_to_array($c, false));
    }

    #[Test]
    public function rangeKeepsValueThatIsAlreadyInside(): void
    {
        $c = new PositiveCounter(0, 20, 2);
        $c->inc(7);

        $c->range(5, 15);

        self::assertSame(7, $c->getValue());
    }

    #[Test]
    public function fromAloneCannotMovePastTo(): void
    {
        $this->expectException(CounterException::class);

        (new PositiveCounter(0, 3, 2))->from(5);
    }

    #[Test]
    public function toAloneCannotMoveBelowFrom(): void
    {
        $this->expectException(CounterException::class);

        (new PositiveCounter(5, 10, 2))->to(3);
    }

    #[Test]
    public function fromMovesValueUpIntoRange(): void
    {
        $c = (new PositiveCounter(0, 20, 2))->from(5);

        self::assertSame(5, $c->getValue());
    }

    #[Test]
    public function toMovesValueDownIntoRange(): void
    {
        $c = new PositiveCounter(0, 20, 2);
        $c->inc(15);

        $c->to(10);

        self::assertSame(10, $c->getValue());
    }

    #[Test]
    public function fromEqualToToIsRejected(): void
    {
        $this->expectException(CounterException::class);

        (new PositiveCounter(0, 10, 2))->from(10);
    }

    #[Test]
    public function toEqualToFromIsRejected(): void
    {
        $this->expectException(CounterException::class);

        (new PositiveCounter(5, 10, 2))->to(5);
    }

    #[Test]
    public function stepSetterChangesStep(): void
    {
        $c = (new PositiveCounter(0, 20, 2))->step(5);

        self::assertSame(5, $c->inc()->getValue());
    }

    #[Test]
    #[DataProvider('invalidSteps')]
    public function stepSetterRejectsNonPositiveStep(int $step): void
    {
        $this->expectException(CounterException::class);

        (new PositiveCounter(0, 10, 2))->step($step);
    }

    #[Test]
    public function autoWrapSetterEnablesWrapping(): void
    {
        $c = (new PositiveCounter(0, 9, 3))->autoWrap(true);

        self::assertSame([0, 3, 6, 9, 2], self::sequence($c, 'inc', 4));
    }

    #[Test]
    public function autoWrapSetterDisablesWrapping(): void
    {
        $c = (new PositiveCounter(0, 9, 3, true))->autoWrap(false);

        self::assertSame([0, 3, 6, 9, 9], self::sequence($c, 'inc', 4));
    }
}
