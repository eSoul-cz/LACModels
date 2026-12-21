<?php

declare(strict_types=1);

namespace App\GameModels\Game\Lasermaxx\GameModes;

use Lsr\Lg\Results\Interface\Models\GameInterface;

/**
 * A game mode that awards a score bonus to players (on top of what the console reports).
 *
 * The bonus part of the mode's result modification is separate from the rest of it, so that a recalculation of the
 * scores can award a missing bonus without touching the imported data (e.g. the remaining ammo).
 */
interface ScoreBonusMode
{
    /**
     * Award the bonus to the players that qualify and do not have it yet (never twice).
     *
     * @template G of \App\GameModels\Game\Lasermaxx\Game
     * @param  G  $game
     */
    public function awardScoreBonus(GameInterface $game): void;
}
