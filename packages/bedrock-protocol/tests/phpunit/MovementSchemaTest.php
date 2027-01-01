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

/**
 * Movement packets. Schemas checked against Mojang's documentation for 1.26.70.
 */
final class MovementSchemaTest extends MojangSchemaTestCase{

	public function testMovePlayer() : void{
		$packet = MovePlayerPacket::create(42, new Vector3(1.5, 64.25, -3.5), 10.0, 90.0, 45.0, MovePlayerPacket::MODE_NORMAL, true, 0, 0, 0, 1234);
		$this->assertEncodesToSchema("MovePlayerPacket", $packet, [
			"Player Runtime ID" => ["Actor Runtime ID" => 42],
			"Position" => ["X" => 1.5, "Y" => 64.25, "Z" => -3.5],
			"Rotation" => ["X" => 10.0, "Y" => 90.0],
			"Y-Head Rotation" => 45.0,
			"Position Mode" => "Normal",
			"On Ground" => true,
			"Riding Runtime ID" => ["Actor Runtime ID" => 0],
			"Tick" => ["Input tick" => 1234]
		]);
	}

	public function testMovePlayerTeleport() : void{
		$packet = MovePlayerPacket::create(42, new Vector3(0.0, 1.0, 0.0), 0.0, 0.0, 0.0, MovePlayerPacket::MODE_TELEPORT, false, 0, 1, 2, 99);
		$this->assertEncodesToSchema("MovePlayerPacket", $packet, [
			"Player Runtime ID" => ["Actor Runtime ID" => 42],
			"Position" => ["X" => 0.0, "Y" => 1.0, "Z" => 0.0],
			"Rotation" => ["X" => 0.0, "Y" => 0.0],
			"Y-Head Rotation" => 0.0,
			"Position Mode" => "Teleport",
			"On Ground" => false,
			"Riding Runtime ID" => ["Actor Runtime ID" => 0],
			"Teleport Data" => ["Teleportation Cause" => 1, "Source Actor Type" => 2],
			"Tick" => ["Input tick" => 99]
		]);
	}

	public function testMovePlayerDecodeRejectsTeleportDataOutsideTeleportMode() : void{
		$this->assertRejectsSchemaTree("MovePlayerPacket", new MovePlayerPacket(), [
			"Player Runtime ID" => ["Actor Runtime ID" => 42],
			"Position" => ["X" => 0.0, "Y" => 1.0, "Z" => 0.0],
			"Rotation" => ["X" => 0.0, "Y" => 0.0],
			"Y-Head Rotation" => 0.0,
			"Position Mode" => "Normal",
			"On Ground" => false,
			"Riding Runtime ID" => ["Actor Runtime ID" => 0],
			"Teleport Data" => ["Teleportation Cause" => 1, "Source Actor Type" => 2],
			"Tick" => ["Input tick" => 99]
		]);
	}

	public function testMoveActorDelta() : void{
		$packet = new MoveActorDeltaPacket();
		$packet->actorRuntimeId = 7;
		$packet->flags = MoveActorDeltaPacket::FLAG_HAS_X | MoveActorDeltaPacket::FLAG_HAS_Y | MoveActorDeltaPacket::FLAG_HAS_HEAD_YAW | MoveActorDeltaPacket::FLAG_GROUND;
		$packet->xPos = 1.5;
		$packet->yPos = 2.5;
		$packet->headYaw = 90.0;
		$packet->ticks = 3;
		$this->assertEncodesToSchema("MoveActorDeltaPacket", $packet, [
			"Move Data" => [
				"Actor Runtime ID" => ["Actor Runtime ID" => 7],
				"New Position X" => 1.5,
				"New Position Y" => 2.5,
				"Rotation Y Head" => 64, // 90 degrees mapped onto a signed byte
				"Is On Ground" => true,
				"Force Move" => false,
				"Force Move Local Entity" => false,
				"Force Completion" => false,
				"Ticks" => 3
			]
		]);
	}

	public function testMoveActorDeltaDecode() : void{
		$packet = $this->decodeFromSchema("MoveActorDeltaPacket", new MoveActorDeltaPacket(), [
			"Move Data" => [
				"Actor Runtime ID" => ["Actor Runtime ID" => 9],
				"New Position Z" => -12.25,
				"Is On Ground" => true,
				"Force Move" => true,
				"Force Move Local Entity" => false,
				"Force Completion" => true,
				"Ticks" => 11
			]
		]);
		self::assertSame(9, $packet->actorRuntimeId);
		self::assertSame(MoveActorDeltaPacket::FLAG_HAS_Z | MoveActorDeltaPacket::FLAG_GROUND | MoveActorDeltaPacket::FLAG_TELEPORT | MoveActorDeltaPacket::FLAG_FORCE_COMPLETION, $packet->flags);
		self::assertSame(-12.25, $packet->zPos);
		self::assertSame(11, $packet->ticks);
	}
}
