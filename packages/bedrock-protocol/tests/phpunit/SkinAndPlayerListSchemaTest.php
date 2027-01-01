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

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\types\PlayerListEntry;
use pocketmine\network\mcpe\protocol\types\skin\PersonaPieceTintColor;
use pocketmine\network\mcpe\protocol\types\skin\PersonaSkinPiece;
use pocketmine\network\mcpe\protocol\types\skin\SkinAnimation;
use pocketmine\network\mcpe\protocol\types\skin\SkinData;
use pocketmine\network\mcpe\protocol\types\skin\SkinImage;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;
use Ramsey\Uuid\Uuid;

/**
 * Skins and the player list. Schemas checked against Mojang's documentation for 1.26.70.
 */
final class SkinAndPlayerListSchemaTest extends MojangSchemaTestCase{

	private const NIL = ["Most Significant Bits" => 0, "Least Significant Bits" => 0];

	private function skin() : SkinData{
		return new SkinData(
			"skin-id",
			"playfab-id",
			"{}",
			new SkinImage(1, 2, "\xff\x00\x00\xff\x00\xff\x00\xff"),
			[new SkinAnimation(new SkinImage(1, 1, "\x01\x02\x03\x04"), 1, 2.5, 0)],
			new SkinImage(0, 0, ""),
			"geometry",
			"1.26.70",
			"animation",
			"cape-id",
			"full-id",
			SkinData::ARM_SIZE_SLIM,
			"#ff8040c0",
			[new PersonaSkinPiece("piece", "facial_hair", "12345678-1111-2222-3333-444444444444", true, "product")],
			[new PersonaPieceTintColor("eyes", ["#ff0000ff", "#00ff00ff", "#0000ffff"])],
			true,
			false,
			true,
			false,
			true,
			true
		);
	}

		/** @return array<string, mixed> */
private function skinTree(bool $trusted) : array{
		return [
			"ID" => "skin-id",
			"ResourcePatch" => "{}",
			"ImageData" => ["Width" => 2, "Height" => 1, "ImageBytes" => [255, 0, 0, 255, 0, 255, 0, 255]],
			"AnimatedImageData" => [[
				"SkinImage" => ["Width" => 1, "Height" => 1, "ImageBytes" => [1, 2, 3, 4]],
				"AnimatedTextureType" => "Face",
				"Frames" => 2.5,
				"AnimationExpression" => "Linear"
			]],
			"CapeImageData" => ["Width" => 0, "Height" => 0, "ImageBytes" => []],
			"GeometryData" => "geometry",
			"GeometryDataMinEngineVersion" => "1.26.70",
			"AnimationData" => "animation",
			"CapeID" => "cape-id",
			"FullID" => "full-id",
			"ArmSize" => "Slim",
			"SkinColor" => ["Color" => 0xff8040c0 - 0x100000000],
			"PersonaPieces" => [[
				"PieceId" => "piece",
				"PieceType" => "FacialHair",
				"PackId" => ["Most Significant Bits" => 0x1234567811112222, "Least Significant Bits" => 0x3333444444444444],
				"IsDefaultPiece" => true,
				"ProductId" => "product"
			]],
			"PieceTintColors" => [
				"Eyes" => ["Colors" => [["Color" => 0xff0000ff - 0x100000000], ["Color" => 0x00ff00ff], ["Color" => 0x0000ffff], ["Color" => 0]]]
			],
			"IsPremium" => false,
			"IsPersona" => true,
			"IsPersonaCapeOnClassicSkin" => false,
			"IsPrimaryUser" => true,
			"OverridesPlayerAppearance" => true,
			"TrustedSkinFlag" => $trusted ? "True" : "False",
			"ProfileHash" => ""
		];
	}

	public function testPlayerSkin() : void{
		$packet = PlayerSkinPacket::create(Uuid::fromString(Uuid::NIL), "old", "new", $this->skin());
		$this->assertEncodesToSchema("PlayerSkinPacket", $packet, [
			"UUID" => self::NIL,
			"Serialized Skin" => $this->skinTree(true),
			"Localized New Skin Name" => "new",
			"Localized Old Skin Name" => "old"
		]);
	}

	public function testPlayerSkinRoundTrip() : void{
		$skin = $this->skin();
		$packet = PlayerSkinPacket::create(Uuid::fromString(Uuid::NIL), "old", "new", $skin);
		$bytes = new ByteBufferWriter();
		$packet->encode($bytes);
		$decoded = new PlayerSkinPacket();
		$decoded->decode(new ByteBufferReader($bytes->getData()));
		$again = new ByteBufferWriter();
		$decoded->encode($again);
		self::assertSame($bytes->getData(), $again->getData(), "The skin must survive a decode/encode round trip unchanged");
		self::assertSame("facial_hair", $decoded->skin->getPersonaPieces()[0]->getPieceType());
		self::assertSame("#ff8040c0", $decoded->skin->getSkinColor());
	}

	public function testPlayerListAdd() : void{
		$packet = new PlayerListPacket();
		$packet->type = PlayerListPacket::TYPE_ADD;
		$packet->entries = [PlayerListEntry::createAdditionEntry(Uuid::fromString(Uuid::NIL), 5, "Steve", $this->skin(), "xuid", "platform", 8, false, true, false)];
		$this->assertEncodesToSchema("PlayerListPacket", $packet, [
			"Entries" => [[
				SchemaCodec::VARIANT => 1,
				SchemaCodec::VALUE => [
					"Action" => "Add",
					"UUID" => self::NIL,
					"Actor Unique ID" => ["Actor Unique ID" => 5],
					"Player Name" => "Steve",
					"XBL XUID" => "xuid",
					"PlayFab ID" => "playfab-id",
					"Platform Online ID" => "platform",
					"Build Platform" => "Win32",
					"Serialized Skin" => $this->skinTree(true),
					"Is Teacher" => false,
					"Is Host" => true,
					"Is SubClient" => false,
					"Player Color" => ["Color" => -1]
				]
			]]
		]);
	}

	public function testPlayerListRemove() : void{
		$packet = new PlayerListPacket();
		$packet->type = PlayerListPacket::TYPE_REMOVE;
		$packet->entries = [PlayerListEntry::createRemovalEntry(Uuid::fromString(Uuid::NIL))];
		$this->assertEncodesToSchema("PlayerListPacket", $packet, [
			"Entries" => [[
				SchemaCodec::VARIANT => 0,
				SchemaCodec::VALUE => ["Action" => "Remove", "UUID" => self::NIL]
			]]
		]);
	}
}
