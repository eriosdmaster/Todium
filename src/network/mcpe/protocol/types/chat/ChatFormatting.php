<?php

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol\types\chat;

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
