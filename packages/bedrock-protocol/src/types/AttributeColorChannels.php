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
 * A colour written as four integer channels (the array alternative of Mojang's Color255RGBA).
 */
final class AttributeColorChannels extends AttributeColor{

	public const ID = 1;

	public function __construct(
		private int $r,
		private int $g,
		private int $b,
		private int $a,
	){}

	public function getTypeId() : int{
		return self::ID;
	}

	public function getR() : int{ return $this->r; }

	public function getG() : int{ return $this->g; }

	public function getB() : int{ return $this->b; }

	public function getA() : int{ return $this->a; }

	public static function read(ByteBufferReader $in) : self{
		return new self(
			LE::readSignedInt($in),
			LE::readSignedInt($in),
			LE::readSignedInt($in),
			LE::readSignedInt($in),
		);
	}

	public function write(ByteBufferWriter $out) : void{
		LE::writeSignedInt($out, $this->r);
		LE::writeSignedInt($out, $this->g);
		LE::writeSignedInt($out, $this->b);
		LE::writeSignedInt($out, $this->a);
	}
}
