<?php

/*
 * Todium addition to BedrockProtocol.
 * Licensed under the same terms as BedrockProtocol (LGPL-3.0).
 *
 * Builds a protocol_info.json for the official generate-protocol-info.php tool from the packet IDs
 * published by Mojang in Mojang/bedrock-protocol-docs.
 *
 * Mojang publishes the ID of every documented packet in the "[cereal:packet]" metadata of its schema
 * file. The consolidated MinecraftPacketIds.json table omits packets, so it is not used here.
 *
 * Usage: php tools/todium-generate-protocol-info-json.php <packet_ids.json> <output protocol_info.json> [--beta]
 *
 * packet_ids.json format:
 * {
 *   "minecraft_version": "1.26.70",
 *   "protocol_version": 2259,
 *   "packets": { "LoginPacket": 1, ... }
 * }
 */

declare(strict_types=1);

if(count($argv) < 3){
	fwrite(STDERR, "Usage: php tools/todium-generate-protocol-info-json.php <packet_ids.json> <output protocol_info.json> [--beta]" . PHP_EOL);
	exit(1);
}

$raw = file_get_contents($argv[1]);
if($raw === false){
	fwrite(STDERR, "Couldn't read " . $argv[1] . PHP_EOL);
	exit(1);
}
try{
	$table = json_decode($raw, associative: true, flags: JSON_THROW_ON_ERROR);
}catch(JsonException $e){
	fwrite(STDERR, "Invalid JSON: " . $e->getMessage() . PHP_EOL);
	exit(1);
}

$packets = $table["packets"] ?? null;
$protocolVersion = $table["protocol_version"] ?? null;
$minecraftVersion = $table["minecraft_version"] ?? null;
$beta = in_array("--beta", $argv, true);
if(!is_array($packets) || !is_int($protocolVersion) || !is_string($minecraftVersion)){
	fwrite(STDERR, "Unexpected packet_ids.json structure" . PHP_EOL);
	exit(1);
}

if(preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $minecraftVersion, $matches) !== 1){
	fwrite(STDERR, "Unrecognized Minecraft version string (expected major.minor.patch): $minecraftVersion" . PHP_EOL);
	exit(1);
}
[, $major, $minor, $patch] = $matches;

foreach($packets as $name => $id){
	if(!is_string($name) || !is_int($id)){
		fwrite(STDERR, "Invalid packet entry \"$name\", expected string => int" . PHP_EOL);
		exit(1);
	}
}
asort($packets, SORT_NUMERIC);

$output = [
	"version" => [
		"major" => (int) $major,
		"minor" => (int) $minor,
		"patch" => (int) $patch,
		//only used for the display string of beta builds; Mojang's docs don't publish a build revision
		"revision" => 0,
		"beta" => $beta,
		"protocol_version" => $protocolVersion
	],
	"packets" => $packets
];

if(file_put_contents($argv[2], json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false){
	fwrite(STDERR, "Couldn't write " . $argv[2] . PHP_EOL);
	exit(1);
}
echo "Wrote " . count($packets) . " packet IDs for Minecraft $minecraftVersion (protocol $protocolVersion) to " . $argv[2] . PHP_EOL;
