# Laser arena control - GameModels

Vojík Tomáš <xvojik00@stud.vutbr.cz>

**Parent repository:** [Heroyt/LaserArenaControl](https://github.com/Heroyt/LaserArenaControl)

The purpose of this repository is to allow for usage of LAC models in different projects.

## Static caches

Some models and factories keep caches and flags in static properties. PHP-FPM starts every request with empty ones; a
long-running worker (RoadRunner) does not. A worker must call `App\GameModels\StaticCache::clear()` before and after every
request: it calls the public `clearStaticCache()` of every class that keeps a static property and returns the properties
to their declared initial value.

A new static property needs a declared initial value (`private static ?array $x = null;`, a static property cannot be
unset), a reset in `clearStaticCache()` of its class and, for a new class, a call in `StaticCache::clear()`.
`tests/StaticCacheTest.php` fails for a static property that is not covered (run it with the test suite of the application
that embeds the models).
