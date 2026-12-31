<?php
declare(strict_types=1);

namespace App\GameModels\Factory;

use App\Services\Game\LegacyBridge\LegacyBridge;
use App\GameModels\Game\Game;
use App\GameModels\Game\Player;
use App\GameModels\Game\Team;
use App\Models\DataObjects\Game\MinimalGameRow;
use Dibi\Row;
use Lsr\Db\DB;
use Lsr\Helpers\Tools\Strings;
use Lsr\Orm\Model;
use Lsr\Orm\ModelRepository;

/**
 * Loads many games at once.
 *
 * Constructing one game loads its teams and players, and constructing each team loads its players again
 * ({@see \App\GameModels\Traits\WithTeams::loadTeams()}, {@see \App\GameModels\Traits\WithPlayers::loadPlayers()}),
 * which is 3 + (number of teams) queries per game. {@see self::preload()} runs one query per table and chunk of games
 * and hands the rows to those loaders, so the games, their teams and players come out of the same constructors without
 * a query of their own. {@see self::preloadHits()} does the same for the hit matrix of the players.
 *
 * The rows are single use and live only while {@see self::preload()} constructs the games. Everything that is not
 * preloaded (a model that was already loaded, a relation that is not served) loads exactly as before.
 */
final class GameBatchLoader
{
	/** Games (and players for the hits) loaded by one query: keeps the `IN` lists bounded. */
	private const int CHUNK = 200;

	/** @var array<class-string<Team>, array<int, list<Row>>> Team rows by team class and game id */
	private static array $teamRows = [];
	/** @var array<class-string<Player>, array<int, list<Row>>> Player rows by player class and game id */
	private static array $playerRowsByGame = [];
	/** @var array<class-string<Player>, array<int, list<Row>>> Player rows by player class and team id */
	private static array $playerRowsByTeam = [];

	/**
	 * Forget the rows preloaded for games that were never constructed (a request that failed half way).
	 *
	 * Called by StaticCache::clear().
	 */
	public static function clearStaticCache() : void {
		self::$teamRows = [];
		self::$playerRowsByGame = [];
		self::$playerRowsByTeam = [];
	}

	/**
	 * @param class-string<Team> $teamClass
	 *
	 * @return list<Row>|null Rows of the teams of the game, `null` when the game was not preloaded
	 */
	public static function takeTeamRows(string $teamClass, ?int $gameId) : ?array {
		if ($gameId === null) {
			return null; // a game that is not saved yet
		}
		$rows = self::$teamRows[$teamClass][$gameId] ?? null;
		unset(self::$teamRows[$teamClass][$gameId]);
		return $rows;
	}

	/**
	 * @param class-string<Player> $playerClass
	 *
	 * @return list<Row>|null Rows of the players of the game, `null` when the game was not preloaded
	 */
	public static function takePlayerRowsOfGame(string $playerClass, ?int $gameId) : ?array {
		if ($gameId === null) {
			return null;
		}
		$rows = self::$playerRowsByGame[$playerClass][$gameId] ?? null;
		unset(self::$playerRowsByGame[$playerClass][$gameId]);
		return $rows;
	}

	/**
	 * @param class-string<Player> $playerClass
	 *
	 * @return list<Row>|null Rows of the players of the team, `null` when the team was not preloaded
	 */
	public static function takePlayerRowsOfTeam(string $playerClass, ?int $teamId) : ?array {
		if ($teamId === null) {
			return null;
		}
		$rows = self::$playerRowsByTeam[$playerClass][$teamId] ?? null;
		unset(self::$playerRowsByTeam[$playerClass][$teamId]);
		return $rows;
	}

	/**
	 * Load the games (with their teams and players) that are not loaded yet.
	 *
	 * The loaded games are registered as model instances, so `Game::get()` and {@see GameFactory::getById()} return
	 * them without a query.
	 *
	 * @param iterable<Row|MinimalGameRow|\App\Models\DataObjects\Game\PlayerGamesGame> $games Rows with the `system` and `id_game` of the games
	 */
	public static function preload(iterable $games) : void {
		/** @var array<string, array<int, int>> $idsBySystem */
		$idsBySystem = [];
		foreach ($games as $game) {
			$system = (string) $game->system;
			$id = (int) $game->id_game;
			if (ModelRepository::getInstance(self::modelClass($system, 'Game'), $id) !== null) {
				continue;
			}
			$idsBySystem[$system][$id] = $id;
		}
		foreach ($idsBySystem as $system => $ids) {
			foreach (array_chunk(array_values($ids), self::CHUNK) as $chunk) {
				self::loadChunk($system, $chunk);
			}
		}
	}

