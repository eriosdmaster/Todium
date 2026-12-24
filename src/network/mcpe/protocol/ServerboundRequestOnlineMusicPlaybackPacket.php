<?php

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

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
		$result = new self;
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
			: false;
	}
}
