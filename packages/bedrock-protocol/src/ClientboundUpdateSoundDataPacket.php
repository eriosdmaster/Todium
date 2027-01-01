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

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use function array_search;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

class ClientboundUpdateSoundDataPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::CLIENTBOUND_UPDATE_SOUND_DATA_PACKET;

	private int $serverSoundHandle;
	/** Names of the sound data events, indexed by their value on the wire. */
	private const EVENTS = ["stop", "setvolume", "setpitch", "fade", "seekto", "pause", "resume"];
	public const EVENT_STOP = "stop";
	public const EVENT_SET_VOLUME = "setvolume";
	public const EVENT_SET_PITCH = "setpitch";
	public const EVENT_FADE = "fade";
	public const EVENT_SEEK_TO = "seekto";
	public const EVENT_PAUSE = "pause";
	public const EVENT_RESUME = "resume";

	private string $soundEvent;
	private ?float $volume = null;
	private ?float $pitch = null;
	private ?float $fadeDuration = null;
	private ?float $fadeTargetVolume = null;
	private ?float $seekSeconds = null;

	public function getVolume() : ?float{ return $this->volume; }

	public function getPitch() : ?float{ return $this->pitch; }

	public function getFadeDuration() : ?float{ return $this->fadeDuration; }

	public function getFadeTargetVolume() : ?float{ return $this->fadeTargetVolume; }

	public function getSeekSeconds() : ?float{ return $this->seekSeconds; }

	public function setVolume(float $volume) : void{ $this->volume = $volume; }

	public function setPitch(float $pitch) : void{ $this->pitch = $pitch; }

	public function setFade(float $duration, float $targetVolume) : void{
		$this->fadeDuration = $duration;
		$this->fadeTargetVolume = $targetVolume;
	}

	public function setSeekSeconds(float $seconds) : void{ $this->seekSeconds = $seconds; }

	/**
	 * @generate-create-func
	 */
	public static function create(int $serverSoundHandle, string $soundEvent) : self{
		$result = new self;
		$result->serverSoundHandle = $serverSoundHandle;
		$result->soundEvent = $soundEvent;
		return $result;
	}

	public function getServerSoundHandle() : int{ return $this->serverSoundHandle; }

	public function getSoundEvent() : string{ return $this->soundEvent; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->serverSoundHandle = LE::readUnsignedLong($in);
		$variant = VarInt::readUnsignedInt($in);
		$this->soundEvent = match(Byte::readUnsigned($in)){
			0 => self::EVENT_STOP,
			1 => self::EVENT_SET_VOLUME,
			2 => self::EVENT_SET_PITCH,
			3 => self::EVENT_FADE,
			4 => self::EVENT_SEEK_TO,
			5 => self::EVENT_PAUSE,
			6 => self::EVENT_RESUME,
			default => throw new PacketDecodeException("Unknown sound data event type")
		};
		if(array_search($this->soundEvent, self::EVENTS, true) !== $variant){
			throw new PacketDecodeException("ClientboundUpdateSoundDataPacket variant $variant does not match its event type");
		}
		match($this->soundEvent){
			self::EVENT_SET_VOLUME => $this->volume = LE::readFloat($in),
			self::EVENT_SET_PITCH => $this->pitch = LE::readFloat($in),
			self::EVENT_FADE => (function() use ($in) : void{
				$this->fadeDuration = LE::readFloat($in);
				$this->fadeTargetVolume = LE::readFloat($in);
			})(),
			self::EVENT_SEEK_TO => $this->seekSeconds = LE::readFloat($in),
			default => null
		};
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		LE::writeUnsignedLong($out, $this->serverSoundHandle);
		$variant = array_search($this->soundEvent, self::EVENTS, true);
		if($variant === false){
			throw new \InvalidArgumentException("Unknown sound data event \"{$this->soundEvent}\"");
		}
		//the event is a tagged variant: the control value selects the event type, which is repeated as a byte
		VarInt::writeUnsignedInt($out, $variant);
		Byte::writeUnsigned($out, $variant);
		match($this->soundEvent){
			self::EVENT_SET_VOLUME => LE::writeFloat($out, $this->volume ?? 1.0),
			self::EVENT_SET_PITCH => LE::writeFloat($out, $this->pitch ?? 1.0),
			self::EVENT_FADE => (function() use ($out) : void{
				LE::writeFloat($out, $this->fadeDuration ?? 0.0);
				LE::writeFloat($out, $this->fadeTargetVolume ?? 1.0);
			})(),
			self::EVENT_SEEK_TO => LE::writeFloat($out, $this->seekSeconds ?? 0.0),
			default => null
		};
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleClientboundUpdateSoundData($this);
	}
}
