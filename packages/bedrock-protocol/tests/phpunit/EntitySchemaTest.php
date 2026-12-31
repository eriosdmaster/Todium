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
use pocketmine\network\mcpe\protocol\types\entity\BlockPosMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\ByteMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\CompoundTagMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\IntMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\Vec3MetadataProperty;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\network\mcpe\protocol\types\ChunkPosition;
use pocketmine\nbt\tag\ListTag;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;

/**
 * Entity spawning and metadata. Schemas checked against Mojang's documentation for 1.26.70.
 */
final class EntitySchemaTest extends MojangSchemaTestCase{

	private const FLAG_KEY = EntityMetadataProperties::FLAGS;
	private const NAME_KEY = EntityMetadataProperties::NAMETAG;
	private const VARIANT_KEY = EntityMetadataProperties::VARIANT;
	private const POS_KEY = 6; //key IDs are arbitrary integers
	private const AIR_KEY = 7;
	private const POS_2_KEY = 55; //an arbitrary key for a Vec3 property

		/**
	 * @param mixed $value
	 * @return array<string, mixed>
	 */
private static function entry(int $variant, string $type, $value) : array{
		return [SchemaCodec::VARIANT => $variant, SchemaCodec::VALUE => ["Type" => $type, "Value" => $value]];
	}

	public function testEntityMetadataEntries() : void{
		$metadata = [
			self::FLAG_KEY => new \pocketmine\network\mcpe\protocol\types\entity\LongMetadataProperty(1),
			self::VARIANT_KEY => new IntMetadataProperty(5),
			self::NAME_KEY => new StringMetadataProperty("Todium"),
			self::POS_KEY => new BlockPosMetadataProperty(new \pocketmine\network\mcpe\protocol\types\BlockPosition(1, -2, 3)),
			self::POS_2_KEY => new Vec3MetadataProperty(new Vector3(0.5, 1.5, 2.5)),
			self::AIR_KEY => new IntMetadataProperty(300)
		];
		$packet = SetActorDataPacket::create(42, $metadata, new PropertySyncData([], []), 77);
		$this->assertEncodesToSchema("SetActorDataPacket", $packet, [
			"Target Runtime ID" => ["Actor Runtime ID" => 42],
			"Actor Data" => ["Data" => [
				["ID" => self::FLAG_KEY, "Payload" => self::entry(7, "Int64", 1)],
				["ID" => self::VARIANT_KEY, "Payload" => self::entry(2, "Int", 5)],
				["ID" => self::NAME_KEY, "Payload" => self::entry(4, "String", "Todium")],
				["ID" => self::POS_KEY, "Payload" => self::entry(6, "Pos", ["X" => 1, "Y" => -2, "Z" => 3])],
				["ID" => self::POS_2_KEY, "Payload" => self::entry(8, "Vec3", ["X" => 0.5, "Y" => 1.5, "Z" => 2.5])],
				["ID" => self::AIR_KEY, "Payload" => self::entry(2, "Int", 300)]
			]],
			"Synched Properties" => ["Int Entries List" => [], "Float Entries List" => []],
			"Tick" => ["Input tick" => 77]
		]);
	}

	public function testAddItemActor() : void{
		$packet = AddItemActorPacket::create(
			1001,
			7,
			new ItemStackWrapper(3, new ItemStack(300, 0, 1, 1500, "")),
			new Vector3(1.0, 2.0, 3.0),
			null,
			[self::FLAG_KEY => new \pocketmine\network\mcpe\protocol\types\entity\LongMetadataProperty(0)],
			true
		);
		$this->assertEncodesToSchema("AddItemActorPacket", $packet, [
			"Target Actor ID" => ["Actor Unique ID" => 1001],
			"Target Runtime ID" => ["Actor Runtime ID" => 7],
			"Item" => ["Id" => 300, "Stack size" => 1, "Aux value" => 0, "Net Id Variant" => 3, "Block Runtime Id" => 1500, "User Data Buffer" => ""],
			"Position" => ["X" => 1.0, "Y" => 2.0, "Z" => 3.0],
			"Velocity" => ["X" => 0.0, "Y" => 0.0, "Z" => 0.0],
			"Entity Data" => ["Data" => [
				["ID" => self::FLAG_KEY, "Payload" => self::entry(7, "Int64", 0)]
			]],
			"Is From Fishing" => true
		]);
	}

	public function testMetadataDecode() : void{
		$packet = $this->decodeFromSchema("SetActorDataPacket", new SetActorDataPacket(), [
			"Target Runtime ID" => ["Actor Runtime ID" => 9],
			"Actor Data" => ["Data" => [
				["ID" => self::FLAG_KEY, "Payload" => self::entry(0, "Byte", 1)],
				["ID" => self::NAME_KEY, "Payload" => self::entry(4, "String", "x")]
			]],
			"Synched Properties" => ["Int Entries List" => [], "Float Entries List" => []],
			"Tick" => ["Input tick" => 1]
		]);
		$metadata = $packet->metadata;
		$flags = $metadata[self::FLAG_KEY];
		$name = $metadata[self::NAME_KEY];
		self::assertInstanceOf(ByteMetadataProperty::class, $flags);
		self::assertInstanceOf(StringMetadataProperty::class, $name);
		self::assertSame(1, $flags->getValue());
		self::assertSame("x", $name->getValue());
	}

	public function testMetadataRejectsInconsistentVariant() : void{
		$this->assertRejectsSchemaTree("SetActorDataPacket", new SetActorDataPacket(), [
			"Target Runtime ID" => ["Actor Runtime ID" => 9],
			"Actor Data" => ["Data" => [
				["ID" => self::FLAG_KEY, "Payload" => self::entry(2, "Byte", 1)]
			]],
			"Synched Properties" => ["Int Entries List" => [], "Float Entries List" => []],
			"Tick" => ["Input tick" => 1]
		]);
	}
}
