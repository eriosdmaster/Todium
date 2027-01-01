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

namespace pocketmine\network\mcpe\protocol;

use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\BoolGameRule;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\network\mcpe\protocol\types\DimensionIds;
use pocketmine\network\mcpe\protocol\types\EditorWorldType;
use pocketmine\network\mcpe\protocol\types\Experiments;
use pocketmine\network\mcpe\protocol\types\GameMode;
use pocketmine\network\mcpe\protocol\types\GeneratorType;
use pocketmine\network\mcpe\protocol\types\IntGameRule;
use pocketmine\network\mcpe\protocol\types\LevelSettings;
use pocketmine\network\mcpe\protocol\types\MultiplayerGameVisibility;
use pocketmine\network\mcpe\protocol\types\NetworkPermissions;
use pocketmine\network\mcpe\protocol\types\PlayerMovementSettings;
use pocketmine\network\mcpe\protocol\types\PlayerPermissions;
use pocketmine\network\mcpe\protocol\types\ServerJoinInformation;
use pocketmine\network\mcpe\protocol\types\ServerTelemetryData;
use pocketmine\network\mcpe\protocol\types\SpawnSettings;
use pocketmine\network\mcpe\protocol\types\StoreEntryPointInfo;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;
use Ramsey\Uuid\Uuid;

/**
 * StartGamePacket. Schema checked against Mojang's documentation for 1.26.70.
 */
final class StartGameSchemaTest extends MojangSchemaTestCase{

