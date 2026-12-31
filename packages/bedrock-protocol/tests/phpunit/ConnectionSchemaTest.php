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

use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;
use pocketmine\network\mcpe\protocol\types\CompressionAlgorithm;
use pocketmine\network\mcpe\protocol\types\EditorPackType;
use pocketmine\network\mcpe\protocol\types\Experiments;
use pocketmine\network\mcpe\protocol\types\SctpRecoveryProfile;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackInfoEntry;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackStackEntry;
use Ramsey\Uuid\Uuid;

/**
 * Packets exchanged before the player spawns. Schemas checked against Mojang's documentation for 1.26.70.
 */
final class ConnectionSchemaTest extends MojangSchemaTestCase{

	private const PACK_UUID = "12345678-1111-2222-3333-444444444444";
	private const PACK_MSB = 0x1234567811112222;
	private const PACK_LSB = 0x3333444444444444;

	public function testNetworkSettings() : void{
		$packet = NetworkSettingsPacket::create(256, CompressionAlgorithm::ZLIB, true, 10, 0.5, SctpRecoveryProfile::BALANCED);
		$this->assertEncodesToSchema("NetworkSettingsPacket", $packet, [
			"Compression Threshold" => 256,
			"CompressionAlgorithm" => "ZLib",
			"Client Throttle Enabled" => true,
			"Client Throttle Threshold" => 10,
			"Client Throttle Scalar" => 0.5,
			"SCTP Recovery Profile" => "Balanced"
		]);
	}

	public function testNetworkSettingsDecode() : void{
		$packet = $this->decodeFromSchema("NetworkSettingsPacket", new NetworkSettingsPacket(), [
			"Compression Threshold" => 1,
			"CompressionAlgorithm" => "None",
			"Client Throttle Enabled" => false,
			"Client Throttle Threshold" => 0,
			"Client Throttle Scalar" => 0.0,
			"SCTP Recovery Profile" => "Fast"
		]);
		self::assertSame(1, $packet->getCompressionThreshold());
		self::assertSame(CompressionAlgorithm::NONE, $packet->getCompressionAlgorithm());
		self::assertFalse($packet->isEnableClientThrottling());
		self::assertSame(SctpRecoveryProfile::FAST, $packet->getSctpRecoveryProfile());
	}

	public function testRequestNetworkSettings() : void{
		$this->assertEncodesToSchema("RequestNetworkSettingsPacket", RequestNetworkSettingsPacket::create(ProtocolInfo::CURRENT_PROTOCOL), [
			"ClientNetworkVersion" => ProtocolInfo::CURRENT_PROTOCOL
		]);
	}

	public function testResourcePacksInfo() : void{
		$uuid = Uuid::fromString(self::PACK_UUID);
		$entry = new ResourcePackInfoEntry($uuid, "1.2.3", 4096, "", "", "", false, false, true, "https://example.invalid/pack.mcpack");
		$packet = ResourcePacksInfoPacket::create([$entry], false, false, false, $uuid, "9.9.9", false);
		$this->assertEncodesToSchema("ResourcePacksInfoPacket", $packet, [
			"Resource Pack Required" => false,
			"Has Addon Packs" => false,
			"Has Scripts" => false,
			"Force Disable Vibrant Visuals" => false,
			"World Template Id And Version" => [
				"Pack UUID" => ["Most Significant Bits" => self::PACK_MSB, "Least Significant Bits" => self::PACK_LSB],
				"Pack Version" => ["Version" => "9.9.9"]
			],
			"Resource Packs" => [[
				"Pack Id Version" => [
					"Pack UUID" => ["Most Significant Bits" => self::PACK_MSB, "Least Significant Bits" => self::PACK_LSB],
					"Pack Version" => ["Version" => "1.2.3"]
				],
				"Pack Size" => 4096,
				"Content Key" => "",
				"Subpack Name" => "",
				"Content Identity" => ["Identity" => ""],
				"Has Scripts" => false,
				"Is Addon Pack" => false,
				"Is Ray Tracing Capable" => true,
				"CDN URL" => "https://example.invalid/pack.mcpack"
			]]
		]);
	}

	public function testResourcePackStack() : void{
		$packet = ResourcePackStackPacket::create(
			[new ResourcePackStackEntry(self::PACK_UUID, "1.0.0", "")],
			true,
			"1.26.70",
			new Experiments([], true),
			EditorPackType::CORE
		);
		$this->assertEncodesToSchema("ResourcePackStackPacket", $packet, [
			"Texture Pack Required" => true,
			"Texture Pack List" => [["Pack ID" => self::PACK_UUID, "Version" => "1.0.0", "Sub Pack Name" => ""]],
			"Base Game Version" => "1.26.70",
			"Experiments" => ["Toggles" => [], "ExperimentsEverToggled" => true],
			"Editor Pack Types" => "Core"
		]);
	}

	public function testResourcePackClientResponseDownloading() : void{
		$packet = ResourcePackClientResponsePacket::create(ResourcePackClientResponsePacket::STATUS_SEND_PACKS, ["abc", "def"]);
		$this->assertEncodesToSchema("ResourcePackClientResponsePacket", $packet, [
			"Response" => [
				SchemaCodec::VARIANT => 1,
				SchemaCodec::VALUE => ["Response Type" => "Downloading", "Downloading Packs" => ["abc", "def"]]
			]
		]);
	}

	public function testResourcePackClientResponseStackFinished() : void{
		$packet = ResourcePackClientResponsePacket::create(ResourcePackClientResponsePacket::STATUS_COMPLETED, []);
		$this->assertEncodesToSchema("ResourcePackClientResponsePacket", $packet, [
			"Response" => [
				SchemaCodec::VARIANT => 3,
				SchemaCodec::VALUE => ["Response Type" => "ResourcePackStackFinished"]
			]
		]);
	}

	public function testResourcePackClientResponseDecode() : void{
		$packet = $this->decodeFromSchema("ResourcePackClientResponsePacket", new ResourcePackClientResponsePacket(), [
			"Response" => [
				SchemaCodec::VARIANT => 1,
				SchemaCodec::VALUE => ["Response Type" => "Downloading", "Downloading Packs" => ["pack-a"]]
			]
		]);
		self::assertSame(ResourcePackClientResponsePacket::STATUS_SEND_PACKS, $packet->status);
		self::assertSame(["pack-a"], $packet->packIds);

		$packet = $this->decodeFromSchema("ResourcePackClientResponsePacket", new ResourcePackClientResponsePacket(), [
			"Response" => [
				SchemaCodec::VARIANT => 3,
				SchemaCodec::VALUE => ["Response Type" => "ResourcePackStackFinished"]
			]
		]);
		self::assertSame(ResourcePackClientResponsePacket::STATUS_COMPLETED, $packet->status);
		self::assertSame([], $packet->packIds);
	}

	public function testResourcePackClientResponseRejectsInconsistentVariant() : void{
		$this->assertRejectsSchemaTree("ResourcePackClientResponsePacket", new ResourcePackClientResponsePacket(), [
			"Response" => [
				SchemaCodec::VARIANT => 1,
				SchemaCodec::VALUE => ["Response Type" => "Cancel", "Downloading Packs" => []]
			]
		]);
	}
}
