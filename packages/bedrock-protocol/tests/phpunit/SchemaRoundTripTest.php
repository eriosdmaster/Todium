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
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\PacketSamples;
use function dirname;
use function sprintf;
use function strlen;
use function substr;

/**
 * Checks every packet that has a serializer against Mojang's schema for 1.26.70. A sample packet
 * (see PacketSamples) is encoded with BedrockProtocol, decoded with the schema, encoded again from
 * the decoded tree and the two byte strings are compared; finally BedrockProtocol itself must
 * decode the bytes and encode them back unchanged.
 */
final class SchemaRoundTripTest extends MojangSchemaTestCase{

	/** @return array<string, array{string}> */
	public static function packetProvider() : array{
		$cases = [];
		foreach(PacketSamples::names(dirname(__DIR__, 2) . "/tools/mojang-docs/1.26.70/packet_ids.json") as $name){
			$cases[$name] = [$name];
		}
		return $cases;
	}

	/** @dataProvider packetProvider */
	public function testRoundTrip(string $name) : void{
		$class = PacketSamples::packetClass($name);
		$packet = (new PacketSamples())->create($class);
		$bytes = PacketSamples::encode($packet);
		$reader = new ByteBufferReader($bytes);
		$header = VarInt::readUnsignedInt($reader);
		$payload = substr($bytes, $reader->getOffset());

		$result = $this->getCodec()->decodePacket($name, $payload);
		self::assertSame(strlen($payload), $result["consumed"], sprintf(
			"%s: the schema decoder consumed %d of %d payload bytes",
			$name,
			$result["consumed"],
			strlen($payload)
		));
		self::assertSame($payload, $this->getCodec()->encodePacket($name, $result["value"]), "$name: re-encoding the schema tree produced different bytes");

		$decoded = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
		self::assertInstanceOf(DataPacket::class, $decoded);
		$decoded->decode(new ByteBufferReader($bytes));
		self::assertSame($bytes, PacketSamples::encode($decoded), "$name: BedrockProtocol did not reproduce the bytes after decoding");
		self::assertSame($header & DataPacket::PID_MASK, $class::NETWORK_ID, "$name: packet id in the header");
	}
}