	public function testStartGame() : void{
		$levelSettings = new LevelSettings();
		$levelSettings->seed = -1;
		$levelSettings->spawnSettings = new SpawnSettings(SpawnSettings::BIOME_TYPE_DEFAULT, "", DimensionIds::OVERWORLD);
		$levelSettings->worldGamemode = GameMode::SURVIVAL;
		$levelSettings->difficulty = 2;
		$levelSettings->spawnPosition = new BlockPosition(0, 64, 0);
		$levelSettings->hasAchievementsDisabled = true;
		$levelSettings->time = 6000;
		$levelSettings->eduEditionOffer = 0;
		$levelSettings->rainLevel = 0.0;
		$levelSettings->lightningLevel = 0.0;
		$levelSettings->commandsEnabled = true;
		$levelSettings->gameRules = [
			"naturalregeneration" => new BoolGameRule(false, false),
			"maxcommandforkdelay" => new IntGameRule(10, true),
			"mobsattackangrycats" => new BoolGameRule(true, false)
		];
		$levelSettings->experiments = new Experiments([], false);
		$levelSettings->editorLevelMigrationVersion = 1;

		$playerProperties = CompoundTag::create()->setTag("test", new IntTag(7));
		$packet = StartGamePacket::create(
			1001,
			1001,
			GameMode::CREATIVE,
			new Vector3(16.5, 64.0, -32.5),
			10.0,
			90.0,
			new CacheableNbt($playerProperties),
			$levelSettings,
			"",
			"Todium Server",
			"",
			false,
			new PlayerMovementSettings(0, true),
			0,
			0,
			"",
			true,
			"Todium 1.0.0",
			Uuid::fromString(Uuid::NIL),
			false,
			false,
			new NetworkPermissions(true),
			true,
			new ServerJoinInformation(null, new StoreEntryPointInfo("store", "Store"), null),
			new ServerTelemetryData("server", "scenario", "world", "owner"),
			[],
			12345
		);


		$encodedProperties = (new CacheableNbt($playerProperties))->getEncodedNbt();
		$rules = [
			["Rule Name" => "naturalregeneration", "Rule Can Be Modified" => false, "Rule Value" => [SchemaCodec::VARIANT => 1, SchemaCodec::VALUE => false]],
			["Rule Name" => "maxcommandforkdelay", "Rule Can Be Modified" => true, "Rule Value" => [SchemaCodec::VARIANT => 2, SchemaCodec::VALUE => 10]],
			["Rule Name" => "mobsattackangrycats", "Rule Can Be Modified" => false, "Rule Value" => [SchemaCodec::VARIANT => 1, SchemaCodec::VALUE => true]]
		];
		$this->assertEncodesToSchema("StartGamePacket", $packet, [
			"Entity ID" => ["Actor Unique ID" => 1001],
			"Runtime ID" => ["Actor Runtime ID" => 1001],
			"Game Type" => "Creative",
			"Position" => ["X" => 16.5, "Y" => 64.0, "Z" => -32.5],
			"Rotation" => ["X" => 10.0, "Y" => 90.0],
			"Settings" => [
				"Seed" => -1,
				"Spawn Settings" => ["Spawn Biome Type" => "Default", "User Defined Biome Name" => "", "Dimension" => 0],
				"Generator Type" => "Overworld",
				"Game Type" => "Survival",
				"Is Hardcore" => false,
				"Game Difficulty" => "Normal",
				"Default Spawn Block Position" => ["X" => 0, "Y" => 64, "Z" => 0],
				"Achievements Disabled" => true,
				"Editor World Type" => "NonEditor",
				"Is Created In Editor" => false,
				"Is Exported From Editor" => false,
				"Editor Level Migration Version" => "EditorAchievements",
				"Day Cycle Stop Time" => 6000,
				"Education Edition Offer" => "None",
				"Education Features Enabled" => false,
				"Education Product ID" => "",
				"Rain Level" => 0.0,
				"Lightning Level" => 0.0,
				"Has Confirmed Platform Locked Content" => false,
				"Multiplayer Game Intent" => true,
				"LAN Broadcast Intent" => true,
				"Xbox Live Broadcast Setting" => "Public",
				"Platform Broadcast Setting" => "Public",
				"Commands Enabled" => true,
				"Texture Packs Required" => true,
				"Rule Data" => ["Rules List" => $rules],
				"Experiments" => ["Toggles" => [], "ExperimentsEverToggled" => false],
				"Has Bonus Chest Enabled" => false,
				"Start With Map Enabled" => false,
				"Player Permissions" => "Member",
				"Server Chunk Tick Range" => 4,
				"Has Locked Behavior Pack" => false,
				"Has Locked Resource Pack" => false,
				"Is From Locked Template" => false,
				"Use Msa Gamertags Only" => false,
				"Is From World Template" => false,
				"Is World Template Option Locked" => false,
				"Only Spawn V1 Villagers" => false,
				"Persona Disabled" => false,
				"Custom Skins Disabled" => false,
				"Emote Chat Muted" => false,
				"Base Game Version" => ProtocolInfo::MINECRAFT_VERSION_NETWORK,
				"Limited World Width" => 0,
				"Limited World Depth" => 0,
				"Nether Type" => true,
				"Edu Shared Uri Resource" => ["Button Name" => "", "Link Uri" => ""],
				"Chat Restriction Level" => "None",
				"Disable Player Interactions" => false,
				"Server Editor Connection Policy" => "MatchWorldType",
				"Allow Anonymous Block Drops In Editor Worlds" => false
			],
			"Level ID" => "",
			"Level Name" => "Todium Server",
			"Template Content Identity" => "",
			"Is Trial" => false,
			"Movement Settings" => ["Rewind History Size" => 0, "Server Authoritative Block Breaking" => true],
			"Level Current Time" => 0,
			"Enchantment Seed" => 0,
			"Block Properties" => [],
			"Multiplayer Correlation Id" => "",
			"Enable Item Stack Net Manager" => true,
			"Server Version" => "Todium 1.0.0",
			"Player Property Data" => [SchemaCodec::NBT => base64_encode($encodedProperties)],
			"Server Block Type Registry Checksum" => 12345,
			"World Template ID" => ["Most Significant Bits" => 0, "Least Significant Bits" => 0],
			"Server Enabled ClientSide Generation" => false,
			"BlockNetworkIds Are Hashes" => false,
			"NetworkPermissions" => ["Server Auth Sound Enabled" => true],
			"Server Configuration Join Info" => [
				"clientStoreEntryPoint" => ["storeId" => "store", "storeName" => "Store"],
				"managedChat" => ["Enabled" => true]
			],
			"Server Telemetry Data" => ["Server Id" => "server", "Scenario Id" => "scenario", "World Id" => "world", "Owner Id" => "owner"]
		]);
	}

