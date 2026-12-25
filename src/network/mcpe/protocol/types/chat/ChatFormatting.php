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

/** Server-side decorations for Mojang Managed Chat. */
final class ChatFormatting{
	public function __construct(
		private string $namePrefix,
		private string $namePostfix,
		private string $messagePrefix,
		private string $messagePostfix
	){
		foreach([$namePrefix, $namePostfix, $messagePrefix, $messagePostfix] as $value){
			if(strlen($value) > 64){
				throw new \InvalidArgumentException("Chat formatting field exceeds 64 bytes");
			}
		}
	}
	public function getNamePrefix() : string{ return $this->namePrefix; }
	public function getNamePostfix() : string{ return $this->namePostfix; }
	public function getMessagePrefix() : string{ return $this->messagePrefix; }
	public function getMessagePostfix() : string{ return $this->messagePostfix; }
}
