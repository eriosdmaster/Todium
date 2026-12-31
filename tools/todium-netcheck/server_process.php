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
 * Shared pieces of the Todium network check tools: the server process wrapper and the shared failure type.
 */

namespace Todium\NetCheck;

use pocketmine\network\mcpe\protocol\Packet;
use pocketmine\network\mcpe\protocol\PacketPool;
use pocketmine\network\mcpe\protocol\serializer\PacketBatch;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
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
use raklib\RakLib;
use raklib\utils\InternetAddress;
use function array_map;
use function array_slice;
use function bin2hex;
use function chr;
use function escapeshellarg;
use function explode;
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
use function ord;
use function preg_match;
use function preg_replace;
use function proc_close;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function range;
use function socket_bind;
use function socket_create;
use function socket_last_error;
use function socket_recvfrom;
use function socket_sendto;
use function socket_set_option;
use function socket_strerror;
use function sprintf;
use function str_contains;
use function stream_get_contents;
use function stream_select;
use function stream_set_blocking;
use function strlen;
use function substr;
use function usleep;
use const AF_INET;
use const PHP_INT_MAX;
use const SOCK_DGRAM;
use const SOL_SOCKET;
use const SOL_UDP;
use const SO_RCVTIMEO;

final class CheckFailure extends \RuntimeException{}

/**
 * Minimal RakNet client built on RakLib's own packet classes. It speaks just enough of the protocol to reach the
 * point where a Bedrock client sends its first game packet.
 */
final class RakNetClient{

	/**
	 * RakNet protocol version spoken by Minecraft Bedrock clients, the same value the server passes to RakLib
	 * (RakLibInterface::MCPE_RAKNET_PROTOCOL_VERSION). RakLib's own DEFAULT_PROTOCOL_VERSION (6) is refused.
	 */
	private const RAKNET_PROTOCOL_VERSION = 11;

	private static int $nextClientId = 1000;

	private \Socket $socket;
	private int $sequenceNumber = 0;
	private int $clientId;

