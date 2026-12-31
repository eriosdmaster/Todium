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
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function count;

class ResourcePackClientResponsePacket extends DataPacket implements ServerboundPacket{
	public const NETWORK_ID = ProtocolInfo::RESOURCE_PACK_CLIENT_RESPONSE_PACKET;

	public const STATUS_REFUSED = 1;
	public const STATUS_SEND_PACKS = 2;
	public const STATUS_HAVE_ALL_PACKS = 3;
	public const STATUS_COMPLETED = 4;

	public int $status;
	/** @var string[] */
	public array $packIds = [];

	/**
	 * @generate-create-func
	 * @param string[] $packIds
	 */
	public static function create(int $status, array $packIds) : self{
		$result = new self;
		$result->status = $status;
		$result->packIds = $packIds;
		return $result;
	}

	protected function decodePayload(ByteBufferReader $in) : void{
		//since 1.26.40 the response is a tagged variant: control value, then the legacy status byte
		$variant = VarInt::readUnsignedInt($in);
		$this->status = Byte::readUnsigned($in);
		if($this->status < self::STATUS_REFUSED || $this->status > self::STATUS_COMPLETED){
			throw new PacketDecodeException("Unknown status " . $this->status);
		}
		if($variant !== $this->status - self::STATUS_REFUSED){
			throw new PacketDecodeException("Variant $variant does not match status " . $this->status);
		}
		$this->packIds = [];
		if($variant === self::STATUS_SEND_PACKS - self::STATUS_REFUSED){
			$entryCount = VarInt::readUnsignedInt($in);
			if($entryCount > $in->getUnreadLength()){
				throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " pack IDs, got $entryCount");
			}
			for($i = 0; $i < $entryCount; ++$i){
				$this->packIds[] = CommonTypes::getString($in);
			}
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		if($this->status < self::STATUS_REFUSED || $this->status > self::STATUS_COMPLETED){
			throw new \LogicException("Invalid status " . $this->status);
		}
		VarInt::writeUnsignedInt($out, $this->status - self::STATUS_REFUSED);
		Byte::writeUnsigned($out, $this->status);
		if($this->status === self::STATUS_SEND_PACKS){
			VarInt::writeUnsignedInt($out, count($this->packIds));
			foreach($this->packIds as $id){
				CommonTypes::putString($out, $id);
			}
		}
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleResourcePackClientResponse($this);
	}
}
