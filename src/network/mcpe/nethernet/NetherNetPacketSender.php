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

use pocketmine\network\mcpe\PacketSender;

/**
 * Todium addition: sends the payloads of a NetworkSession over its NetherNet connection. The payload is what goes
 * inside a RakNet frame after the 0xfe byte - the compression byte followed by the batch - which is exactly what
 * NetworkSession hands over, so nothing has to be translated here.
 */
class NetherNetPacketSender implements PacketSender{

	private bool $closed = false;

	public function __construct(
		private int $connectionId,
		private NetherNetInterface $handler
	){}

	public function send(string $payload, bool $immediate, ?int $receiptId) : void{
		if(!$this->closed){
			$this->handler->putPacket($this->connectionId, $payload, $immediate);
		}
	}

	public function close(string $reason = "unknown reason") : void{
		if(!$this->closed){
			$this->closed = true;
			$this->handler->closeSession($this->connectionId, $reason);
		}
	}
}
