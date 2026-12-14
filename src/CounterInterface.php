<?php

/*
 *  Author: Aaron Sollman
 *  Date:   12/13/26
 *  Time:   12:03
*/

namespace Foamycastle\Counter;

interface CounterInterface extends \Countable, \IteratorAggregate
{
    function getValue(): int;
    function step(int $step): static;
    function inc(?int $step = null): static;
    function dec(?int $step = null): static;
    function from(int $from): static;
    function to(int $to): static;
    function autoWrap(bool $autoWrap): static;
}