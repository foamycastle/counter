<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Date:   12/13/26
 *  Time:   12:02
*/

namespace Foamycastle\Counter;

use JetBrains\PhpStorm\ExpectedValues;

abstract class AbstractCounter implements CounterInterface
{

    /**
     * @var int The counter's current value
     */
    protected int $value=0;

    /**
     * @var int The increment or decrement step of the counter
     */
    protected int $step;

    protected int $from;
    protected int $to;
    protected bool $autoWrap=false;

    /**
     * Contains callable references to fire
     * @var array<string,array<int|string,callable>
     */
    protected array $counterEvents = [];

    /**
     * Add an event listener to the given event class stack
     * @param CounterEvents $event The event class
     * @param callable $callable The event listener
     * @param string|null $name The optional case-insensitive name used for later removal
     * @return $this
     */
    final public function on(#[ExpectedValues(valuesFromClass: CounterEvents::class)]CounterEvents $event, callable $callable, ?string $name=null):static
    {

        if($name === null) {
            $this->counterEvents[$event->name][] = $callable;
        }else{
            $name = strtolower($name);
            unset($this->counterEvents[$event->name]["name: ".$name]);
            $this->counterEvents[$event->name]["name: ".$name] = $callable;
        }
        return $this;
    }

    /**
     * Remove an event listener from the given event class stack
     * @param CounterEvents $event The event class
     * @param string $name The case-insensitive name of the event
     * @return $this
     */
    final public function off(CounterEvents $event, string $name):static
    {
        $name = strtolower($name);
        unset($this->counterEvents[$event->name]["name: ".$name]);
        return $this;
    }

    /**
     * Dispatch a stack of listeners in the order they were registered
     * @param CounterEvents $event The event class
     * @param mixed ...$args Arguments to pass to the listener
     * @return void
     */
    final protected function callEvent(CounterEvents $event, mixed ...$args):void
    {
        $listeners=$this->counterEvents[$event->name] ?? [];
        foreach ($listeners as $name=>$callable) {
            $callable($this, ...$args);
        }
    }

    final public function getValue(): int
    {
        return $this->value;
    }
    public function range(int $from, int $to): static
    {
        self::assertValid($from, $to, $this->step);

        $this->from  = $from;
        $this->to    = $to;
        $this->value = max($from, min($this->value, $to));   // keep value inside the new range

        return $this;
    }
    protected static function assertValid(int $from, int $to, int $step): void
    {
        if ($to <= $from) {
            throw new CounterException("'To' must be greater than 'From'");
        }
        if ($to - $from >= PHP_INT_MAX) {
            throw new CounterException('Range too large');
        }
        if ($step < 1) {
            throw new CounterException('Step must be greater than 0');
        }
        if ($step > $to - $from) {
            throw new CounterException('Step must not exceed ' . ($to - $from));
        }
    }

}