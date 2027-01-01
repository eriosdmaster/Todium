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

namespace pocketmine\network\mcpe\nethernet;

use amber\nethernet\backend\ExtRtcPeer;
use amber\nethernet\Channel;
use amber\nethernet\Connection;
use amber\nethernet\identity\ClientIdentityVerifier;
use amber\nethernet\identity\ClientServerIdentityHandler;
use amber\nethernet\identity\IdentityHandler;
use amber\nethernet\identity\ServerIdentity;
use amber\nethernet\signaling\HttpServer;
use amber\nethernet\signaling\HttpSignaling;
use amber\nethernet\signaling\ServerMetadata;
use amber\nethernet\SignalingPeerConnection;
use amber\nethernet\signaling\TlsConfig;
use amber\nethernet\Transport;
use amber\nethernet\TransportConfig;
use amber\nethernet\TransportException;
use amber\nethernet\TransportListener;
use pocketmine\lang\KnownTranslationFactory;
use pocketmine\network\mcpe\compression\ZlibCompressor;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\EntityEventBroadcaster;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\PacketBroadcaster;
use pocketmine\network\mcpe\protocol\PacketPool;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\network\AdvancedNetworkInterface;
use pocketmine\network\Network;
use pocketmine\network\NetworkInterfaceStartException;
use pocketmine\network\PacketHandlingException;
use pocketmine\player\GameMode;
use pocketmine\Server;
use pocketmine\utils\AssumptionFailedError;
use pocketmine\utils\TextFormat;
use function array_filter;
use function count;
use function file_get_contents;
use function file_put_contents;
use function is_file;
use function max;
use function microtime;
use function preg_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function sys_get_temp_dir;
use function tempnam;
use function trim;

/**
 * Todium addition: the NetherNet transport Minecraft: Bedrock Edition clients use since 1.26.60, replacing RakNet.
 *
 * Clients first talk HTTP(S) to the built-in signaling server (GET /v1/join for the server list, POST
 * /v1/join/{networkId} with an SDP offer), then connect over WebRTC (ICE, DTLS, SCTP data channels) on UDP. Each
 * data channel message carries exactly what travels inside a RakNet frame after the 0xfe byte, so NetworkSession
 * needs no translation on this path - only the Minecraft encryption handshake is skipped, because DTLS already
 * encrypts the connection.
 *
 * The heavy lifting (signaling, identity, framing, connection lifecycle) is done by amber-pm/nethernet on top of
 * the rtc PHP extension (libdatachannel). This class wires that library into the server: one NetworkSession per
 * connection, ticked from the main thread like every other interface.
 *
 * @see NetherNetSettings for the pocketmine.yml section this reads
 */
final class NetherNetInterface implements AdvancedNetworkInterface, TransportListener{

	private Network $network;
	private TransportConfig $transportConfig;
	private IdentityHandler $identityHandler;
	private Transport $transport;
	private HttpSignaling $httpSignaling;
	private HttpServer $httpServer;
	private string $name = '';

	/** @var NetworkSession[] indexed by NetherNet connection ID */
	private array $sessions = [];
	/** @var array<int, Connection> NetherNet connection ID => connection */
	private array $connections = [];

	/** @var array<string, float> IP => expiry timestamp */
	private array $blockedAddresses = [];

	public function __construct(
		private Server $server,
		private PacketBroadcaster $packetBroadcaster,
		private EntityEventBroadcaster $entityEventBroadcaster,
		private TypeConverter $typeConverter,
		private NetherNetSettings $settings
	){
		try{
			ExtRtcPeer::assertAvailable();
		}catch(TransportException $e){
			throw new NetworkInterfaceStartException(
				"NetherNet needs the rtc PHP extension (ext-rtc, github.com/Amber-PM/ext-rtc) in the PHP binary: " . $e->getMessage(),
				0,
				$e
			);
		}

		$this->transportConfig = new TransportConfig(maxConnections: max($server->getMaxPlayers() + 16, 128));
		$this->identityHandler = $this->createIdentityHandler();
	}

