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
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

class MoveActorDeltaPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::MOVE_ACTOR_DELTA_PACKET;

	public const FLAG_HAS_X = 0x01;
	public const FLAG_HAS_Y = 0x02;
	public const FLAG_HAS_Z = 0x04;
	public const FLAG_HAS_PITCH = 0x08;
	public const FLAG_HAS_YAW = 0x10;
	public const FLAG_HAS_HEAD_YAW = 0x20;
	public const FLAG_GROUND = 0x40;
	public const FLAG_TELEPORT = 0x80;
	public const FLAG_FORCE_MOVE_LOCAL_ENTITY = 0x100;
	/** Added in Bedrock 1.26.40. */
	public const FLAG_FORCE_COMPLETION = 0x200;

	public int $actorRuntimeId;
	public int $flags;
	public float $xPos = 0;
	public float $yPos = 0;
	public float $zPos = 0;
	public float $pitch = 0.0;
	public float $yaw = 0.0;
	public float $headYaw = 0.0;
	/** Added in Bedrock 1.26.40. */
	public int $ticks = 0;

	/**
	 * Since Bedrock 1.26.40 every field of the move data is optional and preceded by a presence
	 * flag, instead of the legacy packed 16-bit header.
	 */
	private function readFlag(int $flag, ByteBufferReader $in) : bool{
		$present = CommonTypes::getBool($in);
		if($present){
			$this->flags |= $flag;
		}else{
			$this->flags &= ~$flag;
		}
		return $present;
	}

	private function writeFlag(int $flag, bool $present, ByteBufferWriter $out) : void{
		CommonTypes::putBool($out, $present && ($this->flags & $flag) !== 0);
	}

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->actorRuntimeId = CommonTypes::getActorRuntimeId($in);
		$this->flags = 0;
		$this->xPos = $this->readFlag(self::FLAG_HAS_X, $in) ? LE::readFloat($in) : 0.0;
		$this->yPos = $this->readFlag(self::FLAG_HAS_Y, $in) ? LE::readFloat($in) : 0.0;
		$this->zPos = $this->readFlag(self::FLAG_HAS_Z, $in) ? LE::readFloat($in) : 0.0;
		$this->pitch = $this->readFlag(self::FLAG_HAS_PITCH, $in) ? CommonTypes::getRotationByte($in) : 0.0;
		$this->yaw = $this->readFlag(self::FLAG_HAS_YAW, $in) ? CommonTypes::getRotationByte($in) : 0.0;
		$this->headYaw = $this->readFlag(self::FLAG_HAS_HEAD_YAW, $in) ? CommonTypes::getRotationByte($in) : 0.0;
		$this->readFlag(self::FLAG_GROUND, $in);
		$this->readFlag(self::FLAG_TELEPORT, $in);
		$this->readFlag(self::FLAG_FORCE_MOVE_LOCAL_ENTITY, $in);
		$this->readFlag(self::FLAG_FORCE_COMPLETION, $in);
		$this->ticks = VarInt::readUnsignedLong($in);
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putActorRuntimeId($out, $this->actorRuntimeId);
		$this->writeFlag(self::FLAG_HAS_X, true, $out);
		if(($this->flags & self::FLAG_HAS_X) !== 0){
			LE::writeFloat($out, $this->xPos);
		}
		$this->writeFlag(self::FLAG_HAS_Y, true, $out);
		if(($this->flags & self::FLAG_HAS_Y) !== 0){
			LE::writeFloat($out, $this->yPos);
		}
		$this->writeFlag(self::FLAG_HAS_Z, true, $out);
		if(($this->flags & self::FLAG_HAS_Z) !== 0){
			LE::writeFloat($out, $this->zPos);
		}
		$this->writeFlag(self::FLAG_HAS_PITCH, true, $out);
		if(($this->flags & self::FLAG_HAS_PITCH) !== 0){
			CommonTypes::putRotationByte($out, $this->pitch);
		}
		$this->writeFlag(self::FLAG_HAS_YAW, true, $out);
		if(($this->flags & self::FLAG_HAS_YAW) !== 0){
			CommonTypes::putRotationByte($out, $this->yaw);
		}
		$this->writeFlag(self::FLAG_HAS_HEAD_YAW, true, $out);
		if(($this->flags & self::FLAG_HAS_HEAD_YAW) !== 0){
			CommonTypes::putRotationByte($out, $this->headYaw);
		}
		$this->writeFlag(self::FLAG_GROUND, true, $out);
		$this->writeFlag(self::FLAG_TELEPORT, true, $out);
		$this->writeFlag(self::FLAG_FORCE_MOVE_LOCAL_ENTITY, true, $out);
		$this->writeFlag(self::FLAG_FORCE_COMPLETION, true, $out);
		VarInt::writeUnsignedLong($out, $this->ticks);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleMoveActorDelta($this);
	}
}
