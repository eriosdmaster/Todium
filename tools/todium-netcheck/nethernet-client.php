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
 * Todium network check: NetherNet client.
 *
 * Runs in its own process with a PHP binary that has the rtc extension, and plays the whole client half of a
 * NetherNet connection against the real server: it builds a WebRTC offer with the two data channels, signs a client
 * identity (RS256 GameServerToken-style token plus the detached ES384 JWS over the fingerprints), exchanges it over
 * the HTTP signaling endpoints, connects, and then speaks the first game packets with the real packet classes.
 *
 * Exit code 0 on success; anything else means the step named in the last output line failed.
 *
 * Usage:
 *   php nethernet-client.php metadata <host> <tcpPort>
 *   php nethernet-client.php connect <host> <tcpPort> <protocol> [--issuer=<iss>] [--audience=<aud>]
 *                                            [--rsa-key=<pem file>] [--ec-key=<pem file>]
 *   php nethernet-client.php refused <host> <tcpPort> <protocol>   (expects the identity to be rejected)
 *
 * Setting TODIUM_NETCHECK_DUMP=<dir> writes the SDP exchange (offer, answer, answer without identity) to that
 * directory for debugging.
 */

namespace Todium\NetCheck;

use amber\nethernet\backend\ExtRtcPeer;
use amber\nethernet\Channel;
use amber\nethernet\TransportConfig;
use pocketmine\network\mcpe\protocol\LoginPacket;
use pocketmine\network\mcpe\protocol\NetworkSettingsPacket;
use pocketmine\network\mcpe\protocol\Packet;
use pocketmine\network\mcpe\protocol\PacketPool;
use pocketmine\network\mcpe\protocol\RequestNetworkSettingsPacket;
use pocketmine\network\mcpe\protocol\serializer\PacketBatch;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use function array_key_exists;
use function array_map;
use function base64_encode;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function fwrite;
use function getenv;
use function hrtime;
use function implode;
use function json_encode;
use function ord;
use function preg_match;
use function preg_match_all;
use function sleep;
use function str_pad;
use function str_starts_with;
use function strlen;
use function strtr;
use function substr;
use function time;
use function trim;
use function unlink;
use function usleep;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

require_once dirname(__DIR__, 2) . "/vendor/autoload.php";

final class NetherNetClient{

	private function __construct(
		private string $host,
		private int $port
	){}

	/**
	 * @param list<string> $argv
	 */
	public static function main(array $argv) : int{
		$mode = $argv[1] ?? "";
		$host = $argv[2] ?? "127.0.0.1";
		$port = (int) ($argv[3] ?? 0);
		if($mode === "" || $port === 0){
			self::fail("usage");
		}

		$client = new self($host, $port);
		try{
			return match($mode){
				"metadata" => $client->metadata(),
				"connect" => $client->connect(array_slice($argv, 4)),
				"refused" => $client->refused(array_slice($argv, 4)),
				default => self::fail("unknown mode $mode")
			};
		}catch(\Throwable $e){
			self::fail(get_class($e) . ": " . $e->getMessage());
		}
	}

	/** @return never */
	private static function fail(string $reason) : int{
		fwrite(STDERR, "FAIL: $reason\n");
		exit(1);
	}