	public function __construct(
		private string $serverIp,
		private int $serverPort,
		string $sourceIp,
		private int $mtu = 1400
	){
		$socket = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
		if($socket === false){
			throw new CheckFailure("socket_create() failed: " . socket_strerror(socket_last_error()));
		}
		$this->socket = $socket;
		$this->clientId = self::$nextClientId++;
		if(!@socket_bind($socket, $sourceIp, 0)){
			throw new CheckFailure("Could not bind the probe to $sourceIp: " . socket_strerror(socket_last_error($socket)));
		}
		socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ["sec" => 0, "usec" => 100_000]);
	}

	private function sendRaw(string $datagram) : void{
		if(@socket_sendto($this->socket, $datagram, strlen($datagram), 0, $this->serverIp, $this->serverPort) === false){
			throw new CheckFailure("socket_sendto() failed: " . socket_strerror(socket_last_error($this->socket)));
		}
	}

	private function encode(\raklib\protocol\Packet $packet) : string{
		$serializer = new PacketSerializer();
		$packet->encode($serializer);
		return $serializer->getBuffer();
	}

	/**
	 * Waits for a datagram whose first byte is $id and decodes it with RakLib's packet class built by $create.
	 *
	 * @template T of \raklib\protocol\Packet
	 * @param \Closure() : T $create
	 * @return T
	 */
	private function awaitOfflineReply(int $id, \Closure $create, float $timeoutSeconds) : \raklib\protocol\Packet{
		$deadline = hrtime(true) + (int) ($timeoutSeconds * 1e9);
		while(hrtime(true) < $deadline){
			$datagram = $this->receiveDatagram();
			if($datagram !== null && ord($datagram[0]) === $id){
				$packet = $create();
				$packet->decode(new PacketSerializer($datagram));
				return $packet;
			}
		}
		throw new CheckFailure(sprintf("No reply 0x%02x from the server within %.1f s", $id, $timeoutSeconds));
	}

	private function receiveDatagram() : ?string{
		$buffer = "";
		$from = "";
		$port = 0;
		$received = @socket_recvfrom($this->socket, $buffer, 65535, 0, $from, $port);
		if($received === false || $received === 0){
			return null;
		}
		return $buffer;
	}

	/**
	 * Completes the RakNet handshake: OpenConnectionRequest1/2, ConnectionRequest and NewIncomingConnection.
	 * After this call the server has created its network session for this client.
	 */
	public function connect() : void{
		$request = new OpenConnectionRequest1();
		$request->protocol = self::RAKNET_PROTOCOL_VERSION;
		$request->mtuSize = $this->mtu;
		$this->sendRaw($this->encode($request));
		$this->awaitOfflineReply(0x06, static fn() : OpenConnectionReply1 => new OpenConnectionReply1(), 5.0);

		$request = new OpenConnectionRequest2();
		$request->serverAddress = new InternetAddress($this->serverIp, $this->serverPort, 4);
		$request->mtuSize = $this->mtu;
		$request->clientID = $this->clientId;
		$this->sendRaw($this->encode($request));
		$this->awaitOfflineReply(0x08, static fn() : OpenConnectionReply2 => new OpenConnectionReply2(), 5.0);

		$connectionRequest = new ConnectionRequest();
		$connectionRequest->clientID = $this->clientId;
		$connectionRequest->sendPingTime = $this->rakNetTime();
		$connectionRequest->useSecurity = false;
		$this->sendFrame($this->encode($connectionRequest));

		$deadline = hrtime(true) + 5_000_000_000;
		$accepted = false;
		while(!$accepted && hrtime(true) < $deadline){
			foreach($this->receiveFrames() as $frame){
				if($frame !== "" && ord($frame[0]) === MessageIdentifiers::ID_CONNECTION_REQUEST_ACCEPTED){
					$accepted = true;
				}
			}
		}
		if(!$accepted){
			throw new CheckFailure("No ConnectionRequestAccepted from the server within 5.0 s");
		}

		$serverAddress = new InternetAddress($this->serverIp, $this->serverPort, 4);
		$incoming = new NewIncomingConnection();
		$incoming->address = $serverAddress;
		$incoming->systemAddresses = array_map(static fn(int $i) : InternetAddress => $serverAddress, range(1, RakLib::$SYSTEM_ADDRESS_COUNT));
		$incoming->sendPingTime = $this->rakNetTime();
		$incoming->sendPongTime = $this->rakNetTime();
		$this->sendFrame($this->encode($incoming));
	}

	private function rakNetTime() : int{
		return intdiv(hrtime(true), 1_000_000);
	}

	/**
	 * Sends one RakNet frame inside a datagram. Unreliable frames need no sequence bookkeeping and the server
	 * accepts them at any stage of the connection.
	 */
	private function sendFrame(string $payload) : void{
		$frame = new EncapsulatedPacket();
		$frame->reliability = PacketReliability::UNRELIABLE;
		$frame->buffer = $payload;
		$datagram = new Datagram();
		$datagram->seqNumber = $this->sequenceNumber++ & 0xffffff;
		$datagram->packets = [$frame];
		$this->sendRaw($this->encode($datagram));
	}

	/**
	 * @return string[] payloads of every frame in every datagram received within the timeout (ACKs and NAKs skipped)
	 */
	private function receiveFrames(float $timeoutSeconds = 0.0) : array{
		$frames = [];
		$single = hrtime(true) + (int) ($timeoutSeconds * 1e9);
		do{
			$datagram = $this->receiveDatagram();
			if($datagram === null){
				break;
			}
			$header = ord($datagram[0]);
			if(($header & 0x80) === 0 || ($header & (Datagram::BITFLAG_ACK | Datagram::BITFLAG_NAK)) !== 0){
				continue; //not a frame set
			}
			$decoded = new Datagram();
			try{
				$decoded->decode(new PacketSerializer($datagram));
			}catch(\Throwable){
				continue;
			}
			foreach($decoded->packets as $frame){
				$frames[] = $frame->buffer;
			}
		}while(hrtime(true) < $single);
		return $frames;
	}

	/**
	 * Sends game packets (already encoded, header included) to the server in a single batch.
	 *
	 * @param list<string> $packets
	 */
	public function sendGamePackets(array $packets, bool $compressionEnabled) : void{
		$writer = new ByteBufferWriter();
		PacketBatch::encodeRaw($writer, $packets);
		//game packets travel in frames marked 0xfe; once the server has sent its network settings every batch is
		//prefixed with the compression algorithm byte, 255 meaning "not compressed"
		$this->sendFrame("\xfe" . ($compressionEnabled ? chr(CompressionAlgorithm::NONE) : "") . $writer->getData());
	}

	/**
	 * Waits for the first game packets the server sends and decodes them with the real packet classes.
	 *
	 * @return Packet[]
	 */
	public function awaitGamePackets(float $timeoutSeconds) : array{
		$deadline = hrtime(true) + (int) ($timeoutSeconds * 1e9);
		while(hrtime(true) < $deadline){
			foreach($this->receiveFrames(0.2) as $frame){
				if($frame === "" || $frame[0] !== "\xfe"){
					continue;
				}
				//every reply this check waits for is sent before the network settings, so no compression byte precedes the batch
				return self::decodeBatch(substr($frame, 1));
			}
		}
		throw new CheckFailure(sprintf("No game packets from the server within %.1f s", $timeoutSeconds));
	}

	/**
	 * @return Packet[]
	 */
	private static function decodeBatch(string $batch) : array{
		$packets = [];
		foreach(PacketBatch::decodeRaw(new ByteBufferReader($batch)) as $buffer){
			$packet = PacketPool::getInstance()->getPacket($buffer);
			if($packet === null){
				throw new CheckFailure("The server sent a packet this build does not know (first byte 0x" . bin2hex($buffer[0]) . ")");
			}
			$packet->decode(new ByteBufferReader($buffer));
			$packets[] = $packet;
		}
		return $packets;
	}
}

