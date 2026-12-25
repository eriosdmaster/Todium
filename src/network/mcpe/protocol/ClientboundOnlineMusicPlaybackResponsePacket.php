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
use pmmp\encoding\LE;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function method_exists;
use function strlen;

/** Bedrock 1.26.70 protocol 2259 online music response. */
final class ClientboundOnlineMusicPlaybackResponsePacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::CLIENTBOUND_ONLINE_MUSIC_PLAYBACK_RESPONSE_PACKET;
	public const STATE_LOCAL = 0;
	public const STATE_ONLINE = 1;
	public const STATE_NOT_FOUND = 2;
	public const STATE_PENDING = 3;

	private int $requestId;
	private int $state;
	private string $sharedMetadataJwt;
	private string $playbackContentJwt;

	/** @generate-create-func */
	public static function create(int $requestId, int $state, string $sharedMetadataJwt, string $playbackContentJwt) : self{
		if($requestId < 0 || $requestId > 0xffffffff || $state < self::STATE_LOCAL || $state > self::STATE_PENDING){
			throw new \InvalidArgumentException("Invalid online music response values");
		}
		if(strlen($sharedMetadataJwt) > 32768 || strlen($playbackContentJwt) > 32768){
			throw new \InvalidArgumentException("Signed audio content exceeds 32768 bytes");
		}
		$result = new self();
		$result->requestId = $requestId;
		$result->state = $state;
		$result->sharedMetadataJwt = $sharedMetadataJwt;
		$result->playbackContentJwt = $playbackContentJwt;
		return $result;
	}

	public function getRequestId() : int{ return $this->requestId; }
	public function getState() : int{ return $this->state; }
	public function getSharedMetadataJwt() : string{ return $this->sharedMetadataJwt; }
	public function getPlaybackContentJwt() : string{ return $this->playbackContentJwt; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->requestId = LE::readUnsignedInt($in);
		$this->state = Byte::readUnsigned($in);
		$this->sharedMetadataJwt = CommonTypes::getString($in);
		$this->playbackContentJwt = CommonTypes::getString($in);
		if($this->state > self::STATE_PENDING || strlen($this->sharedMetadataJwt) > 32768 || strlen($this->playbackContentJwt) > 32768){
			throw new PacketDecodeException("Invalid online music playback response");
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		LE::writeUnsignedInt($out, $this->requestId);
		Byte::writeUnsigned($out, $this->state);
		CommonTypes::putString($out, $this->sharedMetadataJwt);
		CommonTypes::putString($out, $this->playbackContentJwt);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return method_exists($handler, "handleClientboundOnlineMusicPlaybackResponse")
			? $handler->handleClientboundOnlineMusicPlaybackResponse($this)
			: true;
	}
}
