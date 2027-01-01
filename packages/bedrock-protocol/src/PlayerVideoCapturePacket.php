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
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

class PlayerVideoCapturePacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::PLAYER_VIDEO_CAPTURE_PACKET;

	private bool $recording;
	private ?int $frameRate;
	private ?string $filePrefix;

	/**
	 * @generate-create-func
	 */
	private static function create(bool $recording, ?int $frameRate, ?string $filePrefix) : self{
		$result = new self;
		$result->recording = $recording;
		$result->frameRate = $frameRate;
		$result->filePrefix = $filePrefix;
		return $result;
	}

	public static function createStartRecording(int $frameRate, string $filePrefix) : self{
		return self::create(true, $frameRate, $filePrefix);
	}

	public static function createStopRecording() : self{
		return self::create(false, null, null);
	}

	public function isRecording() : bool{ return $this->recording; }

	public function getFrameRate() : ?int{ return $this->frameRate; }

	public function getFilePrefix() : ?string{ return $this->filePrefix; }

	protected function decodePayload(ByteBufferReader $in) : void{
		//both fields are optional variants of the same type; "start" carries the capture settings,
		//"stop" is an empty alternative
		$this->recording = false;
		if(CommonTypes::getBool($in)){ //Start Video Capture
			$startVariant = VarInt::readUnsignedInt($in);
			if($startVariant === 0){
				$this->recording = true;
				$this->frameRate = LE::readUnsignedInt($in);
				$this->filePrefix = CommonTypes::getString($in);
			}
		}
		if(CommonTypes::getBool($in)){ //Stop Video Capture
			VarInt::readUnsignedInt($in); //the stop alternative has no payload
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putBool($out, $this->recording);
		if($this->recording){
			if($this->frameRate === null){ // this should never be the case
				throw new \LogicException("PlayerVideoCapturePacket with recording=true requires a frame rate to be provided");
			}
			if($this->filePrefix === null){ // this should never be the case
				throw new \LogicException("PlayerVideoCapturePacket with recording=true requires a file prefix to be provided");
			}
			VarInt::writeUnsignedInt($out, 0); //Start_Video_Capture
			LE::writeUnsignedInt($out, $this->frameRate);
			CommonTypes::putString($out, $this->filePrefix);
			CommonTypes::putBool($out, false);
		}else{
			CommonTypes::putBool($out, true);
			VarInt::writeUnsignedInt($out, 1); //Stop_Video_Capture
		}
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handlePlayerVideoCapture($this);
	}
}
