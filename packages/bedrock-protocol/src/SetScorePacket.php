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
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntry;
use function count;

class SetScorePacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::SET_SCORE_PACKET;

	public const TYPE_CHANGE = 0;
	public const TYPE_REMOVE = 1;

	/**
	 * TYPE_CHANGE or TYPE_REMOVE. Since Bedrock 1.26.40 the type is not part of the wire format;
	 * every entry carries its own action and this field is derived from the first entry on decode.
	 */
	public int $type;
	/** @var ScorePacketEntry[] */
	public array $entries = [];

	/**
	 * @generate-create-func
	 * @param ScorePacketEntry[] $entries
	 */
	public static function create(int $type, array $entries) : self{
		$result = new self;
		$result->type = $type;
		$result->entries = $entries;
		return $result;
	}

	/**
	 * Every entry is a tagged variant since the packet was converted to Cereal (Bedrock 1.26.40):
	 * a control value selects the action (0 remove, 1 player, 2 entity, 3 fake player), the action is
	 * repeated as a byte, and the removal variant carries no score.
	 */
	protected function decodePayload(ByteBufferReader $in) : void{
		$this->entries = [];
		if(!CommonTypes::getBool($in)){ //Score Info is optional
			$this->type = self::TYPE_REMOVE;
			return;
		}
		for($i = 0, $count = VarInt::readUnsignedInt($in); $i < $count; ++$i){
			$action = VarInt::readUnsignedInt($in);
			if($action !== Byte::readUnsigned($in)){
				throw new PacketDecodeException("SetScorePacket entry action $action does not match its variant");
			}
			$entry = new ScorePacketEntry();
			$entry->type = $action;
			$entry->scoreboardId = VarInt::readSignedLong($in);
			if($action === 0){
				$entry->objectiveName = CommonTypes::readOptional($in, CommonTypes::getString(...)) ?? "";
			}else{
				$entry->objectiveName = CommonTypes::getString($in);
				$entry->score = LE::readSignedInt($in);
				match($action){
					ScorePacketEntry::TYPE_PLAYER => $entry->actorUniqueId = VarInt::readSignedLong($in),
					ScorePacketEntry::TYPE_ENTITY => $entry->actorUniqueId = VarInt::readSignedLong($in),
					ScorePacketEntry::TYPE_FAKE_PLAYER => $entry->customName = CommonTypes::getString($in),
					default => throw new PacketDecodeException("Unknown score entry type $action")
				};
			}
			$this->entries[] = $entry;
		}
		$this->type = $this->entries[0]->type === 0 ? self::TYPE_REMOVE : self::TYPE_CHANGE;
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		if(count($this->entries) === 0){
			Byte::writeUnsigned($out, 0); //Score Info not present
			return;
		}
		Byte::writeUnsigned($out, 1);
		VarInt::writeUnsignedInt($out, count($this->entries));
		foreach($this->entries as $entry){
			$action = $this->type === self::TYPE_REMOVE ? 0 : $entry->type;
			VarInt::writeUnsignedInt($out, $action);
			Byte::writeUnsigned($out, $action);
			VarInt::writeSignedLong($out, $entry->scoreboardId);
			if($action === 0){
				CommonTypes::writeOptional($out, $entry->objectiveName === "" ? null : $entry->objectiveName, CommonTypes::putString(...));
				continue;
			}
			CommonTypes::putString($out, $entry->objectiveName);
			LE::writeSignedInt($out, $entry->score);
			match($action){
				ScorePacketEntry::TYPE_PLAYER,
				ScorePacketEntry::TYPE_ENTITY => VarInt::writeSignedLong($out, $entry->actorUniqueId ?? 0),
				ScorePacketEntry::TYPE_FAKE_PLAYER => CommonTypes::putString($out, $entry->customName ?? ""),
				default => throw new \InvalidArgumentException("Unknown entry type $action")
			};
		}
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleSetScore($this);
	}
}
