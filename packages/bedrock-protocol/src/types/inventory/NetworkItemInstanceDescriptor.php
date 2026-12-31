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

namespace pocketmine\network\mcpe\protocol\types\inventory;

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\recipe\ItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\ItemDescriptorType;
use pocketmine\network\mcpe\protocol\types\recipe\MolangItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\StringIdMetaItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\TagItemDescriptor;

/**
 * An item instance described by an item descriptor instead of a network item ID.
 * Used by item stack requests since the 1.26.40 serialization format.
 */
final class NetworkItemInstanceDescriptor{

	public function __construct(
		private ?ItemDescriptor $descriptor,
		private int $count,
		private int $blockRuntimeId,
		private string $userDataBuffer
	){}

	public function getDescriptor() : ?ItemDescriptor{ return $this->descriptor; }
	public function getCount() : int{ return $this->count; }
	public function getBlockRuntimeId() : int{ return $this->blockRuntimeId; }
	public function getUserDataBuffer() : string{ return $this->userDataBuffer; }

	/**
	 * @throws DataDecodeException
	 * @throws PacketDecodeException
	 */
	public static function read(ByteBufferReader $in) : self{
		$descriptor = CommonTypes::getRecipeIngredientDescriptor($in);
		$count = LE::readUnsignedShort($in);
		$blockRuntimeId = VarInt::readUnsignedInt($in);
		$userDataBuffer = CommonTypes::getString($in);

		return new self($descriptor, $count, $blockRuntimeId, $userDataBuffer);
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function write(ByteBufferWriter $out) : void{
		CommonTypes::putRecipeIngredientDescriptor($out, $this->descriptor);
		LE::writeUnsignedShort($out, $this->count);
		VarInt::writeUnsignedInt($out, $this->blockRuntimeId);
		CommonTypes::putString($out, $this->userDataBuffer);
	}
}
