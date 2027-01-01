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
use pmmp\encoding\LE;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\GatheringsConfiguration;
use pocketmine\network\mcpe\protocol\types\ServerTransferSettings;

class TransferPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::TRANSFER_PACKET;

	public string $address;
	public int $port = 19132;
	public bool $reloadWorld;
	public ?GatheringsConfiguration $gatheringsConfiguration = null;
	public ?ServerTransferSettings $serverTransferSettings = null;

	/**
	 * @generate-create-func
	 */
	public static function create(string $address, int $port, bool $reloadWorld) : self{
		$result = new self;
		$result->address = $address;
		$result->port = $port;
		$result->reloadWorld = $reloadWorld;
		return $result;
	}

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->address = CommonTypes::getString($in);
		$this->port = LE::readUnsignedShort($in);
		$this->reloadWorld = CommonTypes::getBool($in);
		$this->gatheringsConfiguration = CommonTypes::readOptional($in, fn(ByteBufferReader $in) : GatheringsConfiguration => new GatheringsConfiguration(
			CommonTypes::getUUID($in),
			CommonTypes::getString($in),
			CommonTypes::getUUID($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in),
			CommonTypes::getUUID($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in)
		));
		$this->serverTransferSettings = CommonTypes::readOptional($in, function(ByteBufferReader $in) : ServerTransferSettings{
			$optionalString = fn() : ?string => CommonTypes::readOptional($in, CommonTypes::getString(...));
			$optionalBool = fn() : ?bool => CommonTypes::readOptional($in, CommonTypes::getBool(...));
			return new ServerTransferSettings(
				$optionalString(),
				$optionalBool(),
				$optionalString(),
				$optionalBool(),
				$optionalString(),
				$optionalBool(),
				LE::readFloat($in)
			);
		});
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putString($out, $this->address);
		LE::writeUnsignedShort($out, $this->port);
		CommonTypes::putBool($out, $this->reloadWorld);
		CommonTypes::writeOptional($out, $this->gatheringsConfiguration, function(ByteBufferWriter $out, GatheringsConfiguration $config) : void{
			CommonTypes::putUUID($out, $config->getExperienceId());
			CommonTypes::putString($out, $config->getExperienceName());
			CommonTypes::putUUID($out, $config->getWorldId());
			CommonTypes::putString($out, $config->getWorldName());
			CommonTypes::putString($out, $config->getCreatorId());
			CommonTypes::putUUID($out, $config->getTargetId());
			CommonTypes::putString($out, $config->getScenarioId());
			CommonTypes::putString($out, $config->getServerId());
		});
		CommonTypes::writeOptional($out, $this->serverTransferSettings, function(ByteBufferWriter $out, ServerTransferSettings $settings) : void{
			CommonTypes::writeOptional($out, $settings->getTitleText(), CommonTypes::putString(...));
			CommonTypes::writeOptional($out, $settings->getTitleVisible(), CommonTypes::putBool(...));
			CommonTypes::writeOptional($out, $settings->getBodyText(), CommonTypes::putString(...));
			CommonTypes::writeOptional($out, $settings->getBodyVisible(), CommonTypes::putBool(...));
			CommonTypes::writeOptional($out, $settings->getCancelButtonText(), CommonTypes::putString(...));
			CommonTypes::writeOptional($out, $settings->getCancelButtonVisible(), CommonTypes::putBool(...));
			LE::writeFloat($out, $settings->getCancelButtonDelaySeconds());
		});
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleTransfer($this);
	}
}
