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
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class DimensionData{

	/**
	 * @param int             $maxHeight     height range of the dimension, in blocks
	 * @param int             $minHeight     minimum Y of the dimension
	 * @param int             $generator     a GeneratorType value
	 * @param int             $dimensionType a DimensionIds value
	 * @param UuidInterface   $packId        pack that defines the dimension (required on the wire since Bedrock 1.26.40)
	 * @param string          $defaultBiome  biome the dimension generates with (Bedrock 1.26.50)
	 * @param int             $cloudHeight
	 * @param bool            $renderClouds
	 */
	public function __construct(
		private int $maxHeight,
		private int $minHeight,
		private int $generator,
		private int $dimensionType,
		private ?UuidInterface $packId = null,
		private string $defaultBiome = "minecraft:plains",
		private int $cloudHeight = 0,
		private bool $renderClouds = true
	){}

	public function getMaxHeight() : int{ return $this->maxHeight; }

	public function getMinHeight() : int{ return $this->minHeight; }

	public function getGenerator() : int{ return $this->generator; }

	public function getDimensionType() : int{ return $this->dimensionType; }

	public function getPackId() : UuidInterface{ return $this->packId ?? Uuid::fromString(Uuid::NIL); }

	public function getDefaultBiome() : string{ return $this->defaultBiome; }

	public function getCloudHeight() : int{ return $this->cloudHeight; }

	public function shouldRenderClouds() : bool{ return $this->renderClouds; }

	public static function read(ByteBufferReader $in) : self{
		$minHeight = VarInt::readSignedInt($in);
		$maxHeight = VarInt::readSignedInt($in);
		$generator = VarInt::readSignedInt($in);
		$dimensionType = VarInt::readSignedInt($in);
		$packId = CommonTypes::getUUID($in);
		$defaultBiome = CommonTypes::getString($in);
		$cloudHeight = VarInt::readSignedInt($in);
		$renderClouds = CommonTypes::getBool($in);
		return new self($maxHeight, $minHeight, $generator, $dimensionType, $packId, $defaultBiome, $cloudHeight, $renderClouds);
	}

	public function write(ByteBufferWriter $out) : void{
		VarInt::writeSignedInt($out, $this->minHeight);
		VarInt::writeSignedInt($out, $this->maxHeight);
		VarInt::writeSignedInt($out, $this->generator);
		VarInt::writeSignedInt($out, $this->dimensionType);
		CommonTypes::putUUID($out, $this->getPackId());
		CommonTypes::putString($out, $this->defaultBiome);
		VarInt::writeSignedInt($out, $this->cloudHeight);
		CommonTypes::putBool($out, $this->renderClouds);
	}
}
