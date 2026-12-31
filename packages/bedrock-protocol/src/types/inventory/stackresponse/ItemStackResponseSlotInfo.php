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

namespace pocketmine\network\mcpe\protocol\types\inventory\stackresponse;

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

final class ItemStackResponseSlotInfo{
	public function __construct(
		private int $slot,
		private int $hotbarSlot,
		private int $count,
		private int $itemStackId,
		private string $customName,
		private string $filteredCustomName,
		private int $durabilityCorrection
	){}

	public function getSlot() : int{ return $this->slot; }

	public function getHotbarSlot() : int{ return $this->hotbarSlot; }

	public function getCount() : int{ return $this->count; }

	public function getItemStackId() : int{ return $this->itemStackId; }

	public function getCustomName() : string{ return $this->customName; }

	public function getFilteredCustomName() : string{ return $this->filteredCustomName; }

	public function getDurabilityCorrection() : int{ return $this->durabilityCorrection; }

	public static function read(ByteBufferReader $in) : self{
		$slot = Byte::readUnsigned($in);
		$hotbarSlot = Byte::readUnsigned($in);
		$count = Byte::readUnsigned($in);
		//since Bedrock 1.26.40 the stack ID is only present when the amount is positive, and the custom name is a
		//redactable string made of an unredacted part and an optional filtered part
		$hasItemStackId = CommonTypes::getBool($in);
		if($hasItemStackId !== ($count > 0)){
			throw new PacketDecodeException("Inconsistent presence of the item stack ID for an amount of $count");
		}
		$itemStackId = $hasItemStackId ? CommonTypes::readServerItemStackId($in) : 0;
		$customName = CommonTypes::getString($in);
		$filteredCustomName = CommonTypes::readOptional($in, CommonTypes::getString(...));
		$durabilityCorrection = VarInt::readSignedInt($in);
		return new self($slot, $hotbarSlot, $count, $itemStackId, $customName, $filteredCustomName ?? "", $durabilityCorrection);
	}

	public function write(ByteBufferWriter $out) : void{
		Byte::writeUnsigned($out, $this->slot);
		Byte::writeUnsigned($out, $this->hotbarSlot);
		Byte::writeUnsigned($out, $this->count);
		CommonTypes::putBool($out, $this->count > 0);
		if($this->count > 0){
			CommonTypes::writeServerItemStackId($out, $this->itemStackId);
		}
		CommonTypes::putString($out, $this->customName);
		CommonTypes::writeOptional($out, $this->filteredCustomName === "" ? null : $this->filteredCustomName, CommonTypes::putString(...));
		VarInt::writeSignedInt($out, $this->durabilityCorrection);
	}
}
