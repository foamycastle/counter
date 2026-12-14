<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Date:   12/14/26
 *  Time:   11:36
*/


namespace Foamycastle\Counter;

use Random\Engine\Secure;
use Random\Randomizer;

/**
 * Cryptographically secure randomly-seeded counter
 */
final class RandomSeedCounter extends PositiveCounter
{
    public function __construct(int $from = 0, int $to = 1, int $step = 1, bool $autoWrap = false)
    {
        parent::__construct($from, $to, $step, $autoWrap);
        try {
            $this->value=new Randomizer(new Secure())->getInt($this->from, $this->to);
        }catch (\Random\RandomException $exception){
            throw new CounterException("Source of randomness could not be used", 0, $exception);
        }
    }

}