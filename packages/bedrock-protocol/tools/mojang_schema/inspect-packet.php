<?php

/*
 * Todium addition to BedrockProtocol.
 * Licensed under the same terms as BedrockProtocol (LGPL-3.0).
 *
 * Decodes a packet payload from hex bytes using Mojang's protocol schema, and prints the result as
 * JSON. Useful for comparing BedrockProtocol's serializer output with Mojang's description.
 *
 * Usage:
 *   php tools/mojang_schema/inspect-packet.php <schema-dir> <PacketSchemaName> <hex>|@<file>
 *
 * The hex must contain the payload only (without the packet ID header).
 */

declare(strict_types=1);

if(count($argv) < 4){
	fwrite(STDERR, "Usage: php tools/mojang_schema/inspect-packet.php <schema-dir> <PacketSchemaName> <hex>|@<file>" . PHP_EOL);
	exit(1);
}

require __DIR__ . "/../../vendor/autoload.php";

use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodecException;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaRepository;

$hex = str_starts_with($argv[3], "@") ? trim(file_get_contents(substr($argv[3], 1))) : $argv[3];
$bytes = hex2bin(preg_replace('/\s+/', "", $hex));
if($bytes === false){
	fwrite(STDERR, "Invalid hex input" . PHP_EOL);
	exit(1);
}

try{
	$codec = new SchemaCodec(new SchemaRepository($argv[1]));
	$result = $codec->decodePacket($argv[2], $bytes);
}catch(SchemaCodecException $e){
	fwrite(STDERR, $e->getMessage() . PHP_EOL);
	exit(2);
}

echo json_encode($result["value"], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
fwrite(STDERR, "consumed {$result["consumed"]} of " . strlen($bytes) . " bytes" . PHP_EOL);
