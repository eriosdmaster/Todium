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

use pocketmine\network\NetworkInterfaceStartException;
use pocketmine\YmlServerProperties as Yml;
use function array_map;
use function count;
use function file_exists;
use function is_array;
use function is_int;
use function is_string;
use function preg_match;
use function trim;

/**
 * Todium addition: everything NetherNetInterface reads from pocketmine.yml, resolved once at startup.
 *
 * The keys live in the transport.nethernet section and mirror the shape other Bedrock server software uses, so
 * configurations look familiar: signaling (TCP HTTP(S), optional TLS and reverse-proxy support), the UDP port range
 * for WebRTC game traffic, and the identity settings (server key, optional client token verification).
 *
 * @see NetherNetInterface
 */
final class NetherNetSettings{

	/**
	 * Everything NetherNetInterface reads from pocketmine.yml, resolved once at startup.
	 */
	private function __construct(
		public readonly string $bindAddress,
		public readonly int $signalingPort,
		public readonly ?string $tlsCertificateFile,
		public readonly ?string $tlsKeyFile,
		public readonly bool $tlsRequired,
		public readonly bool $reverseProxyEnabled,
		public readonly string $reverseProxyHeader,
		/** @var list<string> */
		public readonly array $trustedProxies,
		public readonly int $icePortBegin,
		public readonly int $icePortEnd,
		public readonly bool $udpMux,
		/** @var list<string> */
		public readonly array $advertiseAddresses,
		public readonly ?string $stunServer,
		public readonly string $keyFile,
		public readonly string $identityDomain,
		public readonly bool $verifyClients,
		public readonly ?string $trustedIssuer,
		public readonly ?string $trustedAudience,
		/** @var list<string> */
		public readonly array $trustedKeyFiles
	){}