	public function start() : void{
		$port = $this->settings->signalingPort !== 0 ? $this->settings->signalingPort : $this->server->getPort();
		$bind = 'tcp://' . $this->settings->bindAddress . ':' . $port;
		try{
		$this->httpSignaling = new HttpSignaling($this->transportConfig, $this->serverMetadata(...), $this);

			$transportConfig = $this->transportConfig;
			$settings = $this->settings;
			$iceBindAddress = $this->iceBindAddress();
			$this->transport = new Transport(
				$this->transportConfig,
				$this->identityHandler,
				$this->httpSignaling,
				static fn() : ExtRtcPeer => new ExtRtcPeer(
					$transportConfig,
					$settings->icePortBegin,
					$settings->icePortEnd,
					$iceBindAddress,
					$settings->udpMux,
					$settings->advertiseAddresses,
					$settings->stunServer
				)
			);
		$this->httpSignaling->bind($this->transport);

			$tls = $this->settings->tlsCertificateFile !== null ?
				new TlsConfig(
					$this->settings->tlsCertificateFile,
					$this->settings->tlsKeyFile ?? throw new AssumptionFailedError("NetherNetSettings validates the TLS key pair"),
					$this->settings->tlsRequired
				) :
				null;
			$this->httpServer = new HttpServer(
				$this->transportConfig,
				$this->httpSignaling,
				$bind,
				admit: function(string $ip) : bool{
					return !isset($this->blockedAddresses[$ip]) || $this->blockedAddresses[$ip] < microtime(true);
				},
				trustedProxies: $this->settings->reverseProxyEnabled ? $this->settings->trustedProxies : [],
				tls: $tls
			);
		}catch(\RuntimeException $e){
			throw new NetworkInterfaceStartException("NetherNet could not start on $bind: " . $e->getMessage(), 0, $e);
		}

		$gameTraffic = $this->settings->udpMux ?
			"a single UDP port ({$this->settings->icePortBegin}, udp-mux)" :
			($this->settings->icePortBegin === 0 ? "UDP ports chosen by the system" : "UDP ports {$this->settings->icePortBegin}-{$this->settings->icePortEnd}");
		$this->server->getLogger()->info("NetherNet signaling running on " . $this->httpServer->getAddress() . " (TCP), WebRTC game traffic on $gameTraffic");
		if(!$this->settings->verifyClients){
			$this->server->getLogger()->warning("NetherNet is not verifying client identities (transport.nethernet.identity.verify-clients); player authentication stays at the Xbox Live login layer. Verification needs the token issuer's keys, which Mojang does not publish; configure it only with keys you control.");
		}
	}

	private function iceBindAddress() : ?string{
		//binding the ICE sockets to a specific address only makes sense when the listener is not a wildcard
		$bind = $this->settings->bindAddress;
		return $bind === '0.0.0.0' || $bind === '::' ? null : $bind;
	}

	private function createIdentityHandler() : IdentityHandler{
		$domain = $this->settings->identityDomain;
		if($domain === ''){
			//the operator domain names the identity assertion; when unset, a label from the server name serves
			$domain = strtolower((string) preg_replace('/[^a-z0-9-]+/i', '-', TextFormat::clean($this->server->getMotd())));
			$domain = trim((string) preg_replace('/-+/', '-', $domain), '-');
			if($domain === '' || strlen($domain) > 63){
				$domain = 'server';
			}
		}

		$serverIdentity = new ServerIdentity($this->loadOrCreateIdentityKey(), $domain);

		if($this->settings->verifyClients){
			$keys = [];
			foreach($this->settings->trustedKeyFiles as $file){
				$public = openssl_pkey_get_public((string) file_get_contents($file));
				if($public === false){
					throw new NetworkInterfaceStartException("transport.nethernet.identity.trusted-keys contains a public key OpenSSL rejected: $file");
				}
				$keys[] = $public;
			}
			$verifier = new ClientIdentityVerifier(
				static fn(?string $kid) : array => $keys, //the kid selects between registered keys, it never changes the set
				$this->settings->trustedIssuer ?? throw new AssumptionFailedError("NetherNetSettings validates the issuer"),
				$this->settings->trustedAudience ?? throw new AssumptionFailedError("NetherNetSettings validates the audience")
			);

			return new ClientServerIdentityHandler($verifier, $serverIdentity, $this->transportConfig);
		}

		return new PermissiveClientIdentityHandler($this->transportConfig, $serverIdentity);
	}

	private function loadOrCreateIdentityKey() : string{
		$keyFile = $this->settings->keyFile;
		$pem = is_file($keyFile) ? (string) file_get_contents($keyFile) : '';
		if($pem !== '' && str_starts_with($pem, '-----BEGIN ')){
			return $pem;
		}
		if(is_file($keyFile)){
			$this->server->getLogger()->warning("The NetherNet identity key $keyFile is not a readable private key; generating a new one. Returning players will be asked to trust the server again.");
		}

		//libcrypto in the PHP binaries looks for its openssl.cnf in the build directory, which does not exist on
		//this machine, so a minimal one is provided explicitly
		$configFile = tempnam(sys_get_temp_dir(), 'todium-openssl');
		if($configFile === false){
			throw new NetworkInterfaceStartException("Could not create a temporary file for the NetherNet identity key generation");
		}
		try{
			if(file_put_contents($configFile, "[req]\ndistinguished_name = todium\n[todium]\n") === false){
				throw new NetworkInterfaceStartException("Could not write the OpenSSL config for the NetherNet identity key generation");
			}
			$key = openssl_pkey_new([
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name' => 'secp384r1',
				'config' => $configFile
			]);
			$exported = '';
			if($key === false || !openssl_pkey_export($key, $exported, null, ['config' => $configFile])){
				throw new NetworkInterfaceStartException("Could not generate a NetherNet identity key: " . (string) openssl_error_string());
			}
		}finally{
			@unlink($configFile);
		}
		file_put_contents($keyFile, $exported);
		$this->server->getLogger()->info("Generated a new NetherNet identity key at $keyFile. Back it up: players who joined over plain HTTP have pinned it.");

		return $exported;
	}

