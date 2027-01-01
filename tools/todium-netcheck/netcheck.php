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

/**
 * Todium network check.
 *
 * Boots the real server from this source tree and talks to it over UDP the way a Bedrock client starts a
 * connection: RakNet handshake, RequestNetworkSettingsPacket, and the first game packets. It then checks that
 * Todium's connection diagnostics show up in the server log and that the packets the server sends back decode
 * with the real packet classes (and, when Mojang's schemas are available, with the schemas too).
 *
 * No player logs in: the check stops where a real client would send its LoginPacket, because everything after
 * that needs the Xbox Live credentials of a real account.
 *
 * Usage (run with the PHP binary that has the pmmp extensions):
 *   php tools/todium-netcheck/netcheck.php [--php=/path/to/php] [--port=19199] [--data=/tmp/todium-netcheck-data]
 *                                          [--docs=/path/to/bedrock-protocol-docs/json]
 *
 * The exit code is 0 when every check passes and 1 otherwise. The complete server output is written to
 * <data>/netcheck-server.log.
 */

namespace Todium\NetCheck;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\LoginPacket;
use pocketmine\network\mcpe\protocol\NetworkSettingsPacket;
use pocketmine\network\mcpe\protocol\Packet;
use pocketmine\network\mcpe\protocol\PacketPool;
use pocketmine\network\mcpe\protocol\PlayStatusPacket;
use pocketmine\network\mcpe\protocol\RequestNetworkSettingsPacket;
use pocketmine\network\mcpe\protocol\serializer\PacketBatch;
use pocketmine\network\mcpe\protocol\types\CompressionAlgorithm;
use pocketmine\utils\TextFormat;
use raklib\protocol\ConnectionRequest;
use raklib\protocol\Datagram;
use raklib\protocol\EncapsulatedPacket;
use raklib\protocol\MessageIdentifiers;
use raklib\protocol\NewIncomingConnection;
use raklib\protocol\OpenConnectionReply1;
use raklib\protocol\OpenConnectionReply2;
use raklib\protocol\OpenConnectionRequest1;
use raklib\protocol\OpenConnectionRequest2;
use raklib\protocol\PacketReliability;
use raklib\protocol\PacketSerializer;
use raklib\utils\InternetAddress;
use raklib\RakLib;
use function array_map;
use function array_slice;
use const PHP_INT_MAX;
use function bin2hex;
use function chr;
use function escapeshellarg;
use function extension_loaded;
use function fclose;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function fwrite;
use function getenv;
use function hrtime;
use function implode;
use function intdiv;
use function is_dir;
use function is_resource;
use function is_string;
use function mkdir;
use function ord;
use function preg_match;
use function preg_replace;
use function printf;
use function proc_close;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function range;
use function realpath;
use function socket_create;
use function socket_last_error;
use function socket_recvfrom;
use function socket_sendto;
use function socket_set_option;
use function socket_strerror;
use function sprintf;
use function str_contains;
use function str_replace;
use function stream_get_contents;
use function stream_select;
use function stream_set_blocking;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function usleep;
use const AF_INET;
use const SO_RCVTIMEO;
use const SOL_SOCKET;
use const SOL_UDP;

require_once __DIR__ . "/../../vendor/autoload.php";
require_once __DIR__ . "/server_process.php";

if(!defined("pocketmine\\PATH")){
	//the server defines these itself when it boots; the probe only needs them to read bundled data
	define("pocketmine\\PATH", realpath(__DIR__ . "/../..") . "/");
}

final class NetCheck{

	/** @var array{string, bool, string}[] */
	private array $results = [];

	public function __construct(
		private string $phpBinary,
		private string $repoRoot,
		private string $dataDir,
		private int $port,
		private ?string $docs
	){}

	/**
	 * @param list<string> $argv
	 */
	public static function main(array $argv) : int{
		$options = getopt("", ["php::", "port::", "data::", "docs::"]);
		$phpBinary = is_string($options["php"] ?? null) ? $options["php"] : PHP_BINARY;
		$port = is_string($options["port"] ?? null) ? (int) $options["port"] : 19199;
		$dataDir = is_string($options["data"] ?? null) ? $options["data"] : sys_get_temp_dir() . "/todium-netcheck-data";
		$docs = is_string($options["docs"] ?? null) && $options["docs"] !== "" ? $options["docs"] : getenv("MOJANG_PROTOCOL_DOCS");
		$docs = is_string($docs) && $docs !== "" && is_dir($docs) ? $docs : null;

		try{
			return (new self($phpBinary, realpath(__DIR__ . "/../..") . "/", $dataDir, $port, $docs))->run();
		}catch(CheckFailure $e){
			echo "ABORTED: ", $e->getMessage(), "\n";
			return 1;
		}catch(\Throwable $e){
			echo "ABORTED: ", get_class($e), ": ", $e->getMessage(), "\n";
			return 1;
		}
	}

