<?php

/*
 * This file is part of BedrockProtocol.
 * Copyright (C) 2014-2022 PocketMine Team <https://github.com/pmmp/BedrockProtocol>
 *
 * BedrockProtocol is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol\types\command;

use Ramsey\Uuid\UuidInterface;
use function array_search;
use function strtolower;

class CommandOriginData{
	public const ORIGIN_PLAYER = "player";
	public const ORIGIN_BLOCK = "commandblock";
	public const ORIGIN_MINECART_BLOCK = "minecartcommandblock";
	public const ORIGIN_DEV_CONSOLE = "devconsole";
	public const ORIGIN_TEST = "test";
	public const ORIGIN_AUTOMATION_PLAYER = "automationplayer";
	public const ORIGIN_CLIENT_AUTOMATION = "clientautomation";
	public const ORIGIN_DEDICATED_SERVER = "dedicatedserver";
	public const ORIGIN_ENTITY = "entity";
	public const ORIGIN_VIRTUAL = "virtual";
	public const ORIGIN_GAME_ARGUMENT = "gameargument";
	public const ORIGIN_ENTITY_SERVER = "entityserver";
	public const ORIGIN_PRECOMPILED = "precompiled";
	public const ORIGIN_GAME_DIRECTOR_ENTITY_SERVER = "gamedirectorentityserver";
	public const ORIGIN_SCRIPTING = "scripting";
	public const ORIGIN_EXECUTE_CONTEXT = "executecontext";

	/** @var string[] origin names indexed by their value on the wire */
	private const TYPE_NAMES = [
		self::ORIGIN_PLAYER,
		self::ORIGIN_BLOCK,
		self::ORIGIN_MINECART_BLOCK,
		self::ORIGIN_DEV_CONSOLE,
		self::ORIGIN_TEST,
		self::ORIGIN_AUTOMATION_PLAYER,
		self::ORIGIN_CLIENT_AUTOMATION,
		self::ORIGIN_DEDICATED_SERVER,
		self::ORIGIN_ENTITY,
		self::ORIGIN_VIRTUAL,
		self::ORIGIN_GAME_ARGUMENT,
		self::ORIGIN_ENTITY_SERVER,
		self::ORIGIN_PRECOMPILED,
		self::ORIGIN_GAME_DIRECTOR_ENTITY_SERVER,
		self::ORIGIN_SCRIPTING,
		self::ORIGIN_EXECUTE_CONTEXT
	];

	public string $type;
	public UuidInterface $uuid;
	public string $requestId;
	public int $playerActorUniqueId;

	public static function typeName(int $id) : string{
		return self::TYPE_NAMES[$id] ?? (string) $id;
	}

	/**
	 * Returns the wire value of an origin type given by name. Unknown names resolve to the
	 * player origin, which is the only one a vanilla client sends.
	 */
	public static function typeId(string $name) : int{
		$position = array_search(strtolower($name), self::TYPE_NAMES, true);
		return $position === false ? 0 : $position;
	}
}
