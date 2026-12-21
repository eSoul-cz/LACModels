<?php

namespace App\GameModels\Traits;

/**
 * For the models whose one-to-many relations (players of a game or a team, teams of a game) are persisted by the
 * models' own `save()` methods ({@see WithPlayers::savePlayers()}, {@see WithTeams::saveTeams()}); each row carries
 * its own foreign key.
 *
 * The ORM's synchronisation of those foreign keys cannot work here: the relations point to the abstract
 * `Player`/`Team` classes, which have no `TABLE`, so it ran `UPDATE models SET id_game = ...` on every update of a
 * stored game and the save failed.
 */
trait SavesRelationsManually
{

	protected function updateOneToManyRelations(bool $filterChanged = true): bool {
		return true;
	}

}
