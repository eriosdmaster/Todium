<?php

/*
 * This file is part of BedrockProtocol.
 * Copyright (C) 2014-2022 PocketMine Team <https://github.com/pmmp/BedrockProtocol>
 *
 * BedrockProtocol is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol;

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\EditorPackType;
use pocketmine\network\mcpe\protocol\types\Experiments;
use pocketmine\network\mcpe\protocol\types\resourcepacks\ResourcePackStackEntry;
use function count;

class ResourcePackStackPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::RESOURCE_PACK_STACK_PACKET;

	/** @var ResourcePackStackEntry[] */
	public array $resourcePackStack = [];
	public bool $mustAccept = false;
	public string $baseGameVersion = ProtocolInfo::MINECRAFT_VERSION_NETWORK;
	public Experiments $experiments;
	/** @phpstan-var EditorPackType::* */
	public int $editorPackTypes = EditorPackType::NONE;

	/**
	 * @generate-create-func
	 * @param ResourcePackStackEntry[] $resourcePackStack
	 * @phpstan-param EditorPackType::* $editorPackTypes
	 */
	public static function create(array $resourcePackStack, bool $mustAccept, string $baseGameVersion, Experiments $experiments, int $editorPackTypes = EditorPackType::NONE) : self{
		$result = new self;
		$result->resourcePackStack = $resourcePackStack;
		$result->mustAccept = $mustAccept;
		$result->baseGameVersion = $baseGameVersion;
		$result->experiments = $experiments;
		$result->editorPackTypes = $editorPackTypes;
		return $result;
	}

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->mustAccept = CommonTypes::getBool($in);

		$resourcePackCount = VarInt::readUnsignedInt($in);
		if($resourcePackCount > $in->getUnreadLength()){
			throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " stack entries, got $resourcePackCount");
		}
		$this->resourcePackStack = [];
		for($i = 0; $i < $resourcePackCount; ++$i){
			$this->resourcePackStack[] = ResourcePackStackEntry::read($in);
		}

		$this->baseGameVersion = CommonTypes::getString($in);
		$this->experiments = Experiments::read($in);
		$editorPackTypes = Byte::readUnsigned($in);
		if($editorPackTypes !== EditorPackType::NONE && $editorPackTypes !== EditorPackType::CORE && $editorPackTypes !== EditorPackType::ANNOTATION){
			throw new PacketDecodeException("Unknown editor pack type $editorPackTypes");
		}
		$this->editorPackTypes = $editorPackTypes;
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putBool($out, $this->mustAccept);

		VarInt::writeUnsignedInt($out, count($this->resourcePackStack));
		foreach($this->resourcePackStack as $entry){
			$entry->write($out);
		}

		CommonTypes::putString($out, $this->baseGameVersion);
		$this->experiments->write($out);
		Byte::writeUnsigned($out, $this->editorPackTypes);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleResourcePackStack($this);
	}
}
