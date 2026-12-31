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

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

/**
 * Unclear purpose, not used in vanilla Bedrock. Seems to be related to a new Minecraft "editor" edition or mode.
 */
class EditorNetworkPacket extends DataPacket implements ClientboundPacket, ServerboundPacket{
	public const NETWORK_ID = ProtocolInfo::EDITOR_NETWORK_PACKET;

	private bool $isRouteToManager;
	private string $rawVariantName;
	private string $rawVariantData;

	/**
	 * @generate-create-func
	 */
	public static function create(bool $isRouteToManager, string $rawVariantName, string $rawVariantData) : self{
		$result = new self;
		$result->isRouteToManager = $isRouteToManager;
		$result->rawVariantName = $rawVariantName;
		$result->rawVariantData = $rawVariantData;
		return $result;
	}

	public function isRouteToManager() : bool{ return $this->isRouteToManager; }

	/** Name of the editor message variant (e.g. "UUID" specific to the editor's data-driven UI). */
	public function getRawVariantName() : string{ return $this->rawVariantName; }

	/** Serialized payload of the editor message variant. */
	public function getRawVariantData() : string{ return $this->rawVariantData; }

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->isRouteToManager = CommonTypes::getBool($in);
		$this->rawVariantName = CommonTypes::getString($in);
		$this->rawVariantData = CommonTypes::getString($in);
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putBool($out, $this->isRouteToManager);
		CommonTypes::putString($out, $this->rawVariantName);
		CommonTypes::putString($out, $this->rawVariantData);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleEditorNetwork($this);
	}
}
