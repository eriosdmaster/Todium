<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  |__/_____| |  | |  __/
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

/**
 * Todium network check: NetherNet.
 *
 * Boots the real server from this source tree with the NetherNet transport and plays the client half against it
 * with nethernet-client.php: HTTP signaling, WebRTC with both data channels, the first game packets (decoded with
 * the real packet classes), malformed packets, and the strict client-identity policy.
 *
 * Needs a PHP binary with the rtc extension (ext-rtc). Pass it with --php=; defaults to the binary running this
 * script. The exit code is 0 when every check passes.
 *
 * Usage:
 *   php tools/todium-netcheck/netcheck-nethernet.php [--php=/path/to/php] [--port=19199] [--data=/tmp/todium-netcheck-data]
 */

namespace Todium\NetCheck;

use pocketmine\utils\TextFormat;
use function array_filter;
use function array_slice;
use function fclose;
use function is_resource;
use function shell_exec;
use function str_replace;
use function count;
use function dirname;
use function escapeshellarg;
use function explode;
use function file_put_contents;
use function fwrite;
use function getenv;
use function hrtime;
use function implode;
use function ini_get;
use function is_dir;
use function is_string;
use function json_decode;
use function json_encode;
use function mkdir;
use function openssl_pkey_export;
use function openssl_pkey_get_details;
use function openssl_pkey_get_private;
use function openssl_pkey_new;
use function preg_match;
use function proc_close;
use function proc_open;
use function proc_terminate;
use function sleep;
use function str_contains;
use function stream_get_contents;
use function stream_set_blocking;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function unlink;
use const JSON_THROW_ON_ERROR;

require_once dirname(__DIR__, 2) . "/vendor/autoload.php";
require_once __DIR__ . "/server_process.php";

final class NetherNetCheck{

	/** @var array{string, bool, string}[] */
	private array $results = [];

	/**
	 * @param list<string> $argv
	 */
	public static function main(array $argv) : int{
		$options = [];
		foreach($argv as $argument){
			if(preg_match('~^--([a-z-]+)=(.*)$~', $argument, $match) === 1){
				$options[$match[1]] = $match[2];
			}
		}
		$phpBinary = is_string($options["php"] ?? null) && $options["php"] !== "" ? $options["php"] : PHP_BINARY;
		$port = (int) ($options["port"] ?? "19199");
		$dataDir = $options["data"] ?? (sys_get_temp_dir() . "/todium-netcheck-data");

		return (new self($phpBinary, $port, $dataDir))->run();
	}

	public function __construct(
		private string $phpBinary,
		private int $port,
		private string $dataDir
	){}

	private function check(string $name, bool $passed, string $detail) : void{
		$this->results[] = [$name, $passed, $detail];
	}

