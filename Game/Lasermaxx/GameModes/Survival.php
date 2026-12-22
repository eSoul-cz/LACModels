<?php

declare(strict_types=1);

namespace App\GameModels\Game\Lasermaxx\GameModes;

use App\GameModels\Factory\GameModeFactory;
use App\GameModels\Game\GameModes\CustomResultsMode;
use App\GameModels\Game\GameModes\Deathmatch;
use App\GameModels\Game\Lasermaxx\Evo6\Game as Evo6Game;
use App\GameModels\Game\Lasermaxx\Game;
use App\GameModels\Game\Lasermaxx\Player as LaserMaxxPlayer;
use App\Gate\Screens\Results\LaserMaxxSurvivalResultsScreen;
use Lsr\Lg\Results\Interface\Models\GameInterface;
use Lsr\Lg\Results\Interface\Models\ModifyScoresMode;
use Lsr\Orm\Attributes\Factory;
use Lsr\Orm\Attributes\PrimaryKey;

/**
 * Special LaserMaxx game mode
 */
#[PrimaryKey('id_mode')]
#[Factory(GameModeFactory::class)] // @phpstan-ignore-line
class Survival extends Deathmatch implements CustomResultsMode, ModifyScoresMode, ScoreBonusMode
{
    use LaserMaxxScores;


    public string $name = 'Survival';

    /**
     * Get a template file containing custom results
     *
     * @return string Path to template file
     */
    public function getCustomResultsTemplate(): string {
        return 'survival';
    }

    /**
     * Get a template file containing the custom gate results
     *
     * @return string Path to template file
     */
    public function getCustomGateScreen(): string {
        return LaserMaxxSurvivalResultsScreen::class;
    }

    /**
     * Add 1000 score to surviving players (never twice: a player that has the bonus keeps it).
     *
     * A player survives with lives left and ammo left, both decided from the game's saved data.
     *
     * @template G of Game
     * @param  G  $game
     * @return void
     */
    public function awardScoreBonus(GameInterface $game): void {
        foreach ($game->players as $player) {
            if ($player->scoreBonus === 0 && $this->hasAmmoLeft($game, $player) && $player->getRemainingLives() > 0) {
                $this->addScoreBonus($game, $player, 1000);
            }
        }
    }

    /**
     * The import: award the bonus, then (EVO-5) replace the ammo the console reports with the ammo the game was given
     * less the shots. (A recalculation only awards the bonus and leaves the imported ammo as it is.)
     *
     * @template G of Game
     * @param  G  $game
     * @return void
     */
    public function modifyResults(GameInterface $game): void {
        $this->awardScoreBonus($game);
        if ($game instanceof Evo6Game) {
            // The ammo of the console is the only ammo EVO-6 has (the game's ammo is the size of a clip): keep it.
            return;
        }
        foreach ($game->players as $player) {
            $player->ammoRest = max($game->ammo - $player->shots, 0);
        }
    }

    /**
     * @template G of Game
     * @param  G  $game
     * @param  LaserMaxxPlayer<G, *>  $player
     */
    private function hasAmmoLeft(GameInterface $game, LaserMaxxPlayer $player): bool {
        // EVO-6: the ammo the console reports, saved as it is. EVO-5: the ammo the game was given less the shots (what
        // the import saves in `ammoRest`), computed from the game: `ammoRest` holds the console's value in a game that
        // was imported in another game mode.
        if ($game instanceof Evo6Game) {
            return $player->ammoRest > 0;
        }
        return $game->ammo > $player->shots;
    }
}
