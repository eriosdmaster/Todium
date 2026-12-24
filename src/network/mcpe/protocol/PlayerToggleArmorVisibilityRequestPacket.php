<?php

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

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
		$result = new self;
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
			: false;
	}
}