	private function check(string $name, bool $passed, string $detail) : void{
		$this->results[] = [$name, $passed, $detail];
	}

	private function run() : int{
		if(!extension_loaded("sockets")){
			throw new CheckFailure("This check needs the sockets extension in the PHP binary that runs it");
		}
		$serverIp = "127.0.0.1";
		//this check exercises the RakNet transport; NetherNet is the default now and is covered by
		//netcheck-nethernet.php, so the probe data folder pins the transport to RakNet alone
		if(!is_dir($this->dataDir)){
			mkdir($this->dataDir, 0777, true);
		}
		$yml = $this->dataDir . "/pocketmine.yml";
		if(!file_exists($yml)){
			$template = (string) file_get_contents($this->repoRoot . "resources/pocketmine.yml");
			$template = str_replace("  enable-dev-builds: false", "  enable-dev-builds: true", $template);
			$template = str_replace("  name: [nethernet]", "  name: [raknet]", $template);
			file_put_contents($yml, $template);
		}
		$server = new ServerProcess($this->phpBinary, $this->repoRoot, $this->dataDir, $this->dataDir . "/plugins", $this->port);
		try{
			$server->awaitOutput('/Minecraft network interface running on 0\.0\.0\.0:' . $this->port . '/', 90.0, "the network interface to start");
			$server->awaitOutput('/Done \([0-9.]+s\)!/', 30.0, "server startup");

			$codec = null;
			if($this->docs !== null){
				require_once $this->repoRoot . "packages/bedrock-protocol/tools/mojang_schema/SchemaCodec.php";
				$codec = new \pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec(
					new \pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaRepository($this->docs)
				);
			}

			//1. A client announcing the protocol of 1.26.30 (1001) is rejected, and the log names both protocols.
			$oldClient = new RakNetClient($serverIp, $this->port, "127.0.0.2");
			$oldClient->connect();
			$oldClient->sendGamePackets([self::encodePacket(RequestNetworkSettingsPacket::create(1001))], false);
			$reply = $oldClient->awaitGamePackets(5.0);
			$status = self::single($reply, PlayStatusPacket::class);
			$this->check(
				"outdated client gets LOGIN_FAILED_CLIENT",
				$status->status === PlayStatusPacket::LOGIN_FAILED_CLIENT,
				"PlayStatusPacket status " . $status->status
			);
			if($codec !== null){
				$this->check("PlayStatusPacket reply matches Mojang's schema", self::matchesSchema($codec, "PlayStatusPacket", $reply), "");
			}

			//2. A client announcing protocol 2259 receives the network settings of the server.
			$client = new RakNetClient($serverIp, $this->port, "127.0.0.3");
			$client->connect();
			$client->sendGamePackets([self::encodePacket(RequestNetworkSettingsPacket::create(2259))], false);
			$reply = $client->awaitGamePackets(5.0);
			$settings = self::single($reply, NetworkSettingsPacket::class);
			$this->check(
				"current client gets network settings",
				$settings->getCompressionThreshold() === NetworkSettingsPacket::COMPRESS_EVERYTHING
				&& $settings->getCompressionAlgorithm() === CompressionAlgorithm::ZLIB,
				sprintf("threshold %d, algorithm %d, sctp recovery profile %d", $settings->getCompressionThreshold(), $settings->getCompressionAlgorithm(), $settings->getSctpRecoveryProfile())
			);
			if($codec !== null){
				$this->check("NetworkSettingsPacket reply matches Mojang's schema", self::matchesSchema($codec, "NetworkSettingsPacket", $reply), "");
			}

			//3. A known packet with a truncated payload is rejected and the log names the packet.
			$client->sendGamePackets([self::encodePacketId(LoginPacket::NETWORK_ID)], true); //header only, no payload
			$server->idle(1.5);

			//4. A packet ID this build does not know is rejected and the log names the ID.
			$stranger = new RakNetClient($serverIp, $this->port, "127.0.0.4");
			$stranger->connect();
			$stranger->sendGamePackets([self::encodePacket(RequestNetworkSettingsPacket::create(2259))], false);
			$stranger->awaitGamePackets(5.0);
			$stranger->sendGamePackets([self::encodePacketId(400)], true); //no packet has this ID in this build
			$server->idle(1.5);

			//5. The todium command answers on the console.
			$server->sendCommand("todium");
			$server->awaitOutput('/---- Todium [0-9.+a-z]+ ----/', 10.0, "the todium command output");
		}catch(\Throwable $e){
			//keep the server output for diagnosis even when a step aborts
			$log = TextFormat::clean($server->output());
			file_put_contents($this->dataDir . "/netcheck-server.log", $log);
			throw $e;
		}finally{
			$server->stop();
		}

		$log = TextFormat::clean($server->output());
		file_put_contents($this->dataDir . "/netcheck-server.log", $log);

		$this->check(
			"log explains the incompatible protocol (warning level)",
			preg_match('/\[Server thread\/WARNING\]: \[NetworkSession: 127\.0\.0\.2 \d+\] Rejected connection with client protocol 1001; this server accepts protocol 2259 \(Minecraft Bedrock 1\.26\.70\)\. The client is older than the server/', $log) === 1,
			"[WARNING] [NetworkSession: 127.0.0.2 <port>] Rejected connection with client protocol 1001 ..."
		);
		$this->check(
			"log names the packet that failed to decode (warning level)",
			preg_match('/\[Server thread\/WARNING\]: \[NetworkSession: 127\.0\.0\.3 \d+\] Failed to decode LoginPacket \(ID 1\) \(1 bytes\): .*\| payload: 01$/m', $log) === 1,
			"[WARNING] [NetworkSession: 127.0.0.3 <port>] Failed to decode LoginPacket (ID 1) (1 bytes): ... | payload: 01"
		);
		$this->check(
			"client is disconnected after a malformed packet",
			preg_match('/\[NetworkSession: 127\.0\.0\.3 \d+\] Session closed: Bad packet: Error processing LoginPacket: /', $log) === 1,
			"Session closed: Bad packet: Error processing LoginPacket: ..."
		);
		$this->check(
			"log names the unknown packet ID",
			preg_match('/\[NetworkSession: 127\.0\.0\.4 \d+\] Session closed: Bad packet: Unknown packet received \(ID 400\)/', $log) === 1,
			"Session closed: Bad packet: Unknown packet received (ID 400)"
		);
		$this->check(
			"todium command reports the versions",
			str_contains($log, "Minecraft Bedrock: 1.26.70 (protocol 2259)") && str_contains($log, "pocketmine/bedrock-protocol: 59.0.0+bedrock-1.26.70") && str_contains($log, "pocketmine/bedrock-data: 6.7.0"),
			"Minecraft Bedrock: 1.26.70 (protocol 2259)"
		);
		$this->check("no internal server errors", !str_contains($log, "/CRITICAL]"), "no /CRITICAL] line in the server log");
		$this->check("server stopped cleanly", str_contains($log, "Stopping other threads"), "");

		$failed = 0;
		foreach($this->results as [$name, $passed, $detail]){
			if(!$passed){
				$failed++;
			}
			printf("%s  %s%s\n", $passed ? "PASS" : "FAIL", $name, $passed ? ($detail === "" ? "" : "  [$detail]") : "  [expected: $detail]");
		}
		printf("\n%d checks, %d failed. Server output: %s/netcheck-server.log\n", count($this->results), $failed, $this->dataDir);
		return $failed === 0 ? 0 : 1;
	}

