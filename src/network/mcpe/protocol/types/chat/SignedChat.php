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

namespace pocketmine\network\mcpe\protocol\types\chat;

use function strlen;

/** Mojang Managed Chat signed payload (Bedrock 1.26.70). */
final class SignedChat{
	public function __construct(
		private string $keyId,
		private string $senderId,
		private string $messageId,
		private string $scanText,
		private string $redactedText,
		private string $authorName,
		private string $signature
	){
		foreach([$keyId, $senderId, $messageId, $scanText, $redactedText, $authorName, $signature] as $value){
			if(strlen($value) > 512){
				throw new \InvalidArgumentException("Signed chat field exceeds its maximum encoded length");
			}
		}
		if(strlen($keyId) > 128 || strlen($senderId) > 64 || strlen($messageId) > 64 || strlen($authorName) > 192 || strlen($signature) > 256){
			throw new \InvalidArgumentException("Signed chat field exceeds its schema limit");
		}
	}
	public function getKeyId() : string{ return $this->keyId; }
	public function getSenderId() : string{ return $this->senderId; }
	public function getMessageId() : string{ return $this->messageId; }
	public function getScanText() : string{ return $this->scanText; }
	public function getRedactedText() : string{ return $this->redactedText; }
	public function getAuthorName() : string{ return $this->authorName; }
	public function getSignature() : string{ return $this->signature; }
}
