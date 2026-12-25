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

namespace pocketmine\network\mcpe\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function method_exists;

/**
 * Requests that the server hide or show the local player's armour.
 *
 * Bedrock 1.26.70 protocol 2259.
 */
final class PlayerToggleArmorVisibilityRequestPacket extends DataPacket implements ServerboundPacket{
	public const NETWORK_ID = ProtocolInfo::PLAYER_TOGGLE_ARMOR_VISIBILITY_REQUEST_PACKET;

	private bool $hideArmor;

	/** @generate-create-func */
	public static function create(bool $hideArmor) : self{
		$result = new self();
		$result->hideArmor = $hideArmor;
		return $result;
	}

	public function isHideArmor() : bool{ return $this->hideArmor; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->hideArmor = CommonTypes::getBool($in);
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putBool($out, $this->hideArmor);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return method_exists($handler, "handlePlayerToggleArmorVisibilityRequest")
			? $handler->handlePlayerToggleArmorVisibilityRequest($this)
			: true;
	}
}
