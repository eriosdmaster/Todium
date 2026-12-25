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

namespace pocketmine\network\mcpe\protocol;

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function method_exists;

/**
 * Closes a virtual container session.
 *
 * Bedrock 1.26.70 protocol 2259.
 */
final class VirtualContainerClosePacket extends DataPacket implements ServerboundPacket{
	public const NETWORK_ID = ProtocolInfo::VIRTUAL_CONTAINER_CLOSE_PACKET;

	public const KIND_REQUEST = 0;
	public const KIND_CLOSED = 1;
	public const KIND_CONFIRMED = 2;

	public const CAUSE_UNKNOWN = 0;
	public const CAUSE_USER_CLOSED = 1;
	public const CAUSE_SERVER_REQUESTED = 2;
	public const CAUSE_USER_BUSY = 3;
	public const CAUSE_CLIENT_NOT_READY = 4;
	public const CAUSE_INVALID_CONTENTS = 5;
	public const CAUSE_UI_CREATION_FAILED = 6;
	public const CAUSE_UI_CANCELLED = 7;

	private int $sessionId;
	private int $kind;
	private int $cause;

	/** @generate-create-func */
	public static function create(int $sessionId, int $kind, int $cause) : self{
		if($sessionId < 1){
			throw new \InvalidArgumentException("Virtual container session ID must be positive");
		}
		if($kind < self::KIND_REQUEST || $kind > self::KIND_CONFIRMED){
			throw new \InvalidArgumentException("Invalid virtual container close kind: $kind");
		}
		if($cause < self::CAUSE_UNKNOWN || $cause > self::CAUSE_UI_CANCELLED){
			throw new \InvalidArgumentException("Invalid virtual container close cause: $cause");
		}
		$result = new self();
		$result->sessionId = $sessionId;
		$result->kind = $kind;
		$result->cause = $cause;
		return $result;
	}

	public function getSessionId() : int{ return $this->sessionId; }
	public function getKind() : int{ return $this->kind; }
	public function getCause() : int{ return $this->cause; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->sessionId = CommonTypes::getActorRuntimeId($in);
		$this->kind = Byte::readUnsigned($in);
		$this->cause = Byte::readUnsigned($in);
		if($this->sessionId < 1 || $this->kind > self::KIND_CONFIRMED || $this->cause > self::CAUSE_UI_CANCELLED){
			throw new PacketDecodeException("Invalid virtual container close packet values");
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putActorRuntimeId($out, $this->sessionId);
		Byte::writeUnsigned($out, $this->kind);
		Byte::writeUnsigned($out, $this->cause);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return method_exists($handler, "handleVirtualContainerClose") ? $handler->handleVirtualContainerClose($this) : true;
	}
}
