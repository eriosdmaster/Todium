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
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;

/**
 * Chat and on-screen text. Schemas checked against Mojang's documentation for 1.26.70.
 */
final class TextSchemaTest extends MojangSchemaTestCase{

	public function testRaw() : void{
		$packet = TextPacket::raw("hello");
		$this->assertEncodesToSchema("TextPacket", $packet, [
			"Localize?" => false,
			"Body" => [SchemaCodec::VARIANT => 0, SchemaCodec::VALUE => ["Message Type" => "raw", "Message" => "hello"]]
		]);
	}

	public function testChat() : void{
		$packet = new TextPacket();
		$packet->type = TextPacket::TYPE_CHAT;
		$packet->sourceName = "Steve";
		$packet->message = "hi";
		$packet->xboxUserId = "xuid";
		$packet->platformChatId = "platform";
		$packet->filteredMessage = "filtered";
		$this->assertEncodesToSchema("TextPacket", $packet, [
			"Localize?" => false,
			"Body" => [SchemaCodec::VARIANT => 1, SchemaCodec::VALUE => ["Message Type" => "chat", "Player Name" => "Steve", "Message" => "hi"]],
			"Sender's XUID" => "xuid",
			"Platform Id" => "platform",
			"Filtered Message" => "filtered"
		]);
	}

	public function testTranslationWithParameters() : void{
		$packet = TextPacket::translation("key", ["a", "b"]);
		$this->assertEncodesToSchema("TextPacket", $packet, [
			"Localize?" => true,
			"Body" => [SchemaCodec::VARIANT => 2, SchemaCodec::VALUE => ["Message Type" => "translate", "Message" => "key", "Parameter List" => ["a", "b"]]]
		]);
	}

	public function testJukeboxPopupQueue() : void{
		$packet = TextPacket::jukeboxPopup("key");
		$packet->queue = true;
		$tree = [
			"Localize?" => true,
			"Body" => [SchemaCodec::VARIANT => 2, SchemaCodec::VALUE => ["Message Type" => "jukeboxPopup", "Message" => "key", "Queue?" => true]]
		];
		$this->assertEncodesToSchema("TextPacket", $packet, $tree);

		$decoded = $this->decodeFromSchema("TextPacket", new TextPacket(), $tree);
		self::assertSame(TextPacket::TYPE_JUKEBOX_POPUP, $decoded->type);
		self::assertSame("key", $decoded->message);
		self::assertTrue($decoded->queue);
	}

	public function testDecodeAbsentOptionalFields() : void{
		$packet = $this->decodeFromSchema("TextPacket", new TextPacket(), [
			"Localize?" => false,
			"Body" => [SchemaCodec::VARIANT => 1, SchemaCodec::VALUE => ["Message Type" => "announcement"]]
		]);
		self::assertSame("", $packet->sourceName);
		self::assertSame("", $packet->message);
		self::assertSame("", $packet->xboxUserId);
		self::assertNull($packet->filteredMessage);
	}

	public function testRejectsMismatchedCategory() : void{
		//the category and the message type are coupled; a category of "message only" combined with
		//the type "chat" cannot be produced from a valid tree, so the bytes are built by hand
		$payload = "\x00" . VarInt::packUnsignedInt(0) . VarInt::packUnsignedInt(TextPacket::TYPE_CHAT) . "\x01\x02hi";
		$packet = new TextPacket();
		$this->expectException(PacketDecodeException::class);
		$packet->decode(new ByteBufferReader(VarInt::packUnsignedInt(TextPacket::NETWORK_ID) . $payload));
	}
}
