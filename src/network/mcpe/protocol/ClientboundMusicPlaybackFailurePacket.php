<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
 */

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol;

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function array_values;
use function count;
use function method_exists;
use function strlen;

/** Bedrock 1.26.70 protocol 2259 music playback failures. */
final class ClientboundMusicPlaybackFailurePacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::CLIENTBOUND_MUSIC_PLAYBACK_FAILURE_PACKET;
	public const STATE_LOCAL = 0;
	public const STATE_ONLINE = 1;
	public const STATE_NOT_FOUND = 2;
	public const STATE_PENDING = 3;

	/** @var array<int, array{state: int, description: string}> */
	private array $failures;

	/** @generate-create-func
	 * @param array<int, array{state: int, description: string}> $failures
	 */
	public static function create(array $failures) : self{
		if(count($failures) > 28){
			throw new \InvalidArgumentException("At most 28 music playback failures are allowed");
		}
		foreach($failures as $failure){
			if($failure["state"] < self::STATE_LOCAL || $failure["state"] > self::STATE_PENDING || strlen($failure["description"]) > 65536){
				throw new \InvalidArgumentException("Invalid music playback failure entry");
			}
		}
		$result = new self();
		$result->failures = array_values($failures);
		return $result;
	}

	/** @return array<int, array{state: int, description: string}> */
	public function getFailures() : array{ return $this->failures; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$count = VarInt::readUnsignedInt($in);
		if($count > 28){
			throw new PacketDecodeException("At most 28 music playback failures are allowed");
		}
		$this->failures = [];
		for($i = 0; $i < $count; ++$i){
			$state = Byte::readUnsigned($in);
			$description = CommonTypes::getString($in);
			if($state > self::STATE_PENDING || strlen($description) > 65536){
				throw new PacketDecodeException("Invalid music playback failure entry");
			}
			$this->failures[] = ["state" => $state, "description" => $description];
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		VarInt::writeUnsignedInt($out, count($this->failures));
		foreach($this->failures as $failure){
			Byte::writeUnsigned($out, $failure["state"]);
			CommonTypes::putString($out, $failure["description"]);
		}
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return method_exists($handler, "handleClientboundMusicPlaybackFailure")
			? $handler->handleClientboundMusicPlaybackFailure($this)
			: true;
	}
}
