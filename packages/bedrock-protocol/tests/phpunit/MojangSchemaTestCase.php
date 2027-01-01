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
use PHPUnit\Framework\TestCase;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodecException;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaRepository;
use function getenv;
use function is_array;
use function is_float;
use function is_string;
use function sprintf;

/**
 * Base class for tests that check BedrockProtocol's serializers against the packet schemas
 * published by Mojang (https://github.com/Mojang/bedrock-protocol-docs).
 *
 * The schemas are not redistributed with this package; set MOJANG_PROTOCOL_DOCS to the "json"
 * directory of a checkout of the matching version to run these tests. They are skipped otherwise.
 */
abstract class MojangSchemaTestCase extends TestCase{

	private static ?SchemaCodec $codec = null;
	private static bool $initialized = false;

	protected function setUp() : void{
		if(!self::$initialized){
			self::$initialized = true;
			$dir = getenv("MOJANG_PROTOCOL_DOCS");
			if(is_string($dir) && $dir !== ""){
				self::$codec = new SchemaCodec(new SchemaRepository($dir));
			}
		}
		if(self::$codec === null){
			self::markTestSkipped("Set MOJANG_PROTOCOL_DOCS to the json directory of a Mojang/bedrock-protocol-docs checkout to run schema conformance tests");
		}
	}

	final protected function getCodec() : SchemaCodec{
		if(self::$codec === null){
			self::fail("Schema codec is not available");
		}
		return self::$codec;
	}

	/**
	 * Encodes the packet with BedrockProtocol, decodes the bytes with Mojang's schema and compares
	 * the result with the expected value tree. Also asserts that every byte was consumed.
	 *
	 * @param array<string, mixed> $expected
	 * @throws SchemaCodecException
	 */
	protected function assertEncodesToSchema(string $schema, DataPacket $packet, array $expected) : void{
		$writer = new ByteBufferWriter();
		$packet->encode($writer);
		$bytes = $writer->getData();
		$reader = new ByteBufferReader($bytes);
		$header = VarInt::readUnsignedInt($reader);
		$payload = substr($bytes, $reader->getOffset());

		$result = $this->getCodec()->decodePacket($schema, $payload);
		self::assertSame(strlen($payload), $result["consumed"], sprintf(
			"%s: the schema decoder consumed %d of %d payload bytes (packet id in header: %d)",
			$schema,
			$result["consumed"],
			strlen($payload),
			$header & DataPacket::PID_MASK
		));
		self::assertTreeEquals($expected, $result["value"], $schema);
	}

	/**
	 * Compares value trees. Floats are compared with a tolerance, because they travel as 32-bit values.
	 *
	 * @param mixed $expected
	 * @param mixed $actual
	 */
	private static function assertTreeEquals(mixed $expected, mixed $actual, string $path) : void{
		if(is_array($expected)){
			self::assertIsArray($actual, "$path should be an object or array");
			self::assertSame(array_keys($expected), array_keys($actual), "$path has different keys");
			foreach($expected as $key => $expectedValue){
				self::assertTreeEquals($expectedValue, $actual[$key], $path . "." . $key);
			}
			return;
		}
		if(is_float($expected)){
			self::assertIsFloat($actual, "$path should be a float");
			self::assertEqualsWithDelta($expected, $actual, 1.0e-5, "$path differs");
			return;
		}
		self::assertSame($expected, $actual, "$path differs");
	}

	/**
	 * Encodes a value tree with Mojang's schema and decodes it with BedrockProtocol.
	 * The returned packet can then be checked with the usual assertions.
	 *
	 *
	 * @template T of DataPacket
	 * @param T $prototype
	 * @param array<string, mixed> $tree
	 * @return T
	 * @throws SchemaCodecException
	 */
	protected function decodeFromSchema(string $schema, DataPacket $prototype, array $tree) : DataPacket{
		$bytes = VarInt::packUnsignedInt($prototype->pid()) . $this->getCodec()->encodePacket($schema, $tree);
		$packet = clone $prototype;
		$packet->decode(new ByteBufferReader($bytes));
		return $packet;
	}

	/**
	 * Asserts that BedrockProtocol rejects the bytes described by the value tree.
	 *
	 * @template T of DataPacket
	 * @param T $prototype
	 * @param array<string, mixed> $tree
	 */
	protected function assertRejectsSchemaTree(string $schema, DataPacket $prototype, array $tree) : void{
		$bytes = VarInt::packUnsignedInt($prototype->pid()) . $this->getCodec()->encodePacket($schema, $tree);
		$packet = clone $prototype;
		$reader = new ByteBufferReader($bytes);
		$rejected = false;
		try{
			$packet->decode($reader);
			self::assertSame(0, $reader->getUnreadLength(), $schema . ": trailing bytes were not consumed");
		}catch(PacketDecodeException){
			$rejected = true;
		}
		self::assertTrue($rejected, $schema . ": invalid data was accepted");
	}
}