	/**
	 * @param mixed[] $section
	 * @param \Closure(string): string $pathResolver turns a relative path into one relative to the server data folder
	 *
	 * @throws NetworkInterfaceStartException when a setting is not usable
	 */
	public static function fromConfigArray(array $section, \Closure $pathResolver) : self{
		$fail = static fn(string $message) : never => throw new NetworkInterfaceStartException($message);

		$bindAddress = self::string($section, 'bind-address', '0.0.0.0');
		if(filter_var($bindAddress, FILTER_VALIDATE_IP) === false){
			$fail("transport.nethernet.bind-address must be a numeric IPv4 or IPv6 address, got \"$bindAddress\"");
		}

		$signalingPort = self::int($section, 'signaling-port', 0);
		if($signalingPort < 0 || $signalingPort > 65535){
			$fail("transport.nethernet.signaling-port must be between 0 and 65535, got $signalingPort");
		}

		$tls = self::section($section, 'tls');
		$tlsCertificate = self::string($tls, 'certificate', '');
		$tlsKey = self::string($tls, 'private-key', '');
		$tlsRequired = self::bool($tls, 'required', false);
		if(($tlsCertificate === '') !== ($tlsKey === '')){
			$fail("transport.nethernet.tls needs both certificate and private-key, or neither");
		}
		$tlsCertificateFile = $tlsCertificate === '' ? null : $pathResolver($tlsCertificate);
		$tlsKeyFile = $tlsKey === '' ? null : $pathResolver($tlsKey);
		foreach([$tlsCertificateFile, $tlsKeyFile] as $file){
			if($file !== null && !file_exists($file)){
				$fail("transport.nethernet.tls points to a file that does not exist: $file");
			}
		}

		$reverseProxy = self::section($section, 'reverse-proxy');
		$reverseProxyEnabled = self::bool($reverseProxy, 'enabled', false);
		$reverseProxyHeader = self::string($reverseProxy, 'header', 'X-Forwarded-For');
		if($reverseProxyHeader === '' || preg_match('/^[!#$%&\'*+.^_|~0-9A-Za-z-]+$/D', $reverseProxyHeader) !== 1){
			$fail("transport.nethernet.reverse-proxy.header must be a valid HTTP header name, got \"$reverseProxyHeader\"");
		}
		$trustedProxies = self::stringList($reverseProxy, 'trusted-ips');
		if($reverseProxyEnabled && $trustedProxies === []){
			$fail("transport.nethernet.reverse-proxy.trusted-ips must list the proxy addresses when the reverse proxy is enabled");
		}

		$portRange = self::intList($section, 'port-range');
		if(count($portRange) === 0){
			$portRange = [0, 0];
		}
		if(count($portRange) !== 2 || $portRange[0] < 0 || $portRange[1] < $portRange[0] || $portRange[1] > 65535){
			$fail("transport.nethernet.port-range must be a [first, last] pair of ports between 0 and 65535");
		}
		$udpMux = self::bool($section, 'udp-mux', false);
		if($udpMux && ($portRange[0] === 0 || $portRange[1] !== $portRange[0])){
			$fail("transport.nethernet.udp-mux requires a port-range with a single port (the same UDP port shared by everyone)");
		}
		$advertiseAddresses = self::stringList($section, 'advertise-addresses');
		foreach($advertiseAddresses as $entry){
			if(preg_match('~^(?:\d{1,3}(?:\.\d{1,3}){3}|\[[0-9a-fA-F:.]+\])(?::\d{1,5}(?::\d{1,5})?)?$~D', $entry) !== 1){
				$fail("transport.nethernet.advertise-addresses entries must look like \"ip\", \"ip:port\" or \"ip:public-port:local-port\", got \"$entry\"");
			}
		}

		$stunServer = self::string($section, 'stun-server', '');
		if($stunServer !== '' && preg_match('~^[a-zA-Z0-9.-]+:\d{1,5}$~D', $stunServer) !== 1){
			$fail("transport.nethernet.stun-server must look like \"host:port\", got \"$stunServer\"");
		}

		$identity = self::section($section, 'identity');
		$keyFile = $pathResolver(self::string($identity, 'key-file', 'nethernet.key'));
		$identityDomain = self::string($identity, 'domain', '');
		if($identityDomain !== '' && (strlen($identityDomain) > 253 ||
			preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/D', $identityDomain) !== 1)){
			$fail("transport.nethernet.identity.domain must be an ASCII DNS name, got \"$identityDomain\"");
		}

		$verifyClients = self::bool($identity, 'verify-clients', false);
		$trustedIssuer = self::string($identity, 'trusted-issuer', '');
		$trustedAudience = self::string($identity, 'trusted-audience', '');
		$trustedKeyFiles = self::stringList($identity, 'trusted-keys');
		if($verifyClients){
			if($trustedIssuer === '' || $trustedAudience === ''){
				$fail("transport.nethernet.identity.trusted-issuer and trusted-audience are required when verify-clients is on");
			}
			if($trustedKeyFiles === []){
				$fail("transport.nethernet.identity.trusted-keys must list at least one public key file when verify-clients is on");
			}
		}
		$trustedKeyFiles = array_map($pathResolver(...), $trustedKeyFiles);
		foreach($trustedKeyFiles as $file){
			if(!file_exists($file)){
				$fail("transport.nethernet.identity.trusted-keys points to a file that does not exist: $file");
			}
		}

		return new self(
			$bindAddress,
			$signalingPort,
			$tlsCertificateFile,
			$tlsKeyFile,
			$tlsRequired,
			$reverseProxyEnabled,
			$reverseProxyHeader,
			$trustedProxies,
			$portRange[0],
			$portRange[1],
			$udpMux,
			$advertiseAddresses,
			$stunServer === '' ? null : $stunServer,
			$keyFile,
			$identityDomain,
			$verifyClients,
			$verifyClients ? $trustedIssuer : null,
			$verifyClients ? $trustedAudience : null,
			$trustedKeyFiles
		);
	}

	/**
	 * @param mixed[] $section
	 * @return mixed[]
	 */
	private static function section(array $section, string $key) : array{
		$value = $section[$key] ?? [];
		return is_array($value) ? $value : [];
	}

	/**
	 * @param mixed[] $section
	 */
	private static function string(array $section, string $key, string $default) : string{
		$value = $section[$key] ?? $default;
		return is_string($value) ? trim($value) : $default;
	}

	/**
	 * @param mixed[] $section
	 */
	private static function int(array $section, string $key, int $default) : int{
		$value = $section[$key] ?? $default;
		return is_int($value) ? $value : $default;
	}

	/**
	 * @param mixed[] $section
	 */
	private static function bool(array $section, string $key, bool $default) : bool{
		$value = $section[$key] ?? $default;
		return is_bool($value) ? $value : $default;
	}

	/**
	 * @param mixed[] $section
	 * @return list<string>
	 */
	private static function stringList(array $section, string $key) : array{
		$value = $section[$key] ?? [];
		if(!is_array($value)){
			return [];
		}
		$entries = [];
		foreach($value as $entry){
			if(is_string($entry) && trim($entry) !== ''){
				$entries[] = trim($entry);
			}
		}
		return $entries;
	}

	/**
	 * @param mixed[] $section
	 * @return list<int>
	 */
	private static function intList(array $section, string $key) : array{
		$value = $section[$key] ?? [];
		if(!is_array($value)){
			return [];
		}
		$entries = [];
		foreach($value as $entry){
			if(is_int($entry)){
				$entries[] = $entry;
			}
		}
		return $entries;
	}
}