final class ServerProcess{

	/** @var resource */
	private $process;
	/** @var resource */
	private $stdin;
	/** @var resource */
	private $stdout;
	/** @var resource */
	private $stderr;
	private string $output = "";

	/**
	 * @param list<string> $extraPhpOptions extra "-d" options for the PHP binary (e.g. to load extensions)
	 * @param array<string, string> $environment extra environment variables for the server process
	 */
	public function __construct(
		string $phpBinary,
		string $repoRoot,
		string $dataDir,
		string $pluginsDir,
		int $port,
		array $extraPhpOptions = [],
		array $environment = []
	){
		$this->prepareData($repoRoot, $dataDir, $pluginsDir, $port);
		$options = "-d memory_limit=2G";
		foreach($extraPhpOptions as $option){
			$options .= " -d " . escapeshellarg($option);
		}
		$command = sprintf(
			'%s %s %s --no-wizard --no-log-file --data=%s --plugins=%s',
			escapeshellarg($phpBinary),
			$options,
			escapeshellarg($repoRoot . "/src/PocketMine.php"),
			escapeshellarg($dataDir),
			escapeshellarg($pluginsDir)
		);
		$pipes = [];
		//an empty environment array would REPLACE the whole environment (no PATH, no TMP...), so the extra
		//variables are merged on top of the current one
		$environment = $environment + getenv();
		$process = proc_open($command, [
			0 => ["pipe", "r"],
			1 => ["pipe", "w"],
			2 => ["pipe", "w"]
		], $pipes, $repoRoot, $environment);
		if(!is_resource($process)){
			throw new CheckFailure("Could not start the server with: $command");
		}
		[$stdin, $stdout, $stderr] = $pipes;
		if(!is_resource($stdin) || !is_resource($stdout) || !is_resource($stderr)){
			throw new CheckFailure("Could not connect to the input and output of the server process");
		}
		$this->process = $process;
		$this->stdin = $stdin;
		$this->stdout = $stdout;
		$this->stderr = $stderr;
		stream_set_blocking($this->stdout, false);
		stream_set_blocking($this->stderr, false);
	}

