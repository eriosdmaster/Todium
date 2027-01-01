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
 * A colour written as an "#RRGGBBAA" string (the string alternative of Mojang's Color255RGBA).
 */
final class AttributeColorHex extends AttributeColor{

	public const ID = 0;

	public function __construct(
		private string $hex,
	){}

	public function getTypeId() : int{
		return self::ID;
	}

	/**
	 * An "#RRGGBBAA" string, as the vanilla client shows and accepts it.
	 */
	public function getHex() : string{ return $this->hex; }

	public static function read(ByteBufferReader $in) : self{
		return new self(
			CommonTypes::getString($in),
		);
	}

	public function write(ByteBufferWriter $out) : void{
		CommonTypes::putString($out, $this->hex);
	}
}
