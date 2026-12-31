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
use pocketmine\network\mcpe\protocol\types\BlockPosition;

class PlaySoundPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::PLAY_SOUND_PACKET;

	public string $soundName;
	public float $x;
	public float $y;
	public float $z;
	public float $volume;
	public float $pitch;
	public ?int $serverSoundHandle = null;
	public int $loopCount = 0;
	/** Makes the client play the sound regardless of its distance to the listener (Bedrock 1.26.50). */
	public bool $bypassListenerRangeCheck = false;
	public ?float $playbackPositionSeconds = null;
	public ?float $startDelaySeconds = null;
	/** Actor the sound should be attached to, instead of a fixed position (Bedrock 1.26.70). */
	public ?int $attachEntityRuntimeId = null;

	/**
	 * @generate-create-func
	 */
	public static function create(
		string $soundName,
		float $x,
		float $y,
		float $z,
		float $volume,
		float $pitch,
		?int $serverSoundHandle,
	) : self{
		$result = new self;
		$result->soundName = $soundName;
		$result->x = $x;
		$result->y = $y;
		$result->z = $z;
		$result->volume = $volume;
		$result->pitch = $pitch;
		$result->serverSoundHandle = $serverSoundHandle;
		return $result;
	}

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->soundName = CommonTypes::getString($in);
		$blockPosition = CommonTypes::getBlockPosition($in);
		$this->x = $blockPosition->getX() / 8;
		$this->y = $blockPosition->getY() / 8;
		$this->z = $blockPosition->getZ() / 8;
		$this->volume = LE::readFloat($in);
		$this->pitch = LE::readFloat($in);
		$this->loopCount = VarInt::readSignedInt($in);
		$this->bypassListenerRangeCheck = CommonTypes::getBool($in);
		$this->serverSoundHandle = CommonTypes::readOptional($in, LE::readUnsignedLong(...));
		$this->playbackPositionSeconds = CommonTypes::readOptional($in, LE::readFloat(...));
		$this->startDelaySeconds = CommonTypes::readOptional($in, LE::readFloat(...));
		$this->attachEntityRuntimeId = CommonTypes::readOptional($in, CommonTypes::getActorRuntimeId(...));
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putString($out, $this->soundName);
		CommonTypes::putBlockPosition($out, new BlockPosition((int) ($this->x * 8), (int) ($this->y * 8), (int) ($this->z * 8)));
		LE::writeFloat($out, $this->volume);
		LE::writeFloat($out, $this->pitch);
		VarInt::writeSignedInt($out, $this->loopCount);
		CommonTypes::putBool($out, $this->bypassListenerRangeCheck);
		CommonTypes::writeOptional($out, $this->serverSoundHandle, LE::writeUnsignedLong(...));
		CommonTypes::writeOptional($out, $this->playbackPositionSeconds, LE::writeFloat(...));
		CommonTypes::writeOptional($out, $this->startDelaySeconds, LE::writeFloat(...));
		CommonTypes::writeOptional($out, $this->attachEntityRuntimeId, CommonTypes::putActorRuntimeId(...));
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handlePlaySound($this);
	}
}
