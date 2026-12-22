<?php

declare(strict_types=1);

/**
 * @author Tomáš Vojík <xvojik00@stud.fit.vutbr.cz>, <vojik@wboy.cz>
 */

namespace App\GameModels\Game\Lasermaxx\GameModes;

use App\GameModels\Factory\GameModeFactory;
use App\GameModels\Game\GameModes\CustomLoadMode;
use App\Tools\GameLoading\LasermaxxLoadData;
use Lsr\Orm\Attributes\Factory;
use Lsr\Orm\Attributes\PrimaryKey;

/**
 * Special LaserMaxx game mode
 */
#[PrimaryKey('id_mode')]
#[Factory(GameModeFactory::class)] // @phpstan-ignore-line
class TmaSolo extends Deathmatch implements CustomLoadMode
{
    use LaserMaxxScores;

    public string $name = 'T.M.A. - solo';

    public function getNewGameScriptToRun(): string {
        return '';
    }

    /**
     * Every player of a solo T.M.A. game is loaded into the red team (team 0), also as the solo team of the file.
     *
     * Team T.M.A. assigns the colours as usual.
     */
    public function modifyGameDataBeforeLoad(LasermaxxLoadData $loadData, array $data): LasermaxxLoadData {
        foreach ($loadData->players as $player) {
            $player->team = '0';
        }
        $loadData->soloTeam = 0;
        return $loadData;
    }
}
