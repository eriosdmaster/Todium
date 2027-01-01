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
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\ChunkPosition;
use pocketmine\network\mcpe\protocol\types\DimensionIds;
use function count;
use const PHP_INT_MAX;

class LevelChunkPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::LEVEL_CHUNK_PACKET;

	/**
	 * No limit for client-driven sub-chunk requests: the client requests sub-chunks as needed.
	 * Used as $subChunkCount when $clientSubChunkRequestsEnabled is true.
	 */
	public const CLIENT_REQUEST_FULL_COLUMN = PHP_INT_MAX;

	/**
	 * Maximum sub-chunks that can be described by the "Client Request SubChunk Limit" field.
	 */
	public const MAX_CLIENT_REQUEST_SUB_CHUNK_LIMIT = 64;

	//this appears large enough for a world height of 1024 blocks - it may need to be increased in the future
	private const MAX_BLOB_HASHES = 64;

	private ChunkPosition $chunkPosition;
	/** @phpstan-var DimensionIds::* */
	private int $dimensionId;
	private int $subChunkCount;
	private bool $clientSubChunkRequestsEnabled;
	/** @var int[]|null */
	private ?array $usedBlobHashes = null;
	private string $extraPayload;
	private bool $isClientBiomeUpdate = false;

	/**
	 * @generate-create-func
	 * @param int[]|null $usedBlobHashes
	 * @phpstan-param DimensionIds::* $dimensionId
	 */
	public static function create(ChunkPosition $chunkPosition, int $dimensionId, int $subChunkCount, bool $clientSubChunkRequestsEnabled, ?array $usedBlobHashes, string $extraPayload, bool $isClientBiomeUpdate = false) : self{
		$result = new self;
		$result->chunkPosition = $chunkPosition;
		$result->dimensionId = $dimensionId;
		$result->subChunkCount = $subChunkCount;
		$result->clientSubChunkRequestsEnabled = $clientSubChunkRequestsEnabled;
		$result->usedBlobHashes = $usedBlobHashes;
		$result->extraPayload = $extraPayload;
		$result->isClientBiomeUpdate = $isClientBiomeUpdate;
		return $result;
	}

	public function getChunkPosition() : ChunkPosition{ return $this->chunkPosition; }

	public function getDimensionId() : int{ return $this->dimensionId; }

	/**
	 * Returns PHP_INT_MAX (CLIENT_REQUEST_FULL_COLUMN) when the client decides which sub-chunks to
	 * request without a limit.
	 */
	public function getSubChunkCount() : int{
		return $this->subChunkCount;
	}

	public function isClientSubChunkRequestsEnabled() : bool{
		return $this->clientSubChunkRequestsEnabled;
	}

	/** @deprecated incorrect name */
	public function isClientSubChunkRequestEnabled() : bool{
		return $this->clientSubChunkRequestsEnabled;
	}

	public function isCacheEnabled() : bool{
		return $this->usedBlobHashes !== null;
	}

	/**
	 * @return int[]|null
	 */
	public function getUsedBlobHashes() : ?array{
		return $this->usedBlobHashes;
	}

	public function getExtraPayload() : string{
		return $this->extraPayload;
	}

	/**
	 * Whether the server biome data overrides the client biome data (added in Bedrock 1.26.40).
	 */
	public function isClientBiomeUpdate() : bool{ return $this->isClientBiomeUpdate; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->chunkPosition = ChunkPosition::read($in);
		$this->dimensionId = VarInt::readSignedInt($in);
		$this->subChunkCount = VarInt::readUnsignedInt($in);

		$requestLimit = -1;
		if(CommonTypes::getBool($in)){ //present only in request mode
			$requestLimit = VarInt::readSignedInt($in);
			if($requestLimit < -1 || $requestLimit > self::MAX_CLIENT_REQUEST_SUB_CHUNK_LIMIT){
				throw new PacketDecodeException("Invalid client request sub-chunk limit $requestLimit");
			}
			$this->clientSubChunkRequestsEnabled = true;
			if($requestLimit === -1){
				$this->subChunkCount = self::CLIENT_REQUEST_FULL_COLUMN;
			}else{
				$this->subChunkCount = $requestLimit;
			}
		}else{
			$this->clientSubChunkRequestsEnabled = false;
		}

		$cacheEnabled = CommonTypes::getBool($in);
		$blobCount = VarInt::readUnsignedInt($in);
		if($blobCount > self::MAX_BLOB_HASHES){
			throw new PacketDecodeException("Expected at most " . self::MAX_BLOB_HASHES . " blob hashes, got $blobCount");
		}
		if($cacheEnabled){
			$this->usedBlobHashes = [];
			for($i = 0; $i < $blobCount; ++$i){
				$this->usedBlobHashes[] = LE::readUnsignedLong($in);
			}
		}else{
			if($blobCount !== 0){
				throw new PacketDecodeException("Cache metadata present although the cache is disabled");
			}
			$this->usedBlobHashes = null;
		}
		$this->extraPayload = CommonTypes::getString($in);
		$this->isClientBiomeUpdate = CommonTypes::getBool($in);
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		$this->chunkPosition->write($out);
		VarInt::writeSignedInt($out, $this->dimensionId);

		if($this->clientSubChunkRequestsEnabled){
			//the payload carries no block sub-chunks in request mode; the client fetches them itself
			VarInt::writeUnsignedInt($out, 0);
			CommonTypes::putBool($out, true);
			VarInt::writeSignedInt($out, $this->subChunkCount === self::CLIENT_REQUEST_FULL_COLUMN ? -1 : $this->subChunkCount);
		}else{
			VarInt::writeUnsignedInt($out, $this->subChunkCount);
			CommonTypes::putBool($out, false);
		}

		CommonTypes::putBool($out, $this->usedBlobHashes !== null);
		VarInt::writeUnsignedInt($out, $this->usedBlobHashes === null ? 0 : count($this->usedBlobHashes));
		if($this->usedBlobHashes !== null){
			foreach($this->usedBlobHashes as $hash){
				LE::writeUnsignedLong($out, $hash);
			}
		}
		CommonTypes::putString($out, $this->extraPayload);
		CommonTypes::putBool($out, $this->isClientBiomeUpdate);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleLevelChunk($this);
	}
}