	private function run() : int{
		$phpOptions = $this->rtcPhpOptions();
		$repoRoot = dirname(__DIR__, 2) . "/";

		//phase 1: a fresh install (permissive client identity, like the shipped default configuration)
		$permissive = new ServerProcess($this->phpBinary, $repoRoot, $this->dataDir . "/permissive", $this->dataDir . "/permissive/plugins", $this->port, $phpOptions);
		try{
			$permissive->awaitOutput('/NetherNet signaling running on 0\.0\.0\.0:' . $this->port . ' \(TCP\)/', 90.0, "the NetherNet interface to start");
			$permissive->awaitOutput('/Done \([0-9.]+s\)!/', 30.0, "server startup");
			$this->runPermissivePhase($permissive);
		}finally{
			$permissive->stop();
		}
		$log = TextFormat::clean($permissive->output());
		file_put_contents($this->dataDir . "/permissive/server.log", $log);
		$this->checkPermissiveLog($log);

		//phase 2: strict client identities (trusted issuer, audience and key from pocketmine.yml)
		$keys = $this->generateIdentityKeys();
		try{
			$this->writeStrictConfig($this->dataDir . "/strict", $keys);
			$strict = new ServerProcess($this->phpBinary, $repoRoot, $this->dataDir . "/strict", $this->dataDir . "/strict/plugins", $this->port, $phpOptions);
			try{
				$strict->awaitOutput('/NetherNet signaling running on 0\.0\.0\.0:' . $this->port . ' \(TCP\)/', 90.0, "the NetherNet interface to start");
				$strict->awaitOutput('/Done \([0-9.]+s\)!/', 30.0, "server startup");
				$this->runStrictPhase($strict, $keys);
			}catch(\Throwable $e){
				file_put_contents($this->dataDir . "/strict/server.log", TextFormat::clean($strict->output()));
				throw $e;
			}finally{
				$strict->stop();
			}
			$log = TextFormat::clean($strict->output());
			file_put_contents($this->dataDir . "/strict/server.log", $log);
			$this->check(
				"strict mode leaves no warning about identity verification",
				!str_contains($log, "NetherNet is not verifying client identities"),
				"no 'not verifying client identities' warning"
			);
			$this->check(
				"strict mode has no internal server errors",
				!str_contains($log, "/CRITICAL]"),
				"no /CRITICAL] line in the server log"
			);
			$this->check(
				"strict mode accepted exactly one client identity",
				preg_match_all('/Session opened/', $log) === 1,
				'exactly one Session opened line (the trusted client)'
			);
			$this->check(
				"strict mode stops cleanly",
				str_contains($log, "Stopping other threads"),
				"'Stopping other threads' in the server log"
			);
		}finally{
			$keys->cleanup();
		}

		$failed = 0;
		foreach($this->results as [$name, $passed, $detail]){
			if(!$passed){
				$failed++;
			}
			printf("%s  %s%s\n", $passed ? "PASS" : "FAIL", $name, $passed ? ($detail === "" ? "" : "  [$detail]") : "  [expected: $detail]");
		}
		printf("\n%d checks, %d failed.\n", count($this->results), $failed);

		return $failed === 0 ? 0 : 1;
	}

	private function runPermissivePhase(ServerProcess $server) : void{
		$client = dirname(__DIR__, 2) . "/tools/todium-netcheck/nethernet-client.php";

		$server->sendCommand("todium");
		$server->idle(1.0);
		$this->check(
			"todium command reports the NetherNet transport",
			str_contains($server->output(), "Transports: nethernet (NetherNet serves Minecraft 1.26.60 and newer)"),
			"'Transports: nethernet (...)' from /todium"
		);

		$metadata = $this->client($client, ["metadata", "127.0.0.1", (string) $this->port]);
		if(preg_match('/^METADATA (.+)$/m', $metadata, $match) !== 1){
			throw new CheckFailure("the NetherNet client did not report the server list profile: " . $metadata);
		}
		$data = json_decode($match[1], true, 16, JSON_THROW_ON_ERROR);
		if(!is_array($data)){
			throw new CheckFailure("the server list profile is not a JSON object: " . $match[1]);
		}
		$this->check(
			"server list profile answers on GET /v1/join",
			($data["protocol"] ?? 0) === 2259 && ($data["version"] ?? "") === "1.26.70" && is_string($data["name"] ?? null) && is_string($data["level"] ?? null),
			"protocol 2259, version 1.26.70, name and level"
		);

		$connected = $this->client($client, ["connect", "127.0.0.1", (string) $this->port, "2259"]);
		$this->check(
			"client connects over WebRTC and both data channels",
			str_contains($connected, "CONNECTED "),
			"CONNECTED <fingerprint>"
		);
		$this->check(
			"client receives the server network settings",
			str_contains($connected, "NETWORK_SETTINGS algorithm=0 threshold=1"),
			"NETWORK_SETTINGS algorithm=0 threshold=1"
		);
	}

	private function runStrictPhase(ServerProcess $server, IdentityKeys $keys) : void{
		$client = dirname(__DIR__, 2) . "/tools/todium-netcheck/nethernet-client.php";

		//the refusal must be tested first: the trusted client's deliberate malformed packet makes the server ban
		//the probe address for five seconds (the same protection RakNetInterface applies to bad packets), and a
		//banned address cannot reach the signaling server for a new join until the ban expires
		$refused = $this->client($client, ["refused", "127.0.0.1", (string) $this->port, "2259"]);
		$this->check(
			"untrusted client identity is refused",
			str_contains($refused, "REFUSED status=403"),
			"REFUSED status=403"
		);

		$connected = $this->client($client, [
			"connect", "127.0.0.1", (string) $this->port, "2259",
			"--issuer=todium-check", "--audience=game",
			"--rsa-key=" . $keys->issuerPrivate, "--ec-key=" . $keys->clientPrivate
		]);
		$this->check(
			"trusted client identity connects",
			str_contains($connected, "NETWORK_SETTINGS"),
			"CONNECTED and NETWORK_SETTINGS with the trusted key"
		);
	}

