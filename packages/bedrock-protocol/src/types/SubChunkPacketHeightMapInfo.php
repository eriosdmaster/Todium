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

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use function array_fill;
use function count;

class SubChunkPacketHeightMapInfo{

	private const ROWS = 16;
	private const COLUMNS = 16;

	/**
	 * @param int[] $heights ZZZZXXXX key bit order
	 * @phpstan-param list<int> $heights
	 */
	public function __construct(private array $heights){
		if(count($heights) !== 256){
			throw new \InvalidArgumentException("Expected exactly 256 heightmap values");
		}
	}

	/** @return int[] */
	public function getHeights() : array{ return $this->heights; }

	public function getHeight(int $x, int $z) : int{
		return $this->heights[(($z & 0xf) << 4) | ($x & 0xf)];
	}

	public static function read(ByteBufferReader $in) : self{
		//since Bedrock 1.26.40 the heightmap is a 2D array [z][x] of 16 rows with 16 signed bytes each
		$rowCount = VarInt::readUnsignedInt($in);
		if($rowCount !== self::ROWS){
			throw new PacketDecodeException("Expected " . self::ROWS . " heightmap rows, got $rowCount");
		}
		$heights = [];
		for($z = 0; $z < self::ROWS; ++$z){
			$columnCount = VarInt::readUnsignedInt($in);
			if($columnCount !== self::COLUMNS){
				throw new PacketDecodeException("Expected " . self::COLUMNS . " heightmap values per row, got $columnCount");
			}
			for($x = 0; $x < self::COLUMNS; ++$x){
				$heights[] = Byte::readSigned($in);
			}
		}
		return new self($heights);
	}

	public function write(ByteBufferWriter $out) : void{
		VarInt::writeUnsignedInt($out, self::ROWS);
		for($z = 0; $z < self::ROWS; ++$z){
			VarInt::writeUnsignedInt($out, self::COLUMNS);
			for($x = 0; $x < self::COLUMNS; ++$x){
				Byte::writeSigned($out, $this->heights[($z << 4) | $x]);
			}
		}
	}

	public static function allTooLow() : self{
		return new self(array_fill(0, 256, -1));
	}

	public static function allTooHigh() : self{
		return new self(array_fill(0, 256, 16));
	}

	public function isAllTooLow() : bool{
		foreach($this->heights as $height){
			if($height >= 0){
				return false;
			}
		}
		return true;
	}

	public function isAllTooHigh() : bool{
		foreach($this->heights as $height){
			if($height <= 15){
				return false;
			}
		}
		return true;
	}
}
