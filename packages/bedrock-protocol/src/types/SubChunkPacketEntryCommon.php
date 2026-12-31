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
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

final class SubChunkPacketEntryCommon{

	public function __construct(
		private SubChunkPositionOffset $offset,
		private int $requestResult,
		private string $terrainData,
		private ?SubChunkPacketHeightMapInfo $heightMap,
		private ?SubChunkPacketHeightMapInfo $renderHeightMap
	){}

	public function getOffset() : SubChunkPositionOffset{ return $this->offset; }

	public function getRequestResult() : int{ return $this->requestResult; }

	public function getTerrainData() : string{ return $this->terrainData; }

	public function getHeightMap() : ?SubChunkPacketHeightMapInfo{ return $this->heightMap; }

	public function getRenderHeightMap() : ?SubChunkPacketHeightMapInfo{ return $this->renderHeightMap; }

	public static function read(ByteBufferReader $in, bool $cacheEnabled) : self{
		$offset = SubChunkPositionOffset::read($in);

		$requestResult = Byte::readUnsigned($in);

		//since Bedrock 1.26.40 the terrain data and the heightmaps are optional fields with a presence flag
		$data = CommonTypes::getBool($in) ? CommonTypes::getString($in) : "";

		$heightMapDataType = Byte::readUnsigned($in);
		if(!isset(SubChunkPacketHeightMapType::TYPES[$heightMapDataType])){
			throw new PacketDecodeException("Unknown heightmap data type $heightMapDataType");
		}
		$hasHeightMapData = CommonTypes::getBool($in);
		if($heightMapDataType === SubChunkPacketHeightMapType::DATA && !$hasHeightMapData){
			throw new PacketDecodeException("Heightmap of type DATA must be present");
		}
		$heightMapData = $hasHeightMapData ? SubChunkPacketHeightMapInfo::read($in) : match ($heightMapDataType) {
			SubChunkPacketHeightMapType::ALL_TOO_HIGH => SubChunkPacketHeightMapInfo::allTooHigh(),
			SubChunkPacketHeightMapType::ALL_TOO_LOW => SubChunkPacketHeightMapInfo::allTooLow(),
			default => null
		};

		$renderHeightMapDataType = Byte::readUnsigned($in);
		if(!isset(SubChunkPacketHeightMapType::RENDER_TYPES[$renderHeightMapDataType])){
			throw new PacketDecodeException("Unknown render heightmap data type $renderHeightMapDataType");
		}
		$hasRenderHeightMapData = CommonTypes::getBool($in);
		if($renderHeightMapDataType === SubChunkPacketHeightMapType::DATA && !$hasRenderHeightMapData){
			throw new PacketDecodeException("Render heightmap of type DATA must be present");
		}
		$renderHeightMapData = $hasRenderHeightMapData ? SubChunkPacketHeightMapInfo::read($in) : match ($renderHeightMapDataType) {
			SubChunkPacketHeightMapType::ALL_TOO_HIGH => SubChunkPacketHeightMapInfo::allTooHigh(),
			SubChunkPacketHeightMapType::ALL_TOO_LOW => SubChunkPacketHeightMapInfo::allTooLow(),
			SubChunkPacketHeightMapType::ALL_COPIED => $heightMapData,
			default => null
		};

		return new self(
			$offset,
			$requestResult,
			$data,
			$heightMapData,
			$renderHeightMapData
		);
	}

	public function write(ByteBufferWriter $out, bool $cacheEnabled) : void{
		$this->offset->write($out);

		Byte::writeUnsigned($out, $this->requestResult);

		if(!$cacheEnabled || $this->requestResult !== SubChunkRequestResult::SUCCESS_ALL_AIR){
			CommonTypes::putBool($out, true);
			CommonTypes::putString($out, $this->terrainData);
		}else{
			CommonTypes::putBool($out, false);
		}

		//the heightmaps are optional fields: the type is always written, and the data only when present
		if($this->heightMap === null){
			Byte::writeUnsigned($out, SubChunkPacketHeightMapType::NO_DATA);
			CommonTypes::putBool($out, false);
		}elseif($this->heightMap->isAllTooLow()){
			Byte::writeUnsigned($out, SubChunkPacketHeightMapType::ALL_TOO_LOW);
			CommonTypes::putBool($out, false);
		}elseif($this->heightMap->isAllTooHigh()){
			Byte::writeUnsigned($out, SubChunkPacketHeightMapType::ALL_TOO_HIGH);
			CommonTypes::putBool($out, false);
		}else{
			$heightMapData = $this->heightMap; //avoid PHPStan purity issue
			Byte::writeUnsigned($out, SubChunkPacketHeightMapType::DATA);
			CommonTypes::putBool($out, true);
			$heightMapData->write($out);
		}

		if($this->renderHeightMap === null){
			Byte::writeUnsigned($out, SubChunkPacketHeightMapType::ALL_COPIED);
			CommonTypes::putBool($out, false);
		}elseif($this->renderHeightMap->isAllTooLow()){
			Byte::writeUnsigned($out, SubChunkPacketHeightMapType::ALL_TOO_LOW);
			CommonTypes::putBool($out, false);
		}elseif($this->renderHeightMap->isAllTooHigh()){
			Byte::writeUnsigned($out, SubChunkPacketHeightMapType::ALL_TOO_HIGH);
			CommonTypes::putBool($out, false);
		}else{
			$renderHeightMapData = $this->renderHeightMap; //avoid PHPStan purity issue
			Byte::writeUnsigned($out, SubChunkPacketHeightMapType::DATA);
			CommonTypes::putBool($out, true);
			$renderHeightMapData->write($out);
		}
	}
}
