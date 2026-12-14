<?php
declare (strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Date:   12/13/26
 *  Time:   21:38
*/


namespace Foamycastle\Counter;

use ArrayIterator;
use Foamycastle\Counter\AbstractCounter;
use Generator;
use Traversable;

class PositiveCounter extends AbstractCounter
{

    public function __construct(
        int $from = 0,
        int $to = 1,
        int $step = 1,
        bool $autoWrap=false
    )
    {
        self::assertValid($from, $to, $step);
        $this->to = $to;
        $this->from = $from;
        $this->step = $step;
        $this->autoWrap = $autoWrap;
        $this->value = $from;
    }

    /**
     * @inheritDoc
     */
    public function getIterator(): Generator
    {
        for ($v = $this->from; $v <= $this->to; $v += $this->step) {
            yield $v;
            if ($v > $this->to - $this->step) break;   // stop before $v += step overflows
        }
    }

    /**
     * @inheritDoc
     */
    public function count(): int
    {
        return intdiv($this->to - $this->from, $this->step) + 1;
    }

    function inc(?int $step = null): static
    {
        $step ??= $this->step;
        if ($step < 1) {
            throw new CounterException('Step must be greater than 0');
        }

        $old  = $this->value;
        $room = $this->to - $old;            // distance left to $to; can't overflow
        $laps = 0;

        if ($step <= $room) {
            $new = $old + $step;             // normal case: still in range
        } elseif (!$this->autoWrap) {
            $new = $this->to;                // no wrap: clamp at the top
        } else {
            $span = $this->to - $this->from + 1;   // values in the range, inclusive
            $laps = intdiv($step, $span);          // whole laps inside the step
            $rem  = $step % $span;                 // movement left after those laps
            if ($rem <= $room) {
                $new = $old + $rem;
            } else {
                $new = $this->from + ($rem - $room - 1); // -1: $to -> $from costs one step
                $laps++;
            }
        }

        $this->value = $new;          // update state first...

        // ...then notify. HitMax fires when we land on $to or pass it.
        if ($new === $this->to || $laps > 0) {
            $this->callEvent(CounterEvents::HitMax, $laps);
        }
        $this->callEvent(CounterEvents::Increment, $old, $new);

        return $this;
    }

    function dec(?int $step = null): static
    {
        $step ??= $this->step;
        if ($step < 1) {
            throw new CounterException('Step must be greater than 0');
        }

        $old  = $this->value;
        $room = $old - $this->from;          // distance left to $from; can't overflow
        $laps = 0;

        if ($step <= $room) {
            $new = $old - $step;             // normal case: still in range
        } elseif (!$this->autoWrap) {
            $new = $this->from;              // no wrap: clamp at the bottom
        } else {
            $span = $this->to - $this->from + 1;   // values in the range, inclusive
            $laps = intdiv($step, $span);          // whole laps inside the step
            $rem  = $step % $span;                 // movement left after those laps
            if ($rem <= $room) {
                $new = $old - $rem;
            } else {
                $new = $this->to - ($rem - $room - 1); // -1: $from -> $to costs one step
                $laps++;
            }
        }

        $this->value = $new;          // update state first...

        // ...then notify. HitMin fires when we land on $from or pass it.
        if ($new === $this->from || $laps > 0) {
            $this->callEvent(CounterEvents::HitMin, $laps);
        }
        $this->callEvent(CounterEvents::Decrement, $old, $new);

        return $this;
    }

    public function from(int $from): static
    {
        return $this->range($from, $this->to);
    }

    public function to(int $to): static
    {
        return $this->range($this->from, $to);
    }

    public function step(int $step): static
    {
        self::assertValid($this->from, $this->to, $step);
        $this->step = $step;
        return $this;
    }

    function autoWrap(bool $autoWrap): static
    {
        $this->autoWrap = $autoWrap;
        return $this;
    }
}