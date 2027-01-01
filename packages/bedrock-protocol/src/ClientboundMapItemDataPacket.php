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
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\color\Color;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\DimensionIds;
use pocketmine\network\mcpe\protocol\types\MapDecoration;
use pocketmine\network\mcpe\protocol\types\MapImage;
use pocketmine\network\mcpe\protocol\types\MapTrackedObject;
use function count;

class ClientboundMapItemDataPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::CLIENTBOUND_MAP_ITEM_DATA_PACKET;

	public const BITFLAG_TEXTURE_UPDATE = 0x02;
	public const BITFLAG_DECORATION_UPDATE = 0x04;
	public const BITFLAG_MAP_CREATION = 0x08;

	public int $mapId;
	/**
	 * Bitmask of the update kinds present in the packet (BITFLAG_* constants). The bitmask itself is
	 * no longer sent since Bedrock 1.26.40; every update kind is an optional field preceded by a
	 * presence byte, and this field is derived from them on decode.
	 */
	public int $type;
	public int $dimensionId = DimensionIds::OVERWORLD;
	public bool $isLocked = false;
	public BlockPosition $origin;

	/** @var int[] */
	public array $parentMapIds = [];
	public int $scale;

	/** @var MapTrackedObject[] */
	public array $trackedEntities = [];
	/** @var MapDecoration[] */
	public array $decorations = [];

	public int $xOffset = 0;
	public int $yOffset = 0;
	public ?MapImage $colors = null;

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->mapId = CommonTypes::getActorUniqueId($in);
		$this->dimensionId = Byte::readUnsigned($in);
		$this->isLocked = CommonTypes::getBool($in);
		$this->origin = CommonTypes::getBlockPosition($in);

		$this->type = 0;

		if(CommonTypes::getBool($in)){ //Creation Map IDs
			$this->type |= self::BITFLAG_MAP_CREATION;
			for($i = 0, $count = VarInt::readUnsignedInt($in); $i < $count; ++$i){
				$this->parentMapIds[] = CommonTypes::getActorUniqueId($in);
			}
		}

		if(($scale = CommonTypes::readOptional($in, fn(ByteBufferReader $in) : int => Byte::readUnsigned($in))) !== null){
			$this->scale = $scale;
		}

		if(CommonTypes::getBool($in)){ //Tracked Actor IDs
			$this->type |= self::BITFLAG_DECORATION_UPDATE;
			for($i = 0, $count = VarInt::readUnsignedInt($in); $i < $count; ++$i){
				$object = new MapTrackedObject();
				$object->type = LE::readUnsignedInt($in);
				if($object->type !== MapTrackedObject::TYPE_BLOCK && $object->type !== MapTrackedObject::TYPE_ENTITY){
					throw new PacketDecodeException("Unknown map object type $object->type");
				}
				//the entity ID and the block position are optional and follow each other in a fixed order
				$object->actorUniqueId = CommonTypes::readOptional($in, CommonTypes::getActorUniqueId(...));
				$object->blockPosition = CommonTypes::readOptional($in, CommonTypes::getBlockPosition(...));
				$this->trackedEntities[] = $object;
			}
		}

		if(CommonTypes::getBool($in)){ //Decorations
			$this->type |= self::BITFLAG_DECORATION_UPDATE;
			for($i = 0, $count = VarInt::readUnsignedInt($in); $i < $count; ++$i){
				$icon = Byte::readUnsigned($in);
				$rotation = Byte::readUnsigned($in);
				$xOffset = Byte::readUnsigned($in);
				$yOffset = Byte::readUnsigned($in);
				$label = CommonTypes::getString($in);
				$color = Color::fromRGBA(LE::readUnsignedInt($in));
				$this->decorations[] = new MapDecoration($icon, $rotation, $xOffset, $yOffset, $label, $color);
			}
		}

		//the dimensions, the offsets and the pixel list are each optional and always carry a presence byte
		$width = CommonTypes::readOptional($in, VarInt::readSignedInt(...));
		$height = CommonTypes::readOptional($in, VarInt::readSignedInt(...));
		$xOffset = CommonTypes::readOptional($in, VarInt::readSignedInt(...));
		$yOffset = CommonTypes::readOptional($in, VarInt::readSignedInt(...));
		$hasPixels = CommonTypes::getBool($in);
		if($width === null && $height === null && $xOffset === null && $yOffset === null && !$hasPixels){
			return;
		}
		if($width === null || $height === null || !$hasPixels){
			throw new PacketDecodeException("Map texture updates must carry dimensions and pixels");
		}
		$this->type |= self::BITFLAG_TEXTURE_UPDATE;
		$this->xOffset = $xOffset ?? 0;
		$this->yOffset = $yOffset ?? 0;
		$count = VarInt::readUnsignedInt($in);
		if($count !== $width * $height){
			throw new PacketDecodeException("Expected colour count of " . ($height * $width) . " (height $height * width $width), got $count");
		}
		$this->colors = MapImage::decode($in, $height, $width);
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		CommonTypes::putActorUniqueId($out, $this->mapId);
		Byte::writeUnsigned($out, $this->dimensionId);
		CommonTypes::putBool($out, $this->isLocked);
		CommonTypes::putBlockPosition($out, $this->origin);

		//the legacy type bitmask became a set of optional fields; each is written with a presence byte
		CommonTypes::writeOptional($out, count($this->parentMapIds) === 0 ? null : $this->parentMapIds, function(ByteBufferWriter $out, array $parentMapIds) : void{
			VarInt::writeUnsignedInt($out, count($parentMapIds));
			foreach($parentMapIds as $parentMapId){
				CommonTypes::putActorUniqueId($out, $parentMapId);
			}
		});

		$hasTexture = $this->colors !== null;
		$hasDecorations = count($this->decorations) > 0 || count($this->trackedEntities) > 0;
		$hasCreation = count($this->parentMapIds) > 0;
		if($hasTexture || $hasDecorations || $hasCreation){
			Byte::writeUnsigned($out, 1);
			Byte::writeUnsigned($out, $this->scale);
		}else{
			Byte::writeUnsigned($out, 0);
		}

		CommonTypes::writeOptional($out, count($this->trackedEntities) === 0 ? null : $this->trackedEntities, function(ByteBufferWriter $out, array $trackedEntities) : void{
			VarInt::writeUnsignedInt($out, count($trackedEntities));
			foreach($trackedEntities as $object){
				LE::writeUnsignedInt($out, $object->type);
				if($object->type !== MapTrackedObject::TYPE_BLOCK && $object->type !== MapTrackedObject::TYPE_ENTITY){
					throw new \InvalidArgumentException("Unknown map object type $object->type");
				}
				CommonTypes::writeOptional($out, $object->actorUniqueId, CommonTypes::putActorUniqueId(...));
				CommonTypes::writeOptional($out, $object->blockPosition, CommonTypes::putBlockPosition(...));
			}
		});

		CommonTypes::writeOptional($out, count($this->decorations) === 0 ? null : $this->decorations, function(ByteBufferWriter $out, array $decorations) : void{
			VarInt::writeUnsignedInt($out, count($decorations));
			foreach($decorations as $decoration){
				Byte::writeUnsigned($out, $decoration->getIcon());
				Byte::writeUnsigned($out, $decoration->getRotation());
				Byte::writeUnsigned($out, $decoration->getXOffset());
				Byte::writeUnsigned($out, $decoration->getYOffset());
				CommonTypes::putString($out, $decoration->getLabel());
				LE::writeUnsignedInt($out, $decoration->getColor()->toRGBA());
			}
		});

		//the dimensions, the offsets and the pixel list are each optional and always carry a presence byte
		CommonTypes::writeOptional($out, $hasTexture ? $this->colors->getWidth() : null, VarInt::writeSignedInt(...));
		CommonTypes::writeOptional($out, $hasTexture ? $this->colors->getHeight() : null, VarInt::writeSignedInt(...));
		CommonTypes::writeOptional($out, $hasTexture ? $this->xOffset : null, VarInt::writeSignedInt(...));
		CommonTypes::writeOptional($out, $hasTexture ? $this->yOffset : null, VarInt::writeSignedInt(...));
		if($hasTexture){
			Byte::writeUnsigned($out, 1);
			VarInt::writeUnsignedInt($out, $this->colors->getHeight() * $this->colors->getWidth());
			$this->colors->encode($out);
		}else{
			Byte::writeUnsigned($out, 0);
		}
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleClientboundMapItemData($this);
	}
}