	private function checkPermissiveLog(string $log) : void{
		$this->check(
			"NetherNet sessions open and close in the server log",
			preg_match('/Session opened/', $log) === 1 && preg_match('/Session closed: Bad packet: Error processing LoginPacket: /', $log) === 1,
			"Session opened + Session closed: Bad packet: Error processing LoginPacket: ..."
		);
		$this->check(
			"log names the packet that failed to decode (warning level)",
			preg_match('/\[Server thread\/WARNING\]: \[NetworkSession: 127\.0\.0\.1 \d+\] Failed to decode LoginPacket \(ID 1\) \(1 bytes\): /', $log) === 1,
			"Failed to decode LoginPacket (ID 1) (1 bytes): ..."
		);
		$this->check(
			"RakNet stays down when only NetherNet is configured",
			!str_contains($log, "Minecraft network interface running on"),
			"no 'Minecraft network interface running on' (the RakLib line)"
		);
		$this->check(
			"no internal server errors",
			!str_contains($log, "/CRITICAL]"),
			"no /CRITICAL] line in the server log"
		);
		$this->check(
			"identity verification warning is present in permissive mode",
			str_contains($log, "NetherNet is not verifying client identities"),
			"the verify-clients warning"
		);
		$this->check(
			"server stopped cleanly",
			str_contains($log, "Stopping other threads"),
			"'Stopping other threads' in the server log"
		);
	}

	/**
	 * @param list<string> $arguments
	 */
	private function client(string $script, array $arguments) : string{
		$descriptors = [
			0 => ["pipe", "r"],
			1 => ["pipe", "w"],
			2 => ["pipe", "w"]
		];
		$command = escapeshellarg($this->phpBinary);
		foreach($this->rtcPhpOptions() as $option){
			$command .= " -d " . escapeshellarg($option);
		}
		$command .= " " . escapeshellarg($script);
		foreach($arguments as $argument){
			$command .= " " . escapeshellarg($argument);
		}

		$process = proc_open($command, $descriptors, $pipes);
		if(!is_resource($process)){
			throw new CheckFailure("could not start the NetherNet client: $command");
		}
		foreach($pipes as $pipe){
			stream_set_blocking($pipe, false);
		}

		//proc_get_status() reports an exit correctly only in the first call after it happened
		$deadline = hrtime(true) + 30_000_000_000;
		$running = true;
		$stdout = "";
		while($running && hrtime(true) < $deadline){
			$read = [$pipes[1], $pipes[2]];
			$write = null;
			$except = null;
			if(stream_select($read, $write, $except, 0, 50_000) > 0){
				foreach($read as $pipe){
					$stdout .= (string) stream_get_contents($pipe);
				}
			}
			$running = proc_get_status($process)["running"];
		}
		if($running){
			proc_terminate($process, 9);
		}
		foreach($pipes as $pipe){
			fclose($pipe);
		}
		$exit = proc_close($process);

		$lines = array_values(array_filter(explode("\n", trim($stdout), 1000), static fn(string $line) : bool => $line !== ""));
		if($exit !== 0){
			$last = $lines[count($lines) - 1] ?? "(no output)";
			throw new CheckFailure("the NetherNet client failed: $last");
		}

		//the whole output: the checks look for the steps the client went through, not just its last line
		return trim($stdout);
	}

	/**
	 * Options that load the rtc extension without relying on an ini file, since the PHP binary of the check and
	 * the binary running the server can have different configurations.
	 *
	 * @return list<string>
	 */
	private function rtcPhpOptions() : array{
		//the extension is named plainly, the absolute directory is what makes it load from any working directory
		return ["extension_dir=" . $this->rtcExtensionDirectory(), "extension=rtc.so"];
	}

