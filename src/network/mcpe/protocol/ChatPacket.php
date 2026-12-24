<?php

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\chat\ChatFormatting;
use pocketmine\network\mcpe\protocol\types\chat\SignedChat;

/**
 * Relays Mojang Managed Chat signed payloads without modifying signed fields.
 * Bedrock 1.26.70 protocol 2259.
 */
final class ChatPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::CHAT_PACKET;

	private SignedChat $signedChat;
	private ?string $roomId = null;
	private ?ChatFormatting $formatting = null;

	/** @generate-create-func */
	public static function create(SignedChat $signedChat, ?string $roomId = null, ?ChatFormatting $formatting = null) : self{
		if($roomId !== null && strlen($roomId) > 128){
			throw new \InvalidArgumentException("Chat room ID exceeds 128 bytes");
		}
		$result = new self;
		$result->signedChat = $signedChat;
		$result->roomId = $roomId;
		$result->formatting = $formatting;
		return $result;
	}

	public function getSignedChat() : SignedChat{ return $this->signedChat; }
	public function getRoomId() : ?string{ return $this->roomId; }
	public function getFormatting() : ?ChatFormatting{ return $this->formatting; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->signedChat = self::readSignedChat($in);
		$this->roomId = CommonTypes::readOptional($in, CommonTypes::getString(...));
		$this->formatting = CommonTypes::readOptional($in, self::readChatFormatting(...));
		if($this->roomId !== null && strlen($this->roomId) > 128){
			throw new PacketDecodeException("Chat room ID exceeds 128 bytes");
		}
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		self::writeSignedChat($out, $this->signedChat);
		CommonTypes::writeOptional($out, $this->roomId, CommonTypes::putString(...));
		CommonTypes::writeOptional($out, $this->formatting, self::writeChatFormatting(...));
	}

	private static function readSignedChat(ByteBufferReader $in) : SignedChat{
		return new SignedChat(
			CommonTypes::getString($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in)
		);
	}

	private static function writeSignedChat(ByteBufferWriter $out, SignedChat $chat) : void{
		CommonTypes::putString($out, $chat->getKeyId());
		CommonTypes::putString($out, $chat->getSenderId());
		CommonTypes::putString($out, $chat->getMessageId());
		CommonTypes::putString($out, $chat->getScanText());
		CommonTypes::putString($out, $chat->getRedactedText());
		CommonTypes::putString($out, $chat->getAuthorName());
		CommonTypes::putString($out, $chat->getSignature());
	}

	private static function readChatFormatting(ByteBufferReader $in) : ChatFormatting{
		return new ChatFormatting(
			CommonTypes::getString($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in),
			CommonTypes::getString($in)
		);
	}

	private static function writeChatFormatting(ByteBufferWriter $out, ChatFormatting $formatting) : void{
		CommonTypes::putString($out, $formatting->getNamePrefix());
		CommonTypes::putString($out, $formatting->getNamePostfix());
		CommonTypes::putString($out, $formatting->getMessagePrefix());
		CommonTypes::putString($out, $formatting->getMessagePostfix());
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return method_exists($handler, "handleChat")
			? $handler->handleChat($this)
			: true;
	}
}
