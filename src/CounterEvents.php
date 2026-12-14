<?php
/*
 *  Author: Aaron Sollman
 *  Date:   12/13/26
 *  Time:   20:37
*/


namespace Foamycastle\Counter;

enum CounterEvents
{
    case Increment;
    case Decrement;
    case HitMax;
    case HitMin;
}
