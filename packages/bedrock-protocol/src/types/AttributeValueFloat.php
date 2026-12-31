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
 * A floating-point environment attribute value with the range the client clamps it to
 * (Mojang's FloatAttributeData).
 */
final class AttributeValueFloat extends AttributeValue{

	public const ID = 1;

	/** @see __construct() Mojang's FloatAttributeOperation enum */
	public const OPERATION_OVERRIDE = 0;
	public const OPERATION_ALPHA_BLEND = 1;
	public const OPERATION_ADD = 2;
	public const OPERATION_SUBTRACT = 3;
	public const OPERATION_MULTIPLY = 4;
	public const OPERATION_MINIMUM = 5;
	public const OPERATION_MAXIMUM = 6;

	public function __construct(
		private float $value,
		private int $operation,
		private float $constraintMin,
		private float $constraintMax,
	){}

	public function getTypeId() : int{
		return self::ID;
	}

	public function getValue() : float{ return $this->value; }

	/**
	 * One of the OPERATION_ constants.
	 */
	public function getOperation() : int{ return $this->operation; }

	public function getConstraintMin() : float{ return $this->constraintMin; }

	public function getConstraintMax() : float{ return $this->constraintMax; }

	public static function read(ByteBufferReader $in) : self{
		return new self(
			LE::readFloat($in),
			LE::readSignedInt($in),
			LE::readFloat($in),
			LE::readFloat($in),
		);
	}

	public function write(ByteBufferWriter $out) : void{
		LE::writeFloat($out, $this->value);
		LE::writeSignedInt($out, $this->operation);
		LE::writeFloat($out, $this->constraintMin);
		LE::writeFloat($out, $this->constraintMax);
	}
}
