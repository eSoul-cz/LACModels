<?php

declare(strict_types=1);

namespace App\GameModels\Game\Lasermaxx\Evo6\GameModes;

use App\GameModels\Factory\GameModeFactory;
use App\GameModels\Game\Lasermaxx\Evo6\Game;
use App\GameModels\Game\Lasermaxx\GameModes\ScoreBonusMode;
use Lsr\Lg\Results\Interface\Models\GameInterface;
use Lsr\Lg\Results\Interface\Models\ModifyScoresMode;
use Lsr\Orm\Attributes\Factory;
use Lsr\Orm\Attributes\PrimaryKey;

#[
    PrimaryKey('id_mode'),
    Factory(GameModeFactory::class) // @phpstan-ignore argument.type
]
class SensorTag extends Deathmatch implements ModifyScoresMode, ScoreBonusMode
{
    public string $name = 'Sensor Tag';

    /**
     * @template G of Game
     * @param  G  $game
     * @return void
     */
    public function modifyResults(GameInterface $game): void {
        $this->awardScoreBonus($game);
    }

    /**
     * @template G of Game
     * @param  G  $game
     * @return void
     */
    public function awardScoreBonus(GameInterface $game): void {
        // The players that already have the bonus keep it (it is never added twice)
        foreach ($game->players as $player) {
            if ($player->scoreBonus === 0 && $player->getRemainingLives() > 0) {
                $this->addScoreBonus($game, $player, 1000);
            }
        }
    }
}
