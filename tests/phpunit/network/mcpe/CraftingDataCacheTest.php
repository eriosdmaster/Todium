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

namespace pocketmine\network\mcpe;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\crafting\CraftingManagerFromDataHelper;
use pocketmine\data\bedrock\BedrockDataFiles;
use pocketmine\network\mcpe\cache\CraftingDataCache;
use pocketmine\network\mcpe\protocol\CraftingDataPacket;
use pocketmine\timings\Timings;
use PHPUnit\Framework\TestCase;
use function getenv;
use function is_string;
use function strlen;
use function substr;

/**
 * Checks that the crafting data built from the real recipe files can be encoded for Bedrock 1.26.70,
 * whose recipe ingredients carry item names instead of numeric item descriptors.
 */
final class CraftingDataCacheTest extends TestCase{

	protected function setUp() : void{
		Timings::init();
	}

	public function testRealRecipesEncode() : void{
		$manager = CraftingManagerFromDataHelper::make(BedrockDataFiles::RECIPES);
		$packet = CraftingDataCache::getInstance()->getCache($manager);

		$writer = new ByteBufferWriter();
		$packet->encode($writer);
		self::assertGreaterThan(0, strlen($writer->getData()));
	}

	/**
	 * Decodes the packet with Mojang's CraftingDataPacket schema. Skipped unless MOJANG_PROTOCOL_DOCS
	 * points to the json directory of a Mojang/bedrock-protocol-docs checkout for the target version.
	 */
	public function testRealRecipesMatchSchema() : void{
		$docs = getenv("MOJANG_PROTOCOL_DOCS");
		if(!is_string($docs) || $docs === ""){
			self::markTestSkipped("Set MOJANG_PROTOCOL_DOCS to the json directory of a Mojang/bedrock-protocol-docs checkout to run schema conformance tests");
		}
		$tools = \pocketmine\PATH . "packages/bedrock-protocol/tools/mojang_schema/";
		require_once $tools . "SchemaCodec.php";

		$manager = CraftingManagerFromDataHelper::make(BedrockDataFiles::RECIPES);
		$packet = CraftingDataCache::getInstance()->getCache($manager);
		$writer = new ByteBufferWriter();
		$packet->encode($writer);
		$bytes = $writer->getData();
		$reader = new ByteBufferReader($bytes);
		$header = VarInt::readUnsignedInt($reader);
		$payload = substr($bytes, $reader->getOffset());

		$codec = new \pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec(new \pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaRepository($docs));
		$result = $codec->decodePacket("CraftingDataPacket", $payload);
		self::assertSame(strlen($payload), $result["consumed"], "the schema decoder did not consume every byte of the crafting data");
		self::assertSame(CraftingDataPacket::NETWORK_ID, $header & CraftingDataPacket::PID_MASK);
	}
}
