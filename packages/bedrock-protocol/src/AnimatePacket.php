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
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function array_search;
use function preg_replace;
use function strtolower;

class AnimatePacket extends DataPacket implements ClientboundPacket, ServerboundPacket{
	public const NETWORK_ID = ProtocolInfo::ANIMATE_PACKET;

	public const ACTION_SWING_ARM = 1;

	public const ACTION_STOP_SLEEP = 3;
	public const ACTION_CRITICAL_HIT = 4;
	public const ACTION_MAGICAL_CRITICAL_HIT = 5;

	public int $action;
	public int $actorRuntimeId;
	public float $data = 0.0;
	/**
	 * Name of the action that caused the swing (see the SWING_SOURCE_* constants). Serialized as a
	 * number since Bedrock 1.26.40; unknown names are written as SWING_SOURCE_NONE.
	 */
	public ?string $swingSource = null;
	public ?int $hand = null;
	/** @var string[] */
	private const SWING_SOURCES = ["none", "build", "mine", "interact", "attack", "useitem", "throwitem", "dropitem", "event"];
	public const SWING_SOURCE_NONE = "none";
	public const SWING_SOURCE_BUILD = "build";
	public const SWING_SOURCE_MINE = "mine";
	public const SWING_SOURCE_INTERACT = "interact";
	public const SWING_SOURCE_ATTACK = "attack";
	public const SWING_SOURCE_USE_ITEM = "useitem";
	public const SWING_SOURCE_THROW_ITEM = "throwitem";
	public const SWING_SOURCE_DROP_ITEM = "dropitem";
	public const SWING_SOURCE_EVENT = "event";

	public static function swingSourceName(int $id) : string{
		return self::SWING_SOURCES[$id] ?? (string) $id;
	}

	public static function swingSourceId(string $name) : int{
		$normalized = strtolower($name);
		$position = array_search($normalized, self::SWING_SOURCES, true);
		if($position === false){
			//accept the CamelCase names used by Mojang's documentation ("UseItem", "ThrowItem", ...)
			$position = array_search((string) preg_replace('/[^a-z]/', '', $normalized), self::SWING_SOURCES, true);
		}
		return $position === false ? 0 : $position;
	}

	public static function create(int $actorRuntimeId, int $action, float $data = 0.0, ?string $swingSource = null) : self{
		$result = new self;
		$result->actorRuntimeId = $actorRuntimeId;
		$result->action = $action;
		$result->data = $data;
		$result->swingSource = $swingSource;
		return $result;
	}

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->action = Byte::readUnsigned($in);
		$this->actorRuntimeId = CommonTypes::getActorRuntimeId($in);
		$this->data = LE::readFloat($in);
		$this->swingSource = CommonTypes::readOptional($in, fn(ByteBufferReader $in) : string => self::swingSourceName(Byte::readUnsigned($in)));
		$this->hand = CommonTypes::readOptional($in, fn(ByteBufferReader $in) : int => VarInt::readUnsignedInt($in));
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		Byte::writeUnsigned($out, $this->action);
		CommonTypes::putActorRuntimeId($out, $this->actorRuntimeId);
		LE::writeFloat($out, $this->data);
		CommonTypes::writeOptional($out, $this->swingSource, function(ByteBufferWriter $out, string $source) : void{
			Byte::writeUnsigned($out, self::swingSourceId($source));
		});
		CommonTypes::writeOptional($out, $this->hand, VarInt::writeUnsignedInt(...));
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleAnimate($this);
	}
}
