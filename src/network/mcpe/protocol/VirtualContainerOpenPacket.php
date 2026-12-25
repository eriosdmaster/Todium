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
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use function array_values;
use function count;
use function method_exists;
use function strlen;

/** Bedrock 1.26.70 protocol 2259 virtual container open. */
final class VirtualContainerOpenPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::VIRTUAL_CONTAINER_OPEN_PACKET;

	private int $containerId;
	private int $sessionId;
	private string $title;
	/** @var ItemStackWrapper[] */
	private array $slots;

	/** @generate-create-func
	 * @param ItemStackWrapper[] $slots
	 */
	public static function create(int $containerId, int $sessionId, string $title, array $slots) : self{
		if($containerId < 0 || $containerId > 255 || $sessionId < 1 || strlen($title) > 256 || count($slots) < 1 || count($slots) > 54){
			throw new \InvalidArgumentException("Invalid virtual container open values");
		}
		foreach($slots as $slot){
			if(!$slot instanceof ItemStackWrapper){
				throw new \InvalidArgumentException("Virtual container slots must be ItemStackWrapper instances");
			}
		}
		$result = new self();
		$result->containerId = $containerId;
		$result->sessionId = $sessionId;
		$result->title = $title;
		$result->slots = array_values($slots);
		return $result;
	}

	public function getContainerId() : int{ return $this->containerId; }
	public function getSessionId() : int{ return $this->sessionId; }
	public function getTitle() : string{ return $this->title; }
	/** @return ItemStackWrapper[] */
	public function getSlots() : array{ return $this->slots; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->containerId = Byte::readUnsigned($in);
		$this->sessionId = CommonTypes::getActorRuntimeId($in);
		$this->title = CommonTypes::getString($in);
		$count = VarInt::readUnsignedInt($in);
		if($this->sessionId < 1 || strlen($this->title) > 256 || $count < 1 || $count > 54){
			throw new PacketDecodeException("Invalid virtual container open packet");
		}
		$this->slots = [];
		for($i = 0; $i < $count; ++$i){
			$this->slots[] = CommonTypes::getNetworkItemStackDescriptor($in);
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		Byte::writeUnsigned($out, $this->containerId);
		CommonTypes::putActorRuntimeId($out, $this->sessionId);
		CommonTypes::putString($out, $this->title);
		VarInt::writeUnsignedInt($out, count($this->slots));
		foreach($this->slots as $slot){
			CommonTypes::putNetworkItemStackDescriptor($out, $slot);
		}
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return method_exists($handler, "handleVirtualContainerOpen")
			? $handler->handleVirtualContainerOpen($this)
			: true;
	}
}
