<?php

declare(strict_types=1);

namespace App\GameModels\Game\Lasermaxx\GameModes;

use App\GameModels\Game\Lasermaxx\Evo5\Player;
use App\GameModels\Game\Lasermaxx\Evo6\Game as Evo6Game;
use App\GameModels\Game\Lasermaxx\Evo6\Player as Evo6Player;
use App\GameModels\Game\Lasermaxx\Game;
use App\GameModels\Game\Lasermaxx\Player as LaserMaxxPlayer;
use App\GameModels\Game\Lasermaxx\Team;
use Lsr\Lg\Results\Interface\Models\GameInterface;
use Throwable;

/**
 * Trait that contains modified recalculate scores methods for the LaserMaxx systems
 */
trait LaserMaxxScores
{
    /**
     * @template G of Game
     * @param  G  $game
     * @return void
     */
    public function recalculateScores(GameInterface $game): void {
        parent::recalculateScores($game);

        // Award the mode's bonus to players that do not have it yet (e.g. after the game mode was changed).
        // Players that already have their bonus (scoreBonus) keep it, so it is never added twice. Only the bonus is
        // awarded: the rest of the import's result modification (the remaining ammo) is not repeated.
        if ($this instanceof ScoreBonusMode) {
            $this->awardScoreBonus($game);
        }
    }

    /**
     * @template G of Game
     * @param  G  $game
     * @return void
     */
    protected function recalculateScoresPlayers(GameInterface $game): void {
        if ( ! isset($game->scoring)) {
            return;
        }
        try {
            if ($game instanceof Evo6Game) {
                $this->recalculateScoresPlayersEvo6($game);
                return;
            }

            /** @var Player $player */
            foreach ($game->players as $player) {
                // Sum powers score
                $player->scorePowers = ($player->bonus->agent * $game->scoring->agent) + ($player->bonus->shield * $game->scoring->shield) + ($player->bonus->invisibility * $game->scoring->invisibility) + ($player->bonus->machineGun * $game->scoring->machineGun);

                // Sum mine deaths score
                $player->scoreMines = $player->minesHits * $game->scoring->hitPod;

                // Reset score; the bonus of the game mode is kept, a bonus the mode does not award is dropped
                $player->score = 0;
                if ( ! ($this instanceof ScoreBonusMode)) {
                    $player->scoreBonus = 0;
                }

                // Add score for hits
                /** @phpstan-ignore method.alreadyNarrowedType */
                if ($this->isSolo()) {
                    $player->score += ($player->hits * $game->scoring->hitOther) + ($player->deaths * $game->scoring->deathOther);
                } else {
                    $player->score += ($player->hitsOther * $game->scoring->hitOther) + ($player->hitsOwn * $game->scoring->hitOwn) + ($player->deathsOther * $game->scoring->deathOther) + ($player->deathsOwn * $game->scoring->deathOwn);
                }

                // Add score for other stuff
                $player->score += ($player->shots * $game->scoring->shot) + $player->scoreMines + $player->scorePowers + $player->scoreBonus;
            }
        } catch (Throwable) {
        }
    }

    /**
     * Recalculate the EVO-6 score the way the console computes it (every component of `PACKY`).
     *
     * Power and penalty points are derived from their counts. The components that cannot be derived from the stored
     * game (accuracy, VIP, activity, encouragement, knockout, reality) keep the values downloaded from the packs.
     * The score the mode awards on top (`scoreBonus`) is kept; a mode that awards nothing resets it.
     */
    private function recalculateScoresPlayersEvo6(Evo6Game $game): void {
        $awardsBonus = $this instanceof ScoreBonusMode;

        /** @var Evo6Player $player */
        foreach ($game->players as $player) {
            if ( ! $awardsBonus) {
                $player->scoreBonus = 0;
            }

            $player->scorePowers = $player->bonuses * $game->scoring->power;
            $player->scorePenalty = $player->penaltyCount * $game->scoring->penalty;
            $player->scoreMines = $player->minesHits * $game->scoring->hitPod;

            if ($this->isSolo()) { // @phpstan-ignore method.alreadyNarrowedType
                $basic = ($player->hits * $game->scoring->hitOther) + ($player->deaths * $game->scoring->deathOther);
            } else {
                $basic = ($player->hitsOther * $game->scoring->hitOther) + ($player->hitsOwn * $game->scoring->hitOwn) + ($player->deathsOther * $game->scoring->deathOther) + ($player->deathsOwn * $game->scoring->deathOwn);
            }

            $player->score = $basic
                + ($player->shots * $game->scoring->shot)
                + $player->scoreMines
                + $player->scorePowers
                + $player->scorePenalty
                + $player->scoreAccuracy
                + $player->scoreVip
                + $player->scoreActivity
                + $player->scoreEncouragement
                + $player->scoreKnockout
                + $player->scoreReality
                + $player->scoreBonus;
        }
    }

    /**
     * Award a bonus on top of the score of a player.
     *
     * A team scores the sum of its players' scores, so the bonus goes to the team as well.
     *
     * @template G of Game
     * @template T of Team
     * @param  G  $game
     * @param  LaserMaxxPlayer<G, T>  $player
     */
    protected function addScoreBonus(GameInterface $game, LaserMaxxPlayer $player, int $bonus): void {
        $player->scoreBonus += $bonus;
        $player->score += $bonus;
        if ($player->team !== null) {
            $player->team->score += $bonus;
        }
    }
}
