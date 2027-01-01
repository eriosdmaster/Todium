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
use pmmp\encoding\LE;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

/**
 * A boolean environment attribute value (Mojang's BoolAttributeData).
 */
final class AttributeValueBool extends AttributeValue{

	public const ID = 0;

	/** @see __construct() Mojang's BoolAttributeOperation enum */
	public const OPERATION_OVERRIDE = 0;
	public const OPERATION_ALPHA_BLEND = 1;
	public const OPERATION_AND = 2;
	public const OPERATION_NAND = 3;
	public const OPERATION_OR = 4;
	public const OPERATION_NOR = 5;
	public const OPERATION_XOR = 6;
	public const OPERATION_XNOR = 7;

	public function __construct(
		private bool $value,
		private int $operation,
	){}

	public function getTypeId() : int{
		return self::ID;
	}

	public function getValue() : bool{ return $this->value; }

	/**
	 * One of the OPERATION_ constants.
	 */
	public function getOperation() : int{ return $this->operation; }

	public static function read(ByteBufferReader $in) : self{
		return new self(
			CommonTypes::getBool($in),
			LE::readSignedInt($in),
		);
	}

	public function write(ByteBufferWriter $out) : void{
		CommonTypes::putBool($out, $this->value);
		LE::writeSignedInt($out, $this->operation);
	}
}
