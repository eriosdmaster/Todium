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

namespace pocketmine\command;

use pocketmine\command\defaults\TodiumCommand;
use pocketmine\data\bedrock\BedrockDataFiles;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\permission\DefaultPermissionNames;
use pocketmine\permission\DefaultPermissions;
use pocketmine\utils\TextFormat;
use pocketmine\VersionInfo;
use PHPUnit\Framework\TestCase;
use function array_map;
use function file_get_contents;
use function implode;
use function is_array;
use function is_int;
use function json_decode;
use const JSON_THROW_ON_ERROR;

/**
 * Todium addition: the report behind /todium is built from the real Composer metadata and the real data files, so
 * the test reads the same sources and compares. Sending the report to a sender is covered by the network check,
 * which runs the command on a real server console.
 */
final class TodiumCommandTest extends TestCase{

	public static function setUpBeforeClass() : void{
		//setPermission() only accepts permissions that already exist; the server registers the core ones at boot
		DefaultPermissions::registerCorePermissions();
	}

	/**
	 * @return string[]
	 */
	private static function reportLines() : array{
		return array_map(static fn(string $line) : string => TextFormat::clean($line), TodiumCommand::buildReport());
	}

	public function testCommandSharesThePermissionOfVersion() : void{
		$command = new TodiumCommand();

		self::assertSame("todium", $command->getName());
		self::assertSame([DefaultPermissionNames::COMMAND_VERSION], $command->getPermissions());
		self::assertSame((new defaults\VersionCommand())->getPermissions(), $command->getPermissions());
	}

	public function testReportNamesTheVersions() : void{
		$report = implode("\n", self::reportLines());

		self::assertStringContainsString(VersionInfo::NAME . " " . VersionInfo::VERSION()->getFullVersion(), $report);
		self::assertStringContainsString(VersionInfo::UPSTREAM_NAME . " " . VersionInfo::BASE_VERSION, $report);
		self::assertStringContainsString("Minecraft Bedrock: " . ProtocolInfo::MINECRAFT_VERSION_NETWORK . " (protocol " . ProtocolInfo::CURRENT_PROTOCOL . ")", $report);
		self::assertStringContainsString("pocketmine/bedrock-protocol: 59.0.0+bedrock-1.26.70, maintained with Todium", $report);
	}

	public function testReportWarnsOnlyWhenTheDataProtocolDiffers() : void{
		$data = json_decode((string) file_get_contents(BedrockDataFiles::PROTOCOL_INFO_JSON), true, flags: JSON_THROW_ON_ERROR);
		self::assertIsArray($data);
		$version = $data["version"] ?? null;
		self::assertIsArray($version);
		$major = $version["major"] ?? null;
		$minor = $version["minor"] ?? null;
		$patch = $version["patch"] ?? null;
		$dataProtocol = $version["protocol_version"] ?? null;
		self::assertIsInt($major);
		self::assertIsInt($minor);
		self::assertIsInt($patch);
		self::assertIsInt($dataProtocol);
		$dataMinecraft = "$major.$minor.$patch";

		$warnings = [];
		foreach(self::reportLines() as $line){
			if(str_starts_with($line, "WARNING: the data files are for protocol")){
				$warnings[] = $line;
			}
		}

		if($dataProtocol === ProtocolInfo::CURRENT_PROTOCOL){
			self::assertSame([], $warnings, "no warning is expected when the data files match the server protocol");
		}else{
			self::assertCount(1, $warnings, "the report has to warn when the data files are for another protocol");
			self::assertStringContainsString("for protocol $dataProtocol", $warnings[0]);
			self::assertStringContainsString("accepts protocol " . ProtocolInfo::CURRENT_PROTOCOL, $warnings[0]);
			self::assertStringContainsString("generated for Minecraft $dataMinecraft, protocol $dataProtocol", implode("\n", self::reportLines()));
		}
	}
}
