<?php

declare(strict_types=1);

namespace TodiumCheck;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\cache\CraftingDataCache;
use pocketmine\network\mcpe\cache\StaticPacketCache;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\AvailableCommandsPacket;
use pocketmine\network\mcpe\protocol\types\command\CommandData;
use pocketmine\network\mcpe\protocol\ItemRegistryPacket;
use pocketmine\network\mcpe\protocol\NetworkSettingsPacket;
use pocketmine\network\mcpe\protocol\serializer\AvailableCommandsPacketAssembler;
use pocketmine\network\mcpe\protocol\types\CompressionAlgorithm;
use pocketmine\network\mcpe\protocol\types\command\CommandHardEnum;
use pocketmine\network\mcpe\protocol\types\command\CommandOverload;
use pocketmine\network\mcpe\protocol\types\command\CommandParameter;
use pocketmine\network\mcpe\protocol\types\command\CommandPermissions;
use pocketmine\plugin\PluginBase;
use function implode;
use function is_string;
use function sprintf;
use function strlen;
use function substr;

final class Main extends PluginBase{

	protected function onLoad() : void{
		require_once \pocketmine\PATH . "packages/bedrock-protocol/tools/mojang_schema/SchemaCodec.php";
	}

	protected function onEnable() : void{
		$server = $this->getServer();
		$docs = getenv("MOJANG_PROTOCOL_DOCS");
		$reportEnv = getenv("TODIUM_SCHEMA_CHECK_REPORT");
		$report = is_string($reportEnv) && $reportEnv !== "" ? $reportEnv : $server->getDataPath() . "schema-check.txt";
		$lines = [];

		$codec = null;
		try{
			if(!is_string($docs) || $docs === ""){
				throw new \InvalidArgumentException("Set MOJANG_PROTOCOL_DOCS to the json directory of a Mojang/bedrock-protocol-docs checkout for the target version");
			}
			$codec = new \pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec(new \pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaRepository($docs));
		}catch(\Throwable $e){
			$lines[] = "codec: " . $e->getMessage();
		}

		if($codec !== null){
			$commandData = [];
			foreach($server->getCommandMap()->getCommands() as $command){
				$lname = strtolower($command->getLabel());
				$aliases = $command->getAliases();
				$aliasObj = count($aliases) > 0 ? new CommandHardEnum(ucfirst($command->getLabel()) . "Aliases", $aliases) : null;
				$description = $command->getDescription();
				$commandData[$command->getLabel()] = new CommandData($lname, $description instanceof \pocketmine\lang\Translatable ? $server->getLanguage()->translate($description) : $description, 0, CommandPermissions::NORMAL, $aliasObj, [new CommandOverload(chaining: false, parameters: [CommandParameter::standard("args", AvailableCommandsPacket::ARG_TYPE_RAWTEXT, 0, true)])], chainedSubCommandData: []);
			}

			$packets = [
				"BiomeDefinitionListPacket" => StaticPacketCache::getInstance()->getBiomeDefs(),
				"AvailableActorIdentifiersPacket" => StaticPacketCache::getInstance()->getAvailableActorIdentifiers(),
				"CraftingDataPacket" => CraftingDataCache::getInstance()->getCache($server->getCraftingManager()),
				"ItemRegistryPacket" => ItemRegistryPacket::create((new TypeConverter())->getItemTypeDictionary()->getEntries()),
				"AvailableCommandsPacket" => AvailableCommandsPacketAssembler::assemble(array_values($commandData), [], []),
				"NetworkSettingsPacket" => NetworkSettingsPacket::create(256, CompressionAlgorithm::ZLIB, false, 0, 0.0)
			];

			$failures = 0;
			foreach($packets as $name => $packet){
				try{
					$writer = new ByteBufferWriter();
					$packet->encode($writer);
					$bytes = $writer->getData();
					$reader = new ByteBufferReader($bytes);
					VarInt::readUnsignedInt($reader);
					$payload = substr($bytes, $reader->getOffset());
					$result = $codec->decodePacket($name, $payload);
					$status = $result["consumed"] === strlen($payload) ? sprintf("OK (%d bytes)", strlen($payload)) : sprintf("MISMATCH consumed %d of %d", $result["consumed"], strlen($payload));
					$lines[] = "$name: $status";
					if($result["consumed"] !== strlen($payload)){ $failures++; }
				}catch(\Throwable $e){
					$lines[] = "$name: " . get_class($e) . ": " . substr($e->getMessage(), 0, 300);
					$failures++;
				}
			}
			$lines[] = "FAILURES: $failures";
		}

		file_put_contents($report, implode("\n", $lines) . "\n");
		$server->shutdown();
	}
}
