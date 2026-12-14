# foamycastle/counter

Configurable integer counters for PHP. Count up or down by a step, within a range, and either stop at the ends or wrap around. Listen for events as the counter moves. `RandomSeedCounter` starts at a cryptographically secure random value.

## Requirements

- PHP 8.4 or later

## Installation

The package isn't on Packagist yet. Add the GitHub repository to your project's `composer.json`:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/foamycastle/counter" }
    ]
}
```

Then require it:

```bash
composer require foamycastle/counter:dev-main
```

## Quick start

```php
use Foamycastle\Counter\PositiveCounter;

$counter = new PositiveCounter(from: 0, to: 9, step: 3, autoWrap: true);

$counter->inc();            // 3
$counter->inc();            // 6
$counter->inc();            // 9
$counter->inc();            // 2  (passed 9, wrapped around to 0, 1, 2)
$counter->dec();            // 9  (passed 0, wrapped around to 9)

echo $counter->getValue();  // 9
```

## Counters

### `PositiveCounter`

```php
new PositiveCounter(int $from = 0, int $to = 1, int $step = 1, bool $autoWrap = false)
```

- **The range is inclusive.** `from: 0, to: 9` holds the ten values 0 through 9.
- **The counter starts at `$from`.**
- **`inc()` and `dec()` move by the step.** Pass a number to move by a different amount for one call only: `$counter->inc(5)`. The step you can pass here may be larger than the range.
- Methods that change the counter return the counter, so calls can be chained: `$counter->inc()->inc()->getValue()`.

### Reaching the ends of the range

With `autoWrap` off (the default), the counter **stops at the end** of the range:

```php
$counter = new PositiveCounter(0, 9, 3);

$counter->inc()->inc()->inc();   // 9
$counter->inc();                 // still 9
```

With `autoWrap` on, the counter **wraps around**. Going from `to` back to `from` counts as one step, and a single move can wrap more than once:

```php
$counter = new PositiveCounter(0, 9, 2, autoWrap: true);

$counter->inc(25);   // 5  (two full laps of 10 values, then 5 more)
```

Large ranges and steps are handled without integer overflow, including ranges next to `PHP_INT_MAX` and `PHP_INT_MIN`.

### `RandomSeedCounter`

```php
use Foamycastle\Counter\RandomSeedCounter;

$counter = new RandomSeedCounter(from: 1, to: 100);

$counter->getValue();   // a random value from 1 to 100
$counter->inc();        // counts normally from there
```

It takes the same arguments as `PositiveCounter` and counts the same way. The only difference is the starting value: it's drawn once, when the counter is created, from the whole range (not only values on the step grid). The draw uses PHP's cryptographically secure random number generator (`Random\Engine\Secure`).

- **The class is `final`,** so a subclass can't replace the secure random draw.
- **The start can't be seeded or reproduced.** That's a consequence of using a secure random source.
- **Changing the range later doesn't draw a new value.** It moves the value into the new range, as described below.

## Changing the configuration

```php
$counter->range(int $from, int $to);  // change both ends at once
$counter->from(int $from);            // change one end
$counter->to(int $to);
$counter->step(int $step);
$counter->autoWrap(bool $autoWrap);
```

To move a range, use `range()`. Changing one end at a time can fail partway through: on a 0..3 counter, `from(5)` throws because 5 is above the current `to`.

If the current value falls outside the new range, it's moved to the nearest end:

```php
$counter = new PositiveCounter(0, 9, 2);
$counter->inc(7);                 // 7

$counter->range(20, 30);          // 20
```

### Rules

The constructor and every setter enforce the same rules, and throw a `Foamycastle\Counter\CounterException` when one is broken:

| Rule | Example that throws |
|---|---|
| `to` must be greater than `from` | `new PositiveCounter(5, 5)` |
| The step must be at least 1 | `->step(0)` |
| The step can't exceed `to - from` | `new PositiveCounter(0, 10, 11)` |
| The range must fit integer math (`to - from < PHP_INT_MAX`) | `new PositiveCounter(PHP_INT_MIN, PHP_INT_MAX)` |

The step limit applies only to the configured step. A one-off step passed to `inc()` or `dec()` can be any positive number.

## Events

Listen for the counter's movements with `on()`:

```php
use Foamycastle\Counter\CounterEvents;
use Foamycastle\Counter\PositiveCounter;

$counter = new PositiveCounter(0, 9, 3, autoWrap: true);

$counter
    ->on(CounterEvents::Increment, function (PositiveCounter $c, int $old, int $new) {
        echo "inc $old -> $new\n";
    })
    ->on(CounterEvents::HitMax, function (PositiveCounter $c, int $laps) {
        echo "hit max, laps: $laps\n";
    }, 'max-logger');

$counter->inc()->inc()->inc()->inc();
```

Output:

```
inc 0 -> 3
inc 3 -> 6
hit max, laps: 0
inc 6 -> 9
hit max, laps: 1
inc 9 -> 2
```

| Event | Fires | Listener arguments |
|---|---|---|
| `Increment` | after every `inc()` | `$counter, int $old, int $new` |
| `Decrement` | after every `dec()` | `$counter, int $old, int $new` |
| `HitMax` | when `inc()` lands on `to` or wraps past it | `$counter, int $laps` |
| `HitMin` | when `dec()` lands on `from` or wraps past it | `$counter, int $laps` |

- **`$laps` counts how many times the move wrapped:** 0 when the counter just landed on the end.
- **`HitMax` and `HitMin` fire before `Increment` and `Decrement`.**
- **Listeners run after the value has changed,** so `$counter->getValue()` inside a listener returns the new value.
- **With `autoWrap` off, `HitMax` and `HitMin` fire on every call while the counter is held at the end,** not only on the first arrival.
- **Several listeners can listen for the same event.** They run in the order they were added.

### Removing listeners

To remove a listener later, give it a name when you add it, then pass the same name to `off()`:

```php
$counter->off(CounterEvents::HitMax, 'max-logger');
```

Names are case-insensitive. Adding a listener with a name that's already used for that event replaces the old listener. Listeners added without a name can't be removed.

## Iteration and `count()`

A counter can be used in `foreach` to go through every value on the step grid, from `from` to `to`:

```php
$counter = new PositiveCounter(0, 10, 3);

foreach ($counter as $value) {
    echo $value, ' ';       // 0 3 6 9
}

count($counter);            // 4
```

- **Iteration doesn't change the counter's value** and doesn't fire events. It always starts at `from`, wherever the counter currently is.
- **Values are generated one at a time,** so iterating a huge range uses almost no memory.

## Running the tests

```bash
composer install
vendor/bin/phpunit
```

## License

MIT. See [LICENSE](LICENSE).