	/**
	 * @template T of Packet
	 * @param Packet[] $packets
	 * @param class-string<T> $class
	 * @return T
	 */
	private static function single(array $packets, string $class) : Packet{
		foreach($packets as $packet){
			if($packet instanceof $class){
				return $packet;
			}
		}
		throw new CheckFailure("The server reply did not contain a $class, got " . implode(", ", array_map(static fn(Packet $p) : string => $p->getName(), $packets)));
	}

	/**
	 * Builds a packet that consists of its header alone: a valid packet ID with nothing after it.
	 */
	private static function encodePacketId(int $id) : string{
		$writer = new ByteBufferWriter();
		VarInt::writeUnsignedInt($writer, $id);
		return $writer->getData();
	}

	private static function encodePacket(Packet $packet) : string{
		$writer = new ByteBufferWriter();
		$packet->encode($writer);
		return $writer->getData();
	}

	/**
	 * @param Packet[] $packets
	 */
	private static function matchesSchema(\pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec $codec, string $schemaName, array $packets) : bool{
		foreach($packets as $packet){
			if($packet->getName() === $schemaName){
				$writer = new ByteBufferWriter();
				$packet->encode($writer);
				$bytes = $writer->getData();
				$reader = new ByteBufferReader($bytes);
				VarInt::readUnsignedInt($reader); //header
				$payload = substr($bytes, $reader->getOffset());
				$result = $codec->decodePacket($schemaName, $payload);
				return $result["consumed"] === strlen($payload);
			}
		}
		return false;
	}
}

exit(NetCheck::main($argv));
