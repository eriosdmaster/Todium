<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
 */

declare(strict_types=1);

namespace pocketmine\network\mcpe\handler;

use pocketmine\network\mcpe\protocol\ProtocolInfo;
use PHPUnit\Framework\TestCase;

/**
 * Todium addition: the message logged when a client speaks a protocol the server was not built for has to name
 * both sides of the mismatch, because the disconnect reason shown to the player only carries the client's number.
 */
final class SessionStartPacketHandlerTest extends TestCase{

	public function testOlderClientIsToldApartFromTheServer() : void{
		$clientProtocol = ProtocolInfo::CURRENT_PROTOCOL - 1;
		$message = SessionStartPacketHandler::describeMismatch($clientProtocol);

		self::assertStringContainsString("client protocol $clientProtocol", $message);
		self::assertStringContainsString("accepts protocol " . ProtocolInfo::CURRENT_PROTOCOL, $message);
		self::assertStringContainsString("Minecraft Bedrock " . ProtocolInfo::MINECRAFT_VERSION_NETWORK, $message);
		self::assertStringContainsString("The client is older than the server", $message);
		self::assertStringNotContainsString("newer", $message);
	}

	public function testNewerClientIsToldApartFromTheServer() : void{
		$clientProtocol = ProtocolInfo::CURRENT_PROTOCOL + 1;
		$message = SessionStartPacketHandler::describeMismatch($clientProtocol);

		self::assertStringContainsString("client protocol $clientProtocol", $message);
		self::assertStringContainsString("accepts protocol " . ProtocolInfo::CURRENT_PROTOCOL, $message);
		self::assertStringContainsString("The client is newer than the server", $message);
		self::assertStringNotContainsString("older", $message);
	}
}