	public function testStartGameDecodeReadsManagedChatFlag() : void{
		$tree = [
			"Entity ID" => ["Actor Unique ID" => 5],
			"Runtime ID" => ["Actor Runtime ID" => 5],
			"Game Type" => "Survival",
			"Position" => ["X" => 0.0, "Y" => 1.0, "Z" => 0.0],
			"Rotation" => ["X" => 0.0, "Y" => 0.0],
			"Settings" => [
				"Seed" => 0,
				"Spawn Settings" => ["Spawn Biome Type" => "Default", "User Defined Biome Name" => "", "Dimension" => 0],
				"Generator Type" => "Overworld",
				"Game Type" => "Survival",
				"Is Hardcore" => false,
				"Game Difficulty" => "Peaceful",
				"Default Spawn Block Position" => ["X" => 0, "Y" => 0, "Z" => 0],
				"Achievements Disabled" => true,
				"Editor World Type" => "NonEditor",
				"Is Created In Editor" => false,
				"Is Exported From Editor" => false,
				"Editor Level Migration Version" => "Legacy",
				"Day Cycle Stop Time" => -1,
				"Education Edition Offer" => "None",
				"Education Features Enabled" => false,
				"Education Product ID" => "",
				"Rain Level" => 0.0,
				"Lightning Level" => 0.0,
				"Has Confirmed Platform Locked Content" => false,
				"Multiplayer Game Intent" => true,
				"LAN Broadcast Intent" => true,
				"Xbox Live Broadcast Setting" => "Public",
				"Platform Broadcast Setting" => "Public",
				"Commands Enabled" => true,
				"Texture Packs Required" => true,
				"Rule Data" => ["Rules List" => []],
				"Experiments" => ["Toggles" => [], "ExperimentsEverToggled" => false],
				"Has Bonus Chest Enabled" => false,
				"Start With Map Enabled" => false,
				"Player Permissions" => "Member",
				"Server Chunk Tick Range" => 4,
				"Has Locked Behavior Pack" => false,
				"Has Locked Resource Pack" => false,
				"Is From Locked Template" => false,
				"Use Msa Gamertags Only" => false,
				"Is From World Template" => false,
				"Is World Template Option Locked" => false,
				"Only Spawn V1 Villagers" => false,
				"Persona Disabled" => false,
				"Custom Skins Disabled" => false,
				"Emote Chat Muted" => false,
				"Base Game Version" => "",
				"Limited World Width" => 0,
				"Limited World Depth" => 0,
				"Nether Type" => true,
				"Edu Shared Uri Resource" => ["Button Name" => "", "Link Uri" => ""],
				"Override Force Experimental Gameplay" => false,
				"Chat Restriction Level" => "None",
				"Disable Player Interactions" => false,
				"Server Editor Connection Policy" => "MatchWorldType",
				"Allow Anonymous Block Drops In Editor Worlds" => false
			],
			"Level ID" => "",
			"Level Name" => "world",
			"Template Content Identity" => "",
			"Is Trial" => false,
			"Movement Settings" => ["Rewind History Size" => 0, "Server Authoritative Block Breaking" => true],
			"Level Current Time" => 0,
			"Enchantment Seed" => 0,
			"Block Properties" => [["Block Name" => "minecraft:air", "Block Definition" => [SchemaCodec::NBT => base64_encode((new CacheableNbt(CompoundTag::create()))->getEncodedNbt())]]],
			"Multiplayer Correlation Id" => "",
			"Enable Item Stack Net Manager" => true,
			"Server Version" => "",
			"Player Property Data" => [SchemaCodec::NBT => base64_encode((new CacheableNbt(CompoundTag::create()))->getEncodedNbt())],
			"Server Block Type Registry Checksum" => 0,
			"World Template ID" => ["Most Significant Bits" => 0, "Least Significant Bits" => 0],
			"Server Enabled ClientSide Generation" => false,
			"BlockNetworkIds Are Hashes" => false,
			"NetworkPermissions" => ["Server Auth Sound Enabled" => false],
			"Server Telemetry Data" => ["Server Id" => "", "Scenario Id" => "", "World Id" => "", "Owner Id" => ""]
		];
		$packet = $this->decodeFromSchema("StartGamePacket", new StartGamePacket(), $tree);
		self::assertFalse($packet->isLoggingChat);
		self::assertNull($packet->serverJoinInformation);
		self::assertSame(0, $packet->levelSettings->editorLevelMigrationVersion);

		$tree["Server Configuration Join Info"] = ["managedChat" => ["Enabled" => true]];
		$packet = $this->decodeFromSchema("StartGamePacket", new StartGamePacket(), $tree);
		self::assertTrue($packet->isLoggingChat);
		self::assertNotNull($packet->serverJoinInformation);
		self::assertTrue($packet->serverJoinInformation->isManagedChatEnabled());
	}
}
