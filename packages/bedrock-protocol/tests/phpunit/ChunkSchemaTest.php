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

use pocketmine\network\mcpe\protocol\types\ChunkPosition;
use pocketmine\network\mcpe\protocol\types\DimensionIds;
use pocketmine\network\mcpe\protocol\types\SubChunkPacketEntryCommon;
use pocketmine\network\mcpe\protocol\types\SubChunkPacketEntryWithoutCache;
use pocketmine\network\mcpe\protocol\types\SubChunkPacketEntryWithoutCacheList;
use pocketmine\network\mcpe\protocol\types\SubChunkPacketHeightMapInfo;
use pocketmine\network\mcpe\protocol\types\SubChunkPosition;
use pocketmine\network\mcpe\protocol\types\SubChunkPositionOffset;
use pocketmine\network\mcpe\protocol\types\SubChunkRequestResult;

/**
 * Chunk streaming packets. Schemas checked against Mojang's documentation for 1.26.70.
 */
final class ChunkSchemaTest extends MojangSchemaTestCase{

	public function testLevelChunk() : void{
		$packet = LevelChunkPacket::create(new ChunkPosition(-3, 7), DimensionIds::OVERWORLD, 24, false, null, "\x01\x02\x03");
		$this->assertEncodesToSchema("LevelChunkPacket", $packet, [
			"Chunk Position" => ["X" => -3, "Z" => 7],
			"Dimension Id" => ["value" => DimensionIds::OVERWORLD],
			"Sub-chunks Count" => 24,
			"Cache Enabled" => false,
			"Cache Metadata" => [],
			"Serialized Chunk Data" => "\x01\x02\x03",
			"Is Client Biome Update" => false
		]);
	}

	public function testLevelChunkWithCache() : void{
		$packet = LevelChunkPacket::create(new ChunkPosition(1, 2), DimensionIds::NETHER, 8, false, [0x1122334455667788, 1], "data", true);
		$this->assertEncodesToSchema("LevelChunkPacket", $packet, [
			"Chunk Position" => ["X" => 1, "Z" => 2],
			"Dimension Id" => ["value" => DimensionIds::NETHER],
			"Sub-chunks Count" => 8,
			"Cache Enabled" => true,
			"Cache Metadata" => [["Blob Id" => 0x1122334455667788], ["Blob Id" => 1]],
			"Serialized Chunk Data" => "data",
			"Is Client Biome Update" => true
		]);
	}

	public function testLevelChunkRequestMode() : void{
		$packet = LevelChunkPacket::create(new ChunkPosition(0, 0), DimensionIds::OVERWORLD, LevelChunkPacket::CLIENT_REQUEST_FULL_COLUMN, true, null, "biomes");
		$this->assertEncodesToSchema("LevelChunkPacket", $packet, [
			"Chunk Position" => ["X" => 0, "Z" => 0],
			"Dimension Id" => ["value" => DimensionIds::OVERWORLD],
			"Sub-chunks Count" => 0,
			"Client Request SubChunk Limit" => -1,
			"Cache Enabled" => false,
			"Cache Metadata" => [],
			"Serialized Chunk Data" => "biomes",
			"Is Client Biome Update" => false
		]);
	}

	public function testLevelChunkDecode() : void{
		$packet = $this->decodeFromSchema("LevelChunkPacket", new LevelChunkPacket(), [
			"Chunk Position" => ["X" => 5, "Z" => -5],
			"Dimension Id" => ["value" => DimensionIds::THE_END],
			"Sub-chunks Count" => 16,
			"Client Request SubChunk Limit" => 12,
			"Cache Enabled" => false,
			"Cache Metadata" => [],
			"Serialized Chunk Data" => "payload",
			"Is Client Biome Update" => true
		]);
		self::assertSame(5, $packet->getChunkPosition()->getX());
		self::assertSame(DimensionIds::THE_END, $packet->getDimensionId());
		self::assertTrue($packet->isClientSubChunkRequestsEnabled());
		self::assertSame(12, $packet->getSubChunkCount());
		self::assertFalse($packet->isCacheEnabled());
		self::assertSame("payload", $packet->getExtraPayload());
		self::assertTrue($packet->isClientBiomeUpdate());
	}

	public function testSubChunk() : void{
		$heights = [];
		for($i = 0; $i < 256; ++$i){
			$heights[] = $i % 17 - 1;
		}
		$entries = [
			new SubChunkPacketEntryWithoutCache(new SubChunkPacketEntryCommon(
				new SubChunkPositionOffset(1, -1, 0),
				SubChunkRequestResult::SUCCESS,
				"\x08\x00",
				new SubChunkPacketHeightMapInfo($heights),
				null
			)),
			new SubChunkPacketEntryWithoutCache(new SubChunkPacketEntryCommon(
				new SubChunkPositionOffset(-2, 3, 4),
				SubChunkRequestResult::SUCCESS_ALL_AIR,
				"",
				null,
				SubChunkPacketHeightMapInfo::allTooLow()
			))
		];
		$packet = SubChunkPacket::create(DimensionIds::OVERWORLD, new SubChunkPosition(100, -50, 200), new SubChunkPacketEntryWithoutCacheList($entries));

		$expectedHeights = [];
		for($z = 0; $z < 16; ++$z){
			$row = [];
			for($x = 0; $x < 16; ++$x){
				$row[] = (($z << 4) | $x) % 17 - 1;
			}
			$expectedHeights[] = $row;
		}

		$this->assertEncodesToSchema("SubChunkPacket", $packet, [
			"Cache Enabled" => false,
			"Dimension Type" => ["value" => DimensionIds::OVERWORLD],
			"Center Pos" => ["Subchunk Position X" => 100, "Subchunk Position Y" => -50, "Subchunk Position Z" => 200],
			"SubChunk Data" => [
				[
					"SubChunk Pos Offset" => ["Subchunk Offset X" => 1, "Subchunk Offset Y" => -1, "Subchunk Offset Z" => 0],
					"SubChunk Request Result" => "Success",
					"Serialized Sub Chunk" => "\x08\x00",
					"Height Map Data" => [
						"Height Map Type" => "HasData",
						"Subchunk Height Map" => $expectedHeights,
						"Render Height Map Type" => "AllCopied"
					]
				],
				[
					"SubChunk Pos Offset" => ["Subchunk Offset X" => -2, "Subchunk Offset Y" => 3, "Subchunk Offset Z" => 4],
					"SubChunk Request Result" => "SuccessAllAir",
					"Serialized Sub Chunk" => "",
					"Height Map Data" => [
						"Height Map Type" => "NoData",
						"Render Height Map Type" => "AllTooLow"
					]
				]
			]
		]);
	}
}
