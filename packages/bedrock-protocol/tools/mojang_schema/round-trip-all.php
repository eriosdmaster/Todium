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

/*
 * Audits every packet against Mojang's schemas: each packet is filled with representative values,
 * encoded with BedrockProtocol, decoded with the schema, encoded again from the decoded tree, and
 * the two byte strings are compared.
 *
 * Usage: php round-trip-all.php <docs-json-dir> [packet-name-filter]
 */

namespace pocketmine\network\mcpe\protocol\tools\mojang_schema;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\PacketSamples;
use ReflectionClass;
use function count;
use function dirname;
use function str_contains;
use function strlen;
use function substr;

require dirname(__DIR__, 4) . "/vendor/autoload.php";
require __DIR__ . "/SchemaCodec.php";
require __DIR__ . "/PacketAutoFiller.php";
require __DIR__ . "/PacketSamples.php";

[$docsDir, $filter] = [$argv[1] ?? "", $argv[2] ?? ""];
if($docsDir === ""){
	fwrite(STDERR, "Usage: php round-trip-all.php <docs-json-dir> [packet-name-filter]\n");
	exit(1);
}

$names = PacketSamples::names(dirname(__DIR__) . "/mojang-docs/1.26.70/packet_ids.json");
$repository = new SchemaRepository($docsDir);
$codec = new SchemaCodec($repository);
$samples = new PacketSamples();
$ok = 0;
$failed = [];
foreach($names as $name){
	if($filter !== "" && !str_contains($name, $filter)){
		continue;
	}
	$class = "pocketmine\\network\\mcpe\\protocol\\" . $name;
	if(!class_exists($class)){
		$failed[$name] = "no class";
		continue;
	}
	try{
		$bytes = PacketSamples::encode($samples->create($class));
	}catch(\Throwable $e){
		$failed[$name] = get_class($e) . ": " . $e->getMessage();
		continue;
	}
	$reader = new ByteBufferReader($bytes);
	VarInt::readUnsignedInt($reader);
	$payload = substr($bytes, $reader->getOffset());
	try{
		$result = $codec->decodePacket($name, $payload);
		if($result["consumed"] !== strlen($payload)){
			$failed[$name] = "schema consumed {$result["consumed"]} of " . strlen($payload) . " bytes";
			continue;
		}
		$again = $codec->encodePacket($name, $result["value"]);
		if($again !== $payload){
			$failed[$name] = "re-encoded bytes differ: " . bin2hex($payload) . " vs " . bin2hex($again);
			continue;
		}
		$decoded = (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$decoded->decode(new ByteBufferReader($bytes));
		$rewrite = new ByteBufferWriter();
		$decoded->encode($rewrite);
		if($rewrite->getData() !== $bytes){
			$failed[$name] = "BedrockProtocol round trip differs: " . bin2hex($bytes) . " vs " . bin2hex($rewrite->getData());
			continue;
		}
		$ok++;
	}catch(\Throwable $e){
		$failed[$name] = get_class($e) . ": " . $e->getMessage();
	}
}
foreach($failed as $name => $reason){
	echo "$name: $reason\n";
}
echo "OK: $ok, failed: " . count($failed) . "\n";
