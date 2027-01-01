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

namespace pocketmine\network\mcpe\protocol\types;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

final class ServerJoinInformation{

	public function __construct(
		private ?GatheringJoinInfo $gatheringJoinInfo,
		private ?StoreEntryPointInfo $storeEntryPointInfo,
		private ?PresenceInfo $presenceInfo,
		private ?bool $managedChatEnabled = null,
	){}

	public function getGatheringJoinInfo() : ?GatheringJoinInfo{ return $this->gatheringJoinInfo; }
	public function getStoreEntryPointInfo() : ?StoreEntryPointInfo{ return $this->storeEntryPointInfo; }
	public function getPresenceInfo() : ?PresenceInfo{ return $this->presenceInfo; }

	/**
	 * Whether the server logs chat (managed chat). Part of the join information since Bedrock 1.26.40.
	 */
	public function isManagedChatEnabled() : bool{ return $this->managedChatEnabled ?? false; }

	public function withManagedChat(bool $enabled) : self{
		$result = clone $this;
		$result->managedChatEnabled = $enabled;
		return $result;
	}

	public static function read(ByteBufferReader $in) : self{
		$gatheringJoinInfo = CommonTypes::readOptional($in, GatheringJoinInfo::read(...));
		$storeEntryPointInfo = CommonTypes::readOptional($in, StoreEntryPointInfo::read(...));
		$presenceInfo = CommonTypes::readOptional($in, PresenceInfo::read(...));
		$managedChat = CommonTypes::readOptional($in, static function(ByteBufferReader $in) : bool{
			return CommonTypes::readOptional($in, CommonTypes::getBool(...)) ?? false;
		});

		return new self($gatheringJoinInfo, $storeEntryPointInfo, $presenceInfo, $managedChat);
	}

	public function write(ByteBufferWriter $out) : void{
		CommonTypes::writeOptional($out, $this->gatheringJoinInfo, fn(ByteBufferWriter $out, GatheringJoinInfo $info) => $info->write($out));
		CommonTypes::writeOptional($out, $this->storeEntryPointInfo, fn(ByteBufferWriter $out, StoreEntryPointInfo $info) => $info->write($out));
		CommonTypes::writeOptional($out, $this->presenceInfo, fn(ByteBufferWriter $out, PresenceInfo $info) => $info->write($out));
		CommonTypes::writeOptional($out, $this->managedChatEnabled, static function(ByteBufferWriter $out, bool $enabled) : void{
			CommonTypes::writeOptional($out, $enabled, CommonTypes::putBool(...));
		});
	}
}
