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

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\CompressionAlgorithm;
use pocketmine\network\mcpe\protocol\types\SctpRecoveryProfile;

/**
 * This is the first packet sent by the server in a game session, in response to a network settings request (only if
 * protocol versions are a match). It includes values for things like which compression algorithm to use, size threshold
 * for compressing packets, and more.
 */
class NetworkSettingsPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::NETWORK_SETTINGS_PACKET;

	/** Value of the "None" member of the wire enum; the framing byte uses CompressionAlgorithm::NONE instead. */
	public const COMPRESSION_ALGORITHM_NONE = 0xffff;

	public const COMPRESS_NOTHING = 0;
	public const COMPRESS_EVERYTHING = 1;

	private int $compressionThreshold;
	private int $compressionAlgorithm;
	private bool $enableClientThrottling;
	private int $clientThrottleThreshold;
	private float $clientThrottleScalar;
	/** @phpstan-var SctpRecoveryProfile::* */
	private int $sctpRecoveryProfile;

	/**
	 * @generate-create-func
	 * @phpstan-param SctpRecoveryProfile::* $sctpRecoveryProfile
	 */
	public static function create(int $compressionThreshold, int $compressionAlgorithm, bool $enableClientThrottling, int $clientThrottleThreshold, float $clientThrottleScalar, int $sctpRecoveryProfile = SctpRecoveryProfile::DEFAULT) : self{
		$result = new self;
		$result->compressionThreshold = $compressionThreshold;
		$result->compressionAlgorithm = $compressionAlgorithm;
		$result->enableClientThrottling = $enableClientThrottling;
		$result->clientThrottleThreshold = $clientThrottleThreshold;
		$result->clientThrottleScalar = $clientThrottleScalar;
		$result->sctpRecoveryProfile = $sctpRecoveryProfile;
		return $result;
	}

	public function canBeSentBeforeLogin() : bool{
		return true;
	}

	public function getCompressionThreshold() : int{
		return $this->compressionThreshold;
	}

	/**
	 * @see CompressionAlgorithm
	 */
	public function getCompressionAlgorithm() : int{ return $this->compressionAlgorithm; }

	private static function fromWireCompressionAlgorithm(int $value) : int{
		return $value === self::COMPRESSION_ALGORITHM_NONE ? CompressionAlgorithm::NONE : $value;
	}

	public function isEnableClientThrottling() : bool{ return $this->enableClientThrottling; }

	public function getClientThrottleThreshold() : int{ return $this->clientThrottleThreshold; }

	public function getClientThrottleScalar() : float{ return $this->clientThrottleScalar; }

	public function getSctpRecoveryProfile() : int{ return $this->sctpRecoveryProfile; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->compressionThreshold = LE::readUnsignedShort($in);
		$this->compressionAlgorithm = self::fromWireCompressionAlgorithm(LE::readUnsignedShort($in));
		$this->enableClientThrottling = CommonTypes::getBool($in);
		$this->clientThrottleThreshold = Byte::readUnsigned($in);
		$this->clientThrottleScalar = LE::readFloat($in);
		$sctpRecoveryProfile = Byte::readUnsigned($in);
		if($sctpRecoveryProfile !== SctpRecoveryProfile::DEFAULT && $sctpRecoveryProfile !== SctpRecoveryProfile::FAST && $sctpRecoveryProfile !== SctpRecoveryProfile::BALANCED){
			throw new PacketDecodeException("Unknown SCTP recovery profile $sctpRecoveryProfile");
		}
		$this->sctpRecoveryProfile = $sctpRecoveryProfile;
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		LE::writeUnsignedShort($out, $this->compressionThreshold);
		LE::writeUnsignedShort($out, $this->compressionAlgorithm === CompressionAlgorithm::NONE ? self::COMPRESSION_ALGORITHM_NONE : $this->compressionAlgorithm);
		CommonTypes::putBool($out, $this->enableClientThrottling);
		Byte::writeUnsigned($out, $this->clientThrottleThreshold);
		LE::writeFloat($out, $this->clientThrottleScalar);
		Byte::writeUnsigned($out, $this->sctpRecoveryProfile);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleNetworkSettings($this);
	}
}
