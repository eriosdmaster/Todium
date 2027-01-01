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

/**
 * A colour environment attribute value (Mojang's ColorAttributeData).
 */
final class AttributeValueColor extends AttributeValue{

	public const ID = 2;

	/** @see __construct() Mojang's ColorAttributeOperation enum */
	public const OPERATION_OVERRIDE = 0;
	public const OPERATION_ALPHA_BLEND = 1;
	public const OPERATION_ADD = 2;
	public const OPERATION_SUBTRACT = 3;
	public const OPERATION_MULTIPLY = 4;

	public function __construct(
		private AttributeColor $value,
		private int $operation,
	){}

	public function getTypeId() : int{
		return self::ID;
	}

	public function getValue() : AttributeColor{ return $this->value; }

	/**
	 * One of the OPERATION_ constants.
	 */
	public function getOperation() : int{ return $this->operation; }

	public static function read(ByteBufferReader $in) : self{
		return new self(
			AttributeColor::read($in),
			LE::readSignedInt($in),
		);
	}

	public function write(ByteBufferWriter $out) : void{
		$this->value->write($out);
		LE::writeSignedInt($out, $this->operation);
	}
}