	private function prepareData(string $repoRoot, string $dataDir, string $pluginsDir, int $port) : void{
		foreach([$dataDir, $pluginsDir] as $dir){
			if(!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)){
				throw new CheckFailure("Could not create directory $dir");
			}
		}
		$yml = $dataDir . "/pocketmine.yml";
		if(!file_exists($yml)){
			$template = file_get_contents($repoRoot . "/resources/pocketmine.yml");
			if(!is_string($template) || !str_contains($template, "enable-dev-builds: false")){
				throw new CheckFailure("resources/pocketmine.yml does not contain the expected enable-dev-builds setting");
			}
			file_put_contents($yml, str_replace("  enable-dev-builds: false", "  enable-dev-builds: true", $template));
		}
		$properties = $dataDir . "/server.properties";
		$contents = file_exists($properties) ? (string) file_get_contents($properties) : "motd=Todium network check\n";
		if(preg_match('/^server-port=\d+$/m', $contents) === 1){
			$contents = (string) preg_replace('/^server-port=\d+$/m', "server-port=$port", $contents);
		}else{
			$contents .= "server-port=$port\n";
		}
		if(preg_match('/^server-portv6=\d+$/m', $contents) === 1){
			$contents = (string) preg_replace('/^server-portv6=\d+$/m', "server-portv6=" . ($port + 1), $contents);
		}else{
			$contents .= "server-portv6=" . ($port + 1) . "\n";
		}
		file_put_contents($properties, $contents);
	}

	/**
	 * Reads new output until $pattern matches, or the timeout expires.
	 */
	public function awaitOutput(string $pattern, float $timeoutSeconds, string $description) : string{
		$deadline = hrtime(true) + (int) ($timeoutSeconds * 1e9);
		do{
			$this->drain();
			if(preg_match($pattern, $this->output, $match) === 1){
				return $match[0];
			}
			$status = proc_get_status($this->process);
			if(!$status["running"]){
				throw new CheckFailure("The server exited before $description. Last output:\n" . $this->tail());
			}
			usleep(50_000);
		}while(hrtime(true) < $deadline);
		throw new CheckFailure("Timed out after {$timeoutSeconds}s waiting for $description. Last output:\n" . $this->tail());
	}

	public function idle(float $seconds) : void{
		$deadline = hrtime(true) + (int) ($seconds * 1e9);
		do{
			$this->drain();
			usleep(50_000);
		}while(hrtime(true) < $deadline);
	}

	private function drain() : void{
		$read = [$this->stdout, $this->stderr];
		$write = null;
		$except = null;
		if(@stream_select($read, $write, $except, 0, 100_000) > 0){
			foreach($read as $pipe){
				$chunk = stream_get_contents($pipe);
				if(is_string($chunk)){
					$this->output .= $chunk;
				}
			}
		}
	}

	public function sendCommand(string $command) : void{
		if(proc_get_status($this->process)["running"]){
			fwrite($this->stdin, $command . "\n");
		}
	}

	public function output() : string{
		return $this->output;
	}

	private function tail(int $lines = 15) : string{
		$all = explode("\n", TextFormat::clean($this->output), limit: PHP_INT_MAX);
		$lines = array_slice($all, -$lines);
		return implode("\n", $lines);
	}

	public function stop() : void{
		$this->sendCommand("stop");
		if($this->awaitExit(30.0)){
			$this->close();
			return;
		}
		//the server did not stop when asked (for example after an internal error): end the process
		proc_terminate($this->process);
		if(!$this->awaitExit(5.0)){
			proc_terminate($this->process, 9);
			$this->awaitExit(5.0);
		}
		$this->close();
	}

	/**
	 * Waits for the server process to exit. proc_get_status() reports an exit correctly only in the first call made
	 * after it happened, so the loop stops at that first answer.
	 */
	private function awaitExit(float $timeoutSeconds) : bool{
		$deadline = hrtime(true) + (int) ($timeoutSeconds * 1e9);
		while(hrtime(true) < $deadline){
			$this->drain();
			if(!proc_get_status($this->process)["running"]){
				return true;
			}
			usleep(50_000);
		}
		return false;
	}

	private function close() : void{
		foreach([$this->stdin, $this->stdout, $this->stderr] as $pipe){
			fclose($pipe);
		}
		proc_close($this->process);
	}
}

