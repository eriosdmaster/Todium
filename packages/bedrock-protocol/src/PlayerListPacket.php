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
use pocketmine\color\Color;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\PlayerListEntry;
use function count;

class PlayerListPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::PLAYER_LIST_PACKET;

	public const TYPE_ADD = 0;
	public const TYPE_REMOVE = 1;

	/** Positions of the entry types in the tagged variant of the player list since Bedrock 1.26.40 */
	private const VARIANT_REMOVE = 0;
	private const VARIANT_ADD = 1;

	public int $type;
	/** @var PlayerListEntry[] */
	public array $entries = [];

	/**
	 * @generate-create-func
	 * @param PlayerListEntry[] $entries
	 */
	private static function create(int $type, array $entries) : self{
		$result = new self;
		$result->type = $type;
		$result->entries = $entries;
		return $result;
	}

	/**
	 * @param PlayerListEntry[] $entries
	 */
	public static function add(array $entries) : self{
		return self::create(self::TYPE_ADD, $entries);
	}

	/**
	 * @param PlayerListEntry[] $entries
	 */
	public static function remove(array $entries) : self{
		return self::create(self::TYPE_REMOVE, $entries);
	}

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->entries = [];
		//since Bedrock 1.26.40 the entries are an optional array of tagged variants; each entry starts with its action
		$readEntries = CommonTypes::readOptional($in, static function(ByteBufferReader $in) : array{
			$entries = [];
			$count = VarInt::readUnsignedInt($in);
			if($count > $in->getUnreadLength()){
				throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " player list entries, got $count");
			}
			for($i = 0; $i < $count; ++$i){
				$variant = VarInt::readUnsignedInt($in);
				$action = Byte::readUnsigned($in);
				if($action !== ($variant === self::VARIANT_ADD ? self::TYPE_ADD : self::TYPE_REMOVE)){
					throw new PacketDecodeException("Player list entry variant $variant does not match the action $action");
				}
				$entry = new PlayerListEntry();
				$entry->uuid = CommonTypes::getUUID($in);
				if($variant === self::VARIANT_ADD){
					$entry->actorUniqueId = CommonTypes::getActorUniqueId($in);
					$entry->username = CommonTypes::getString($in);
					$entry->xboxUserId = CommonTypes::getString($in);
					$playFabId = CommonTypes::getString($in);
					$entry->platformChatId = CommonTypes::getString($in);
					$entry->buildPlatform = LE::readSignedInt($in);
					$entry->skinData = CommonTypes::getSkin($in);
					$entry->skinData->setPlayFabId($playFabId);
					$entry->isTeacher = CommonTypes::getBool($in);
					$entry->isHost = CommonTypes::getBool($in);
					$entry->isSubClient = CommonTypes::getBool($in);
					$entry->color = Color::fromARGB(LE::readUnsignedInt($in));
				}
				$entries[] = $entry;
			}
			return $entries;
		});
		$this->entries = $readEntries ?? [];
		foreach($this->entries as $entry){
			//the packet type follows the first entry; mixed lists are possible since Bedrock 1.26.40
			$this->type = isset($entry->skinData) ? self::TYPE_ADD : self::TYPE_REMOVE;
			break;
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::writeOptional($out, $this->entries, function(ByteBufferWriter $out, array $entries) : void{
			VarInt::writeUnsignedInt($out, count($entries));
			foreach($entries as $entry){
				$add = isset($entry->skinData);
				VarInt::writeUnsignedInt($out, $add ? self::VARIANT_ADD : self::VARIANT_REMOVE);
				Byte::writeUnsigned($out, $add ? self::TYPE_ADD : self::TYPE_REMOVE);
				CommonTypes::putUUID($out, $entry->uuid);
				if($add){
					CommonTypes::putActorUniqueId($out, $entry->actorUniqueId);
					CommonTypes::putString($out, $entry->username);
					CommonTypes::putString($out, $entry->xboxUserId);
					CommonTypes::putString($out, $entry->skinData->getPlayFabId());
					CommonTypes::putString($out, $entry->platformChatId);
					LE::writeSignedInt($out, $entry->buildPlatform);
					CommonTypes::putSkin($out, $entry->skinData);
					CommonTypes::putBool($out, $entry->isTeacher);
					CommonTypes::putBool($out, $entry->isHost);
					CommonTypes::putBool($out, $entry->isSubClient);
					LE::writeUnsignedInt($out, ($entry->color ?? new Color(255, 255, 255))->toARGB());
				}
			}
		});
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handlePlayerList($this);
	}
}
