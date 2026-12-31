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

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\command\CommandOriginData;
use pocketmine\network\mcpe\protocol\types\command\CommandOutputMessage;
use function count;

class CommandOutputPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::COMMAND_OUTPUT_PACKET;

	public const TYPE_LAST = "lastoutput";
	public const TYPE_SILENT = "silent";
	public const TYPE_ALL = "alloutput";
	public const TYPE_DATA_SET = "dataset";
	public const TYPE_NONE = "none";

	public CommandOriginData $originData;
	public string $outputType;
	public int $successCount;
	/** @var CommandOutputMessage[] */
	public array $messages = [];
	public ?string $data;

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->originData = CommonTypes::getCommandOriginData($in);
		$this->outputType = match(LE::readSignedInt($in)){
			1 => self::TYPE_LAST,
			2 => self::TYPE_SILENT,
			3 => self::TYPE_ALL,
			4 => self::TYPE_DATA_SET,
			default => self::TYPE_NONE
		};
		$this->successCount = LE::readUnsignedInt($in);

		if(CommonTypes::getBool($in)){ //Output Messages is optional
			for($i = 0, $size = VarInt::readUnsignedInt($in); $i < $size; ++$i){
				$this->messages[] = $this->getCommandMessage($in);
			}
		}

		$this->data = CommonTypes::readOptional($in, CommonTypes::getString(...));
	}

	/**
	 * @throws DataDecodeException
	 */
	protected function getCommandMessage(ByteBufferReader $in) : CommandOutputMessage{
		$message = new CommandOutputMessage();

		$message->messageId = CommonTypes::getString($in);
		$message->isInternal = CommonTypes::getBool($in);

		if(CommonTypes::getBool($in)){ //Parameters is optional
			for($i = 0, $size = VarInt::readUnsignedInt($in); $i < $size; ++$i){
				$message->parameters[] = CommonTypes::getString($in);
			}
		}
		$message->rawMessage = CommonTypes::readOptional($in, CommonTypes::getString(...));

		return $message;
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putCommandOriginData($out, $this->originData);
		$outputTypeId = match($this->outputType){
			self::TYPE_LAST => 1,
			self::TYPE_SILENT => 2,
			self::TYPE_ALL => 3,
			self::TYPE_DATA_SET => 4,
			default => 0
		};
		LE::writeSignedInt($out, $outputTypeId);
		LE::writeUnsignedInt($out, $this->successCount);

		//Output Messages is an optional list; an empty list is written as "not present"
		CommonTypes::writeOptional($out, count($this->messages) === 0 ? null : $this->messages, function(ByteBufferWriter $out, array $messages) : void{
			VarInt::writeUnsignedInt($out, count($messages));
			foreach($messages as $message){
				$this->putCommandMessage($message, $out);
			}
		});

		CommonTypes::writeOptional($out, $this->data, CommonTypes::putString(...));
	}

	protected function putCommandMessage(CommandOutputMessage $message, ByteBufferWriter $out) : void{
		CommonTypes::putString($out, $message->messageId);
		CommonTypes::putBool($out, $message->isInternal);

		//Parameters is an optional list; an empty list is written as "not present"
		CommonTypes::writeOptional($out, count($message->parameters) === 0 ? null : $message->parameters, function(ByteBufferWriter $out, array $parameters) : void{
			VarInt::writeUnsignedInt($out, count($parameters));
			foreach($parameters as $parameter){
				CommonTypes::putString($out, $parameter);
			}
		});
		CommonTypes::writeOptional($out, $message->rawMessage, CommonTypes::putString(...));
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleCommandOutput($this);
	}
}
