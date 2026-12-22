<?php

declare(strict_types=1);

namespace App\GameModels;

use App\GameModels\Factory\GameBatchLoader;
use App\GameModels\Factory\GameFactory;
use App\GameModels\Factory\GameModeFactory;
use App\GameModels\Game\PlayerTrophy;
use App\GameModels\Game\PrintStyle;
use App\GameModels\Game\PrintTemplate;

/**
 * The single entry point to drop everything the game models keep in static properties.
 *
 * PHP-FPM starts every request with an empty process; a long-running worker (RoadRunner) does not, so what a request
 * leaves in a static property (a cache keyed by language or slug, a flag, rows preloaded for one request) reaches the
 * next one. The worker calls {@see self::clear()} before and after every request.
 *
 * Every class of the models that keeps a static property has a public `clearStaticCache()` that returns the properties
 * to their declared initial value; this class only calls them all. A new static property must be reset by the
 * `clearStaticCache()` of its class and that class must be listed here:
 * `StaticCacheTest` (in `tests/`) fails for a static property that is still dirty after {@see self::clear()}.
 */
final class StaticCache
{
    public static function clear(): void {
        GameBatchLoader::clearStaticCache();
        GameFactory::clearStaticCache();
        GameModeFactory::clearStaticCache();
        PlayerTrophy::clearStaticCache();
        PrintStyle::clearStaticCache();
        PrintTemplate::clearStaticCache();
    }
}