	/**
	 * GET /v1/join: the server list profile a client fetches before connecting.
	 */
	private function metadata() : int{
		[$status, $body, $contentType] = $this->request("GET", "/v1/join");
		if($status !== 200 || !str_starts_with($contentType, "application/json")){
			self::fail("GET /v1/join returned $status ($contentType)");
		}
		$data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
		if(!is_array($data)){
			self::fail("the server list profile is not a JSON object");
		}
		foreach(["name", "protocol", "version", "level", "players", "maxPlayers", "gameType"] as $field){
			if(!array_key_exists($field, $data)){
				self::fail("metadata is missing the $field field");
			}
		}
		fwrite(STDOUT, "METADATA " . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
		return 0;
	}

	/**
	 * The full join up to the point where a real client would send its LoginPacket: HTTP signaling, WebRTC with
	 * both data channels, the RequestNetworkSettingsPacket exchange, and one malformed packet to exercise the
	 * server's diagnostics. Nothing after that is reachable without a real Xbox Live account.
	 */
	/**
	 * @param list<string> $argv
	 */
	private function connect(array $argv) : int{
		$protocol = (int) ($argv[0] ?? 0);
		if($protocol === 0){
			self::fail("usage");
		}
		$options = self::options($argv);
		$issuer = $options["issuer"] ?? "todium-check";
		$audience = $options["audience"] ?? "game";

		//the client half of the WebRTC connection: both data channels exist before the offer, so the local
		//description is the offer
		$config = new TransportConfig();
		$peer = new ExtRtcPeer($config);
		$peer->createChannel(Channel::RELIABLE);
		$peer->createChannel(Channel::UNRELIABLE);
		$deadline = hrtime(true) + 10_000_000_000;
		while(!$peer->isGatheringComplete()){
			if(hrtime(true) >= $deadline){
				self::fail("ICE gathering did not complete");
			}
			usleep(10_000);
		}
		$offer = $peer->getLocalDescription() ?? self::fail("no local description");

		$rsaKey = isset($options["rsa-key"]) ? (string) file_get_contents($options["rsa-key"]) : self::generateKey("RSA");
		$ecKey = isset($options["ec-key"]) ? (string) file_get_contents($options["ec-key"]) : self::generateKey("EC");
		$offer = self::withClientIdentity($offer, $rsaKey, $ecKey, $issuer, $audience);

		[$status, $answer, $contentType] = $this->request("POST", "/v1/join/todium-check", $offer, "application/sdp");
		if($status !== 200 || !str_starts_with($contentType, "application/sdp")){
			self::fail("POST /v1/join/todium-check returned $status ($contentType)");
		}

		if(getenv("TODIUM_NETCHECK_DUMP") !== false){
			file_put_contents(getenv("TODIUM_NETCHECK_DUMP") . "/answer.sdp", $answer);
			file_put_contents(getenv("TODIUM_NETCHECK_DUMP") . "/offer.sdp", $offer);
		}
		//the answer carries the server identity; clients strip it before setting the remote description
		$kept = [];
		foreach(explode("\n", $answer, 10000) as $line){
			if(!str_starts_with($line, "a=identity")){
				$kept[] = $line;
			}
		}
		$answer = implode("\n", $kept);
		if(getenv("TODIUM_NETCHECK_DUMP") !== false){
			file_put_contents(getenv("TODIUM_NETCHECK_DUMP") . "/answer-stripped.sdp", $answer);
		}
		$peer->setRemoteAnswer($answer);

		$deadline = hrtime(true) + 10_000_000_000;
		while(!($peer->getState() === "CONNECTED" && $peer->isChannelOpen(Channel::RELIABLE) && $peer->isChannelOpen(Channel::UNRELIABLE))){
			if(hrtime(true) >= $deadline){
				self::fail("WebRTC connection state is " . $peer->getState() . " (failure: " . ($peer->getFailureState() ?? "none") . ")");
			}
			usleep(10_000);
		}
		$fingerprint = $peer->getRemoteFingerprint() ?? self::fail("no remote fingerprint");
		fwrite(STDOUT, "CONNECTED $fingerprint\n");

		//the first game packet a client sends: RequestNetworkSettings with the protocol it speaks
		$this->sendGamePacket($peer, [self::encodePacket(RequestNetworkSettingsPacket::create($protocol))], false);
		$reply = $this->awaitGamePacket($peer, NetworkSettingsPacket::class);
		if($reply->getCompressionThreshold() !== NetworkSettingsPacket::COMPRESS_EVERYTHING){
			self::fail("unexpected compression threshold " . $reply->getCompressionThreshold());
		}
		fwrite(STDOUT, "NETWORK_SETTINGS algorithm=" . $reply->getCompressionAlgorithm() . " threshold=" . $reply->getCompressionThreshold() . "\n");

		//a packet reduced to its header: the server has to refuse it and name it in the log
		$this->sendGamePacket($peer, [self::encodePacketId(LoginPacket::NETWORK_ID)], true);
		sleep(1);

		$peer->close();
		return 0;
	}

	/**
	 * A join whose client identity the server must refuse: the token is signed with a key the server does not
	 * trust when transport.nethernet.identity.verify-clients is on.
	 */
	/**
	 * @param list<string> $argv
	 */
	private function refused(array $argv) : int{
		$protocol = (int) ($argv[0] ?? 0);
		if($protocol === 0){
			self::fail("usage");
		}

		$config = new TransportConfig();
		$peer = new ExtRtcPeer($config);
		$peer->createChannel(Channel::RELIABLE);
		$peer->createChannel(Channel::UNRELIABLE);
		$deadline = hrtime(true) + 10_000_000_000;
		while(!$peer->isGatheringComplete()){
			if(hrtime(true) >= $deadline){
				self::fail("ICE gathering did not complete");
			}
			usleep(10_000);
		}
		$offer = $peer->getLocalDescription() ?? self::fail("no local description");

		//a throwaway key signs the token, and no trusted key can validate it
		$rsaKey = self::generateKey("RSA");
		$ecKey = self::generateKey("EC");
		$offer = self::withClientIdentity($offer, $rsaKey, $ecKey, "someone-else", "another-game");

		[$status, $body, $contentType] = $this->request("POST", "/v1/join/todium-check", $offer, "application/sdp");
		if($status === 200){
			self::fail("the server accepted an untrusted identity");
		}
		fwrite(STDOUT, "REFUSED status=$status\n");
		$peer->close();
		return 0;
	}

	/**
	 * @param string[] $packets
	 */
	/**
	 * @param list<string> $packets
	 */
	private function sendGamePacket(ExtRtcPeer $peer, array $packets, bool $compressionEnabled) : void{
		//a data channel message carries what travels inside a RakNet frame after the 0xfe byte: the compression
		//byte followed by the batch, and no compression byte at all before the network settings
		$writer = new ByteBufferWriter();
		PacketBatch::encodeRaw($writer, $packets);
		$payload = ($compressionEnabled ? "\xff" : "") . $writer->getData();
		$this->sendFramed($peer, $payload);
	}

	private function sendFramed(ExtRtcPeer $peer, string $payload) : void{
		$capacity = $peer->getMessageCapacity(Channel::RELIABLE);
		$chunkSize = $capacity - 1;
		$count = strlen($payload) <= $chunkSize ? 1 : (intdiv(strlen($payload) - 1, $chunkSize) + 1);
		for($index = 0; $index < $count; ++$index){
			$frame = chr($count - $index - 1) . substr($payload, $index * $chunkSize, $chunkSize);
			if(!$peer->sendFrame(Channel::RELIABLE, $frame)){
				self::fail("send backpressure");
			}
		}
	}

	/**
	 * @template T of Packet
	 * @param class-string<T> $class
	 * @return T
	 */
	private function awaitGamePacket(ExtRtcPeer $peer, string $class) : Packet{
		$assembled = "";
		$remaining = null;
		$deadline = hrtime(true) + 10_000_000_000;
		while(hrtime(true) < $deadline){
			while(($frame = $peer->receiveFrame(Channel::RELIABLE)) !== null){
				$remaining = ord($frame[0]);
				$assembled .= substr($frame, 1);
				if($remaining === 0 && $assembled !== ""){
					$message = $assembled;
					$assembled = "";
					$names = [];
					foreach(PacketBatch::decodeRaw(new ByteBufferReader($message)) as $buffer){
						$packet = PacketPool::getInstance()->getPacket($buffer);
						if($packet === null){
							self::fail("the server sent an unknown packet");
						}
						$packet->decode(new ByteBufferReader($buffer));
						if($packet instanceof $class){
							return $packet;
						}
						$names[] = $packet->getName();
					}
					self::fail("the server replied with " . implode(", ", $names) . " instead of $class");
				}
			}
			usleep(10_000);
		}
		self::fail("no reply from the server");
	}

	private static function encodePacket(Packet $packet) : string{
		$writer = new ByteBufferWriter();
		$packet->encode($writer);
		return $writer->getData();
	}

	private static function encodePacketId(int $id) : string{
		$writer = new ByteBufferWriter();
		VarInt::writeUnsignedInt($writer, $id);
		return $writer->getData();
	}

	/**
	 * Signs the client identity the server checks: an envelope holding an RS256 token with the player claims and
	 * the client public key (cpk), plus the detached ES384 JWS over the canonical fingerprints of the offer.
	 */
	private static function withClientIdentity(string $offer, string $rsaKey, string $ecKey, string $issuer, string $audience) : string{
		$fingerprints = [];
		if(preg_match_all('/^a=fingerprint:(sha-256) ([0-9A-Fa-f]{2}(?::[0-9A-Fa-f]{2}){31})\r?$/m', $offer, $matches, PREG_SET_ORDER) === 0){
			self::fail("the offer has no fingerprint");
		}
		foreach($matches as $match){
			$fingerprints[] = ["algorithm" => $match[1], "digest" => $match[2]];
		}
		$canonical = json_encode(["fingerprint" => $fingerprints], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

		$privateKey = openssl_pkey_get_private($ecKey);
		$details = $privateKey === false ? false : openssl_pkey_get_details($privateKey);
		if($details === false || ($details["ec"]["x"] ?? null) === null || ($details["ec"]["y"] ?? null) === null){
			self::fail("unreadable EC key");
		}
		$jwk = [
			"kty" => "EC",
			"crv" => "P-384",
			"x" => self::base64Url(str_pad($details["ec"]["x"], 48, "\0", STR_PAD_LEFT)),
			"y" => self::base64Url(str_pad($details["ec"]["y"], 48, "\0", STR_PAD_LEFT))
		];

		$claims = [
			"iss" => $issuer,
			"aud" => $audience,
			"sub" => "player",
			"cpk" => $jwk,
			"iat" => time(),
			"exp" => time() + 60
		];
		$header = self::base64Url('{"alg":"RS256"}');
		$payload = self::base64Url(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
		$signing = $header . "." . $payload;
		if(!openssl_sign($signing, $signature, $rsaKey, OPENSSL_ALGO_SHA256)){
			self::fail("token signing failed");
		}
		$token = $signing . "." . self::base64Url($signature);

		$jwsHeader = self::base64Url('{"alg":"ES384"}');
		$jwsInput = $jwsHeader . "." . self::base64Url($canonical);
		if(!openssl_sign($jwsInput, $der, $ecKey, OPENSSL_ALGO_SHA384)){
			self::fail("fingerprint signing failed");
		}
		$jws = $jwsHeader . ".." . self::base64Url(self::derToRawP384($der));

		$assertion = json_encode(["token" => $token, "fingerprints" => $jws], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
		$envelope = json_encode(["idp" => ["domain" => "client.check", "protocol" => "default"], "assertion" => $assertion], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

		$end = strpos($offer, "\n");
		if($end === false){
			self::fail("the offer has no line ending");
		}
		return substr($offer, 0, $end + 1) . "a=identity:" . base64_encode($envelope) . "\r\n" . substr($offer, $end + 1);
	}

	/**
	 * DER ECDSA-Sig-Value to the raw r||s form the server verifier expects (48 bytes each for P-384).
	 */
	private static function derToRawP384(string $der) : string{
		if(strlen($der) < 8 || ord($der[0]) !== 0x30){
			self::fail("unexpected DER signature");
		}
		$offset = 2;
		if((ord($der[1]) & 0x80) !== 0){
			$offset = 2 + (ord($der[1]) & 0x7f);
		}
		$rLength = ord($der[$offset + 1]);
		if($rLength === 0){
			self::fail("unexpected DER signature");
		}
		$r = substr($der, $offset + 2, $rLength);
		$sOffset = $offset + 2 + $rLength;
		$sLength = ord($der[$sOffset + 1]);
		if($sLength === 0){
			self::fail("unexpected DER signature");
		}
		$s = substr($der, $sOffset + 2, $sLength);
		//leading sign bytes and left padding
		$r = ltrim($r, "\0");
		$s = ltrim($s, "\0");
		if(strlen($r) > 48 || strlen($s) > 48){
			self::fail("unexpected signature component size");
		}
		return str_pad($r, 48, "\0", STR_PAD_LEFT) . str_pad($s, 48, "\0", STR_PAD_LEFT);
	}

	private static function base64Url(string $bytes) : string{
		return rtrim(strtr(base64_encode($bytes), "+/", "-_"), "=");
	}

	private static function generateKey(string $type) : string{
		//libcrypto in the PHP binaries looks for its openssl.cnf in the build directory, so a minimal one is provided
		$configFile = tempnam(sys_get_temp_dir(), "todium-check");
		file_put_contents($configFile, "[req]\ndistinguished_name = todium\n[todium]\n");
		try{
			$options = [
				"private_key_type" => $type === "RSA" ? OPENSSL_KEYTYPE_RSA : OPENSSL_KEYTYPE_EC,
				"config" => $configFile
			];
			if($type === "RSA"){
				$options["private_key_bits"] = 2048;
			}else{
				$options["curve_name"] = "secp384r1";
			}
			$key = openssl_pkey_new($options);
			$exported = "";
			if($key === false || !openssl_pkey_export($key, $exported, null, ["config" => $configFile])){
				self::fail("key generation failed: " . (string) openssl_error_string());
			}
			return $exported;
		}finally{
			@unlink($configFile);
		}
	}

	/**
	 * @param string[] $argv arguments after the positional ones
	 * @return array<string, string|null>
	 */
	private static function options(array $argv) : array{
		$options = [];
		foreach($argv as $argument){
			if(preg_match('/^--([a-z-]+)=(.*)$/', $argument, $match) === 1){
				$options[$match[1]] = $match[2] !== "" ? $match[2] : null;
			}
		}
		return $options;
	}

	/**
	 * @return array{int, string, string}
	 */
	private function request(string $method, string $path, ?string $body = null, ?string $contentType = null) : array{
		$context = stream_context_create(["http" => [
			"method" => $method,
			"header" => ($contentType !== null ? "Content-Type: $contentType\r\n" : "") . "Connection: close\r\n",
			"content" => $body ?? "",
			"ignore_errors" => true,
			"timeout" => 20
		]]);
		$response = @file_get_contents("http://{$this->host}:{$this->port}{$path}", false, $context);
		if($response === false){
			self::fail("$method $path did not answer");
		}
		$status = 0;
		$type = "";
		foreach($http_response_header as $header){
			if(preg_match('~^HTTP/\S+\s+(\d+)~', $header, $match) === 1){
				$status = (int) $match[1];
			}elseif(preg_match('~^Content-Type:\s*(.+)$~i', $header, $match) === 1){
				$type = trim($match[1]);
			}
		}
		return [$status, $response, $type];
	}
}

exit(NetherNetClient::main($argv));