	private function rtcExtensionDirectory() : string{
		static $directory = null;
		if($directory === null){
			//PHP_EXTENSION_DIR is the build machine's path for the PHP binary distributions, so rtc.so is looked
			//up next to the binary instead, in the layouts PocketMine PHP binaries use
			$php = (string) realpath($this->phpBinary);
			$candidates = [];
			foreach([dirname($php, 2), dirname($php, 3), dirname(PHP_EXTENSION_DIR)] as $base){
				foreach((array) glob($base . "/lib/php/extensions/*/rtc.so") as $match){
					$candidates[] = dirname((string) $match);
				}
			}
			$directory = $candidates[0] ?? null;
			if($directory === null){
				throw new CheckFailure("could not find rtc.so near " . $this->phpBinary . "; pass the -d options of your rtc-capable PHP via extraPhpOptions");
			}
		}

		return $directory;
	}

	private function generateIdentityKeys() : IdentityKeys{
		//libcrypto in the PHP binaries looks for its openssl.cnf in the build directory, so a minimal one is provided
		$configFile = tempnam(sys_get_temp_dir(), "todium-check");
		file_put_contents($configFile, "[req]\ndistinguished_name = todium\n[todium]\n");
		try{
			$issuer = openssl_pkey_new(["private_key_type" => OPENSSL_KEYTYPE_RSA, "private_key_bits" => 2048, "config" => $configFile]);
			$client = openssl_pkey_new(["private_key_type" => OPENSSL_KEYTYPE_EC, "curve_name" => "secp384r1", "config" => $configFile]);
			$issuerPrivate = $clientPrivate = "";
			if($issuer === false || $client === false ||
				!openssl_pkey_export($issuer, $issuerPrivate, null, ["config" => $configFile]) ||
				!openssl_pkey_export($client, $clientPrivate, null, ["config" => $configFile])){
				throw new CheckFailure("key generation failed: " . (string) openssl_error_string());
			}
		}finally{
			@unlink($configFile);
		}

		$issuerKey = openssl_pkey_get_private($issuerPrivate);
		$issuerDetails = $issuerKey === false ? false : openssl_pkey_get_details($issuerKey);
		if($issuerDetails === false){
			throw new CheckFailure("could not read the generated issuer key");
		}

		$keys = new IdentityKeys();
		$keys->issuerPrivate = $this->writeTempFile($issuerPrivate);
		$keys->issuerPublic = $this->writeTempFile($issuerDetails["key"]);
		$keys->clientPrivate = $this->writeTempFile($clientPrivate);

		return $keys;
	}

	private function writeTempFile(string $contents) : string{
		$file = tempnam(sys_get_temp_dir(), "todium-check");
		if($file === false || file_put_contents($file, $contents) === false){
			throw new CheckFailure("could not write the test keys");
		}

		return $file;
	}

	private function writeStrictConfig(string $dataDir, IdentityKeys $keys) : void{
		if(!is_dir($dataDir)){
			mkdir($dataDir, 0777, true);
		}
		$yml = file_get_contents(dirname(__DIR__, 2) . "/resources/pocketmine.yml");
		if(!is_string($yml)){
			throw new CheckFailure("could not read resources/pocketmine.yml");
		}
		$yml = str_replace("  enable-dev-builds: false", "  enable-dev-builds: true", $yml);
		$yml = str_replace("      verify-clients: false", "      verify-clients: true", $yml);
		$yml = str_replace("      trusted-issuer: \"\"", "      trusted-issuer: todium-check", $yml);
		$yml = str_replace("      trusted-audience: \"\"", "      trusted-audience: game", $yml);
		$yml = str_replace("      trusted-keys: []", "      trusted-keys: [\"{$keys->issuerPublic}\"]", $yml);
		file_put_contents($dataDir . "/pocketmine.yml", $yml);
	}
}

final class IdentityKeys{
	public string $issuerPrivate = "";
	public string $issuerPublic = "";
	public string $clientPrivate = "";

	public function cleanup() : void{
		foreach([$this->issuerPrivate, $this->issuerPublic, $this->clientPrivate] as $file){
			if($file !== ""){
				@unlink($file);
			}
		}
	}
}

exit(NetherNetCheck::main($argv));
