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

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function method_exists;
use function strlen;

/**
 * Requests playback of an online music track.
 *
 * Bedrock 1.26.70 protocol 2259.
 */
final class ServerboundRequestOnlineMusicPlaybackPacket extends DataPacket implements ServerboundPacket{
	public const NETWORK_ID = ProtocolInfo::SERVERBOUND_REQUEST_ONLINE_MUSIC_PLAYBACK_PACKET;

	private int $requestId;
	private string $soundEventName;

	/** @generate-create-func */
	public static function create(int $requestId, string $soundEventName) : self{
		if($requestId < 0 || $requestId > 0xffffffff){
			throw new \InvalidArgumentException("Request ID must fit uint32");
		}
		if($soundEventName === "" || strlen($soundEventName) > 256){
			throw new \InvalidArgumentException("Sound event name must contain 1-256 bytes");
		}
		$result = new self();
		$result->requestId = $requestId;
		$result->soundEventName = $soundEventName;
		return $result;
	}

	public function getRequestId() : int{ return $this->requestId; }
	public function getSoundEventName() : string{ return $this->soundEventName; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->requestId = LE::readUnsignedInt($in);
		$this->soundEventName = CommonTypes::getString($in);
		if($this->soundEventName === "" || strlen($this->soundEventName) > 256){
			throw new PacketDecodeException("Sound event name must contain 1-256 bytes");
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		LE::writeUnsignedInt($out, $this->requestId);
		CommonTypes::putString($out, $this->soundEventName);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return method_exists($handler, "handleServerboundRequestOnlineMusicPlayback")
			? $handler->handleServerboundRequestOnlineMusicPlayback($this)
			: true;
	}
}
