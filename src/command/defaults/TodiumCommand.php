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

namespace pocketmine\command\defaults;

use Composer\InstalledVersions;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\data\bedrock\BedrockDataFiles;
use pocketmine\network\mcpe\nethernet\NetherNetInterface;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\network\mcpe\raklib\RakLibInterface;
use pocketmine\permission\DefaultPermissionNames;
use pocketmine\utils\TextFormat;
use pocketmine\VersionInfo;
use function file_get_contents;
use function get_class;
use function implode;
use function array_unique;
use function array_values;
use function in_array;
use function is_array;
use function is_int;
use function json_decode;
use function realpath;
use function str_starts_with;
use const JSON_THROW_ON_ERROR;

/**
 * Todium addition: reports the versions this server was built from and whether the bundled data files match the
 * protocol it speaks. After a Minecraft update these are the first things to check, and /version does not show them.
 *
 * The command reuses the permission of /version, so it is available to the console, operators and every player,
 * exactly like /version.
 */
final class TodiumCommand extends Command{

	private const BEDROCK_DATA_PACKAGE = "pocketmine/bedrock-data";
	private const BEDROCK_PROTOCOL_PACKAGE = "pocketmine/bedrock-protocol";

	public function __construct(){
		parent::__construct(
			"todium",
			"Shows the Todium version, the Minecraft protocol it accepts and the versions of the bundled protocol and data packages"
		);
		$this->setPermission(DefaultPermissionNames::COMMAND_VERSION);
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args){
		foreach(self::buildReport(self::runningTransports($sender)) as $line){
			$sender->sendMessage($line);
		}

		return true;
	}

	/**
	 * Names of the transports the running server actually accepted, in the order the server started them.
	 *
	 * @param CommandSender $sender the command's sender, which knows the server
	 * @return list<string>
	 */
	private static function runningTransports(CommandSender $sender) : array{
		$transports = [];
		foreach($sender->getServer()->getNetwork()->getInterfaces() as $interface){
			$name = match(get_class($interface)){
				NetherNetInterface::class => "nethernet",
				RakLibInterface::class => "raknet",
				default => null
			};
			if($name !== null){
				$transports[] = $name;
			}
		}
		return array_values(array_unique($transports)); //one transport runs one interface per IP family
	}

	/**
	 * Builds the lines shown by the command. Plain data only, so it can be checked without a running server.
	 *
	 * @param list<string> $transports names of the transports the running server accepted
	 * @return string[]
	 */
	public static function buildReport(array $transports = []) : array{
		$lines = [
			TextFormat::GREEN . "---- " . VersionInfo::NAME . " " . VersionInfo::VERSION()->getFullVersion() . " ----",
			"Fork of " . VersionInfo::UPSTREAM_NAME . " " . VersionInfo::BASE_VERSION . " (commit " . VersionInfo::GIT_HASH() . ")",
			"Minecraft Bedrock: " . TextFormat::GREEN . ProtocolInfo::MINECRAFT_VERSION_NETWORK . TextFormat::RESET
			. " (protocol " . TextFormat::GREEN . ProtocolInfo::CURRENT_PROTOCOL . TextFormat::RESET . ")"
		];

		if($transports !== []){
			$lines[] = "Transports: " . TextFormat::GREEN . implode(", ", $transports) . TextFormat::RESET
			. " (" . (in_array("nethernet", $transports, true) ? "NetherNet serves Minecraft 1.26.60 and newer" : "clients of Minecraft 1.26.60 and newer cannot connect") . ")";
		}

		$protocolPackage = self::packageVersion(self::BEDROCK_PROTOCOL_PACKAGE);
		$protocolPackageLocation = self::packageIsBundled(self::BEDROCK_PROTOCOL_PACKAGE) ? ", maintained with Todium" : "";
		$lines[] = self::BEDROCK_PROTOCOL_PACKAGE . ": " . TextFormat::GREEN . $protocolPackage . TextFormat::RESET . $protocolPackageLocation;

		$dataVersion = self::packageVersion(self::BEDROCK_DATA_PACKAGE);
		$dataInfo = self::bedrockDataProtocolInfo();
		if($dataInfo !== null){
			$lines[] = self::BEDROCK_DATA_PACKAGE . ": " . TextFormat::GREEN . $dataVersion . TextFormat::RESET
				. " (generated for Minecraft " . $dataInfo["version"] . ", protocol " . $dataInfo["protocol"] . ")";
			if($dataInfo["protocol"] !== ProtocolInfo::CURRENT_PROTOCOL){
				$lines[] = TextFormat::YELLOW . "WARNING: the data files are for protocol " . $dataInfo["protocol"]
					. " but the server accepts protocol " . ProtocolInfo::CURRENT_PROTOCOL . ". Blocks, items, recipes and biomes"
					. " added in Minecraft " . ProtocolInfo::MINECRAFT_VERSION_NETWORK . " are not available until a matching "
					. self::BEDROCK_DATA_PACKAGE . " release is installed." . TextFormat::RESET;
			}
		}else{
			$lines[] = self::BEDROCK_DATA_PACKAGE . ": " . TextFormat::GREEN . $dataVersion . TextFormat::RESET . " (protocol info not readable)";
		}

		return $lines;
	}

	/**
	 * Returns the version Composer recorded for a package, or "unknown" when another package merely provides its
	 * name or it was not registered with Composer at all.
	 */
	private static function packageVersion(string $package) : string{
		try{
			return InstalledVersions::getPrettyVersion($package) ?? "unknown";
		}catch(\OutOfBoundsException){
			return "unknown";
		}
	}

	/**
	 * A package is "bundled" when Todium ships it inside its own source tree (packages/) instead of pulling it from
	 * Composer's cache like the other dependencies.
	 */
	private static function packageIsBundled(string $package) : bool{
		try{
			$installPath = realpath((string) InstalledVersions::getInstallPath($package));
			$bundledPath = realpath(\pocketmine\PATH . "packages");
			return $installPath !== false && $bundledPath !== false && str_starts_with($installPath, $bundledPath);
		}catch(\OutOfBoundsException){
			return false;
		}
	}

	/**
	 * Reads the Minecraft version and protocol the bedrock-data files were generated from.
	 *
	 * @return array{version: string, protocol: int}|null
	 */
	private static function bedrockDataProtocolInfo() : ?array{
		$raw = @file_get_contents(BedrockDataFiles::PROTOCOL_INFO_JSON);
		if($raw === false){
			return null;
		}
		try{
			$data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
		}catch(\JsonException){
			return null;
		}
		if(!is_array($data) || !isset($data["version"]) || !is_array($data["version"])){
			return null;
		}
		$version = $data["version"];
		if(!isset($version["major"], $version["minor"], $version["patch"], $version["protocol_version"])){
			return null;
		}
		if(!is_int($version["major"]) || !is_int($version["minor"]) || !is_int($version["patch"]) || !is_int($version["protocol_version"])){
			return null;
		}

		return [
			"version" => $version["major"] . "." . $version["minor"] . "." . $version["patch"],
			"protocol" => $version["protocol_version"]
		];
	}
}
