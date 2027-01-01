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

/**
 * One entry of an attribute layer's attribute list: a name and its payload (Mojang's EnvironmentAttributeData).
 *
 * @see ClientboundAttributeLayerSyncPacket
 */
final class AttributeEnvironment{

	public function __construct(
		private string $name,
		private EnvironmentAttributePayload $payload,
	){}

	public function getName() : string{ return $this->name; }

	public function getPayload() : EnvironmentAttributePayload{ return $this->payload; }

	public static function read(ByteBufferReader $in) : self{
		return new self(
			CommonTypes::getString($in),
			EnvironmentAttributePayload::read($in),
		);
	}

	public function write(ByteBufferWriter $out) : void{
		CommonTypes::putString($out, $this->name);
		$this->payload->write($out);
	}
}
