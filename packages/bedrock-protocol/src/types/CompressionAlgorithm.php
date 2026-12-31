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

/**
 * List of supported compression algorithms for compressing packet batches.
 */
final class CompressionAlgorithm{

	private function __construct(){
		//NOOP
	}

	public const ZLIB = 0;
	public const SNAPPY = 1;

	//binary value documented by Mojang (uint16 field); 255 was never a valid value on the wire
	/**
	 * Marker of an uncompressed packet batch in the framing byte. NetworkSettingsPacket carries
	 * "no compression" as 0xffff instead (see NetworkSettingsPacket::COMPRESSION_ALGORITHM_NONE).
	 */
	public const NONE = 255;
}