	private function serverMetadata() : ServerMetadata{
		$world = $this->server->getWorldManager()->getDefaultWorld();

		//the server list profile only knows survival, creative and adventure; spectator is reported as adventure
		$gameType = match($this->server->getGamemode()){
			GameMode::CREATIVE => 1,
			GameMode::ADVENTURE, GameMode::SPECTATOR => 2,
			GameMode::SURVIVAL => 0
		};

		return new ServerMetadata(
			name: $this->name,
			protocol: ProtocolInfo::CURRENT_PROTOCOL,
			version: ProtocolInfo::MINECRAFT_VERSION_NETWORK,
			level: $world?->getDisplayName() ?? 'world',
			players: count($this->server->getOnlinePlayers()),
			maxPlayers: $this->server->getMaxPlayers(),
			gameType: $gameType
		);
	}

	public function setNetwork(Network $network) : void{
		$this->network = $network;
	}

	public function tick() : void{
		//answers produced while polling the peers are written to their waiting HTTP exchanges in the same tick
		$this->transport->poll();
		$this->httpServer->poll(0);

		if($this->blockedAddresses !== []){
			$now = microtime(true);
			$this->blockedAddresses = array_filter(
				$this->blockedAddresses,
				fn(float $expiry) : bool => $expiry >= $now
			);
		}
	}

	public function setName(string $name) : void{
		$this->name = $name;
	}

	public function shutdown() : void{
		try{
			$this->httpServer->stop();
		}finally{
			$this->transport->stop();
		}
	}

	public function blockAddress(string $address, int $timeout = 300) : void{
		$this->blockedAddresses[$address] = microtime(true) + $timeout;
		foreach($this->connections as $id => $connection){
			if($connection instanceof SignalingPeerConnection && $connection->getSignalingPeerAddress()?->ip === $address){
				$this->closeSession($id, "blocked");
			}
		}
	}

	public function unblockAddress(string $address) : void{
		unset($this->blockedAddresses[$address]);
	}

	public function sendRawPacket(string $address, int $port, string $payload) : void{
		//NetherNet traffic is WebRTC; there is no raw datagram surface to bypass sessions with
	}

	public function addRawPacketFilter(string $regex) : void{
		//no raw packets exist on this interface, so there is nothing to filter
	}

	public function onAnswer(int $id, string $answerSdp) : void{
		//HttpSignaling already delivered the answer to its waiting HTTP exchange
	}

	public function onOpen(Connection $connection) : void{
		$address = $connection instanceof SignalingPeerConnection ? $connection->getSignalingPeerAddress() : null;
		$this->connections[$connection->getId()] = $connection;

		$session = new NetworkSession(
			$this->server,
			$this->network->getSessionManager(),
			PacketPool::getInstance(),
			new NetherNetPacketSender($connection->getId(), $this),
			$this->packetBroadcaster,
			$this->entityEventBroadcaster,
			ZlibCompressor::getInstance(),
			$this->typeConverter,
			$address !== null ? $address->ip : '0.0.0.0',
			$address !== null ? $address->port : 0
		);
		$session->setEncryptionHandshakeEnabled(false); //DTLS already encrypts; the client never answers the handshake on this transport

		$this->sessions[$connection->getId()] = $session;
	}

	public function onPayload(Connection $connection, string $payload, Channel $channel) : void{
		$session = $this->sessions[$connection->getId()] ?? null;
		if($session === null){
			return; //closing or closed; HttpSignaling already cancelled the exchange
		}
		try{
			$session->handleEncoded($payload);
		}catch(PacketHandlingException $e){
			$session->disconnectWithError(
				reason: "Bad packet: " . $e->getMessage(),
				disconnectScreenMessage: KnownTranslationFactory::pocketmine_disconnect_error_badPacket()
			);
			$this->server->getLogger()->debug("NetherNet packet error: " . $e->getMessage());
			if($connection instanceof SignalingPeerConnection && ($address = $connection->getSignalingPeerAddress()) !== null){
				$this->network->blockAddress($address->ip, 5);
			}
		}
	}

	public function onClose(int $id, string $code, string $reason) : void{
		$session = $this->sessions[$id] ?? null;
		if($session === null){
			//the connection ended before a session opened: a rejected identity, a failed negotiation or a client
			//that gave up waiting; the player never reached the server, but the operator wants to know why
			$this->server->getLogger()->debug("NetherNet connection $id closed before opening ($code: $reason)");
			return;
		}
		unset($this->sessions[$id], $this->connections[$id]);
		$session->onClientDisconnect(KnownTranslationFactory::pocketmine_disconnect_clientDisconnect());
	}

	/**
	 * Internal, called by NetherNetPacketSender.
	 */
	public function putPacket(int $connectionId, string $payload, bool $immediate) : void{
		$connection = $this->connections[$connectionId] ?? null;
		if($connection !== null){
			$connection->send($payload, Channel::RELIABLE, $immediate);
		}
	}

	/**
	 * Internal, called by NetherNetPacketSender.
	 */
	public function closeSession(int $connectionId, string $reason) : void{
		unset($this->sessions[$connectionId], $this->connections[$connectionId]);
		$this->transport->close($connectionId, 'session closed: ' . $reason);
	}
}