	/**
	 * Load the hit matrix of all players of the games that do not have it yet (one query per chunk of players).
	 *
	 * @param iterable<Game> $games
	 */
	public static function preloadHits(iterable $games) : void {
		/** @var array<class-string<Player>, array<int, Player>> $playersByClass */
		$playersByClass = [];
		foreach ($games as $game) {
			foreach ($game->players as $player) {
				if ($player->hitsLoaded || !empty($player->hitPlayers) || $player->id === null) {
					continue;
				}
				$playersByClass[$player::class][$player->id] = $player;
			}
		}
		foreach ($playersByClass as $playerClass => $players) {
			$hitClass = str_replace('Player', 'PlayerHit', $playerClass);
			foreach (array_chunk(array_keys($players), self::CHUNK * 5) as $chunk) {
				$hits = [];
				$rows = LegacyBridge::select($hitClass::TABLE, 'id_player, id_target, count')
				          ->where('id_player IN %in', $chunk)
				          ->orderBy('id_player, id_target')
				          ->fetchAll(cache: false);
				foreach ($rows as $row) {
					$hits[(int) $row->id_player][] = $row;
				}
				foreach ($chunk as $playerId) {
					foreach ($hits[$playerId] ?? [] as $row) {
						$players[$playerId]->addHits($playerClass::get((int) $row->id_target), (int) $row->count);
					}
					$players[$playerId]->hitsLoaded = true;
				}
			}
		}
	}

	/**
	 * @param list<int> $ids Ids of the games of one system
	 */
	private static function loadChunk(string $system, array $ids) : void {
		/** @var class-string<Game> $gameClass */
		$gameClass = self::modelClass($system, 'Game');
		/** @var class-string<Team> $teamClass */
		$teamClass = self::modelClass($system, 'Team');
		/** @var class-string<Player> $playerClass */
		$playerClass = self::modelClass($system, 'Player');
		$gameKey = $gameClass::getPrimaryKey();
		$teamKey = $teamClass::getPrimaryKey();
		$playerKey = $playerClass::getPrimaryKey();

		$gameRows = LegacyBridge::select($gameClass::TABLE, '*')
		              ->where('%n IN %in', $gameKey, $ids)
		              ->orderBy('%n', $gameKey)
		              ->fetchAll(cache: false);
		if (empty($gameRows)) {
			return;
		}
		$teamRows = LegacyBridge::select($teamClass::TABLE, '*')
		              ->where('%n IN %in', $gameKey, $ids)
		              ->orderBy('%n', $teamKey)
		              ->fetchAll(cache: false);
		// The players of a game come in the order of the index the query of that one game uses (MariaDB picks the
		// `game_vest` index for small games and `id_game` for big ones), and pages list them in that order. A UNION of
		// one query per game keeps the choice of every game the same as when the games are loaded one by one.
		$playerQueries = [];
		foreach ($ids as $id) {
			$playerQueries[] = (string) LegacyBridge::select($playerClass::TABLE, '*')->where('%n = %i', $gameKey, $id);
		}
		$playerRows = DB::select()
		                ->from('%sql', '((' . implode(') UNION ALL (', $playerQueries) . ')) [players]')
		                ->fetchAll(cache: false);

		foreach ($ids as $id) {
			self::$teamRows[$teamClass][$id] = [];
			self::$playerRowsByGame[$playerClass][$id] = [];
		}
		foreach ($teamRows as $row) {
			self::$teamRows[$teamClass][(int) $row->$gameKey][] = $row;
			self::$playerRowsByTeam[$playerClass][(int) $row->$teamKey] = [];
		}
		foreach ($playerRows as $row) {
			self::$playerRowsByGame[$playerClass][(int) $row->$gameKey][] = $row;
		}
		// The players of a team are read by the team only, which is in the order of the primary key
		usort($playerRows, static fn(Row $a, Row $b) => $a->$playerKey <=> $b->$playerKey);
		foreach ($playerRows as $row) {
			if (isset($row->$teamKey)) {
				self::$playerRowsByTeam[$playerClass][(int) $row->$teamKey][] = $row;
			}
		}

		try {
			foreach ($gameRows as $row) {
				$gameClass::get((int) $row->$gameKey, $row);
			}
		} finally {
			// Whatever the constructors did not take must not outlive this call (workers handle many requests).
			foreach ($ids as $id) {
				unset(self::$teamRows[$teamClass][$id], self::$playerRowsByGame[$playerClass][$id]);
			}
			foreach ($teamRows as $row) {
				unset(self::$playerRowsByTeam[$playerClass][(int) $row->$teamKey]);
			}
		}
	}

	/**
	 * @return class-string<Model>
	 */
	private static function modelClass(string $system, string $model) : string {
		/** @var class-string<Model> $class */
		$class = 'App\\GameModels\\Game\\' . Strings::toPascalCase($system) . '\\' . $model;
		return $class;
	}
}
