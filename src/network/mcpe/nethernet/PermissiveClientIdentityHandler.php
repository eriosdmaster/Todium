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

use amber\nethernet\identity\IdentityHandler;
use amber\nethernet\identity\PeerIdentity;
use amber\nethernet\identity\SdpIdentity;
use amber\nethernet\identity\ServerIdentity;
use amber\nethernet\TransportConfig;
use amber\nethernet\TransportException;

/**
 * Todium addition: the default identity policy of the NetherNet transport.
 *
 * The Minecraft protocol makes client identity assertions a server policy choice (the onboarding guide allows open
 * servers to accept offers without one). The transport still requires a structurally valid assertion, so this
 * handler checks the assertion's shape (envelope, canonical fingerprints, detached JWS format) but does not verify
 * the token signature or pin its issuer to a trusted key. Every player gets in; the player identity from the token
 * is not authenticated here, so Xbox Live authentication at the login layer remains the thing that actually
 * identifies players.
 *
 * Set transport.nethernet.identity.verify-clients to true to instead require GameServerTokens signed by trusted
 * keys. That is only possible with keys you control or were given: Mojang's guide makes verification a server
 * policy choice, and the auth service's signing keys are not published, so most community servers stay here and
 * rely on the Xbox Live login.
 */
final class PermissiveClientIdentityHandler implements IdentityHandler{

	public function __construct(
		private readonly TransportConfig $config,
		private readonly ServerIdentity $server
	){}

	public function verifyClient(string $token, string $canonicalFingerprints, string $detachedJws, \Closure $complete) : \Closure{
		try{
			$identity = SdpIdentity::fromAssertion($token, $canonicalFingerprints, $detachedJws, $this->config);
			$claims = self::tokenClaims($identity->token ?? ''); //best effort, see the method note
			$subject = $claims !== null && is_string($claims['sub'] ?? null) && $claims['sub'] !== '' ? $claims['sub'] : 'unverified';
			$complete(new PeerIdentity($subject, '', $claims ?? []), null);
		}catch(TransportException $e){
			$complete(null, $e);
		}

		return static function() : void{};
	}

	public function signServer(string $canonicalFingerprints, int $now) : string{
		return $this->server->signServer($canonicalFingerprints, $now);
	}

	/**
	 * Reads the claims of a JWT without checking its signature. In permissive mode the token only decides the
	 * display subject of the connection; nothing security-relevant comes from it.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function tokenClaims(string $token) : ?array{
		try{
			$parts = explode('.', $token, 4); //header, payload and signature; a fourth part means garbage
			if(count($parts) !== 3){
				return null;
			}
			$decoded = json_decode(self::base64UrlDecode($parts[1]), true, 16, JSON_THROW_ON_ERROR);
			if(!is_array($decoded)){
				return null;
			}
		}catch(\JsonException){
			return null;
		}
		if($decoded === []){
			return null;
		}
		//json_decode turns numeric object keys into integers; PHPStan's foreach safety rules want known key
		//types, so the names come from a list and every claim ends up under its string name
		$claims = [];
		foreach(array_keys($decoded) as $name){
			$claims[(string) $name] = $decoded[$name];
		}
		return $claims;
	}

	private static function base64UrlDecode(string $encoded) : string{
		$remainder = strlen($encoded) % 4;
		if($remainder !== 0){
			$encoded .= str_repeat('=', 4 - $remainder);
		}
		return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
	}
}
