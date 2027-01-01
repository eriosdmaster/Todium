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

namespace pocketmine\network\mcpe\protocol\serializer;

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\nbt\NbtDataException;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\TreeRoot;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataTypes;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\BoolGameRule;
use pocketmine\network\mcpe\protocol\types\command\CommandOriginData;
use pocketmine\network\mcpe\protocol\types\entity\BlockPosMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\ByteMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\CompoundTagMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\EntityLink;
use pocketmine\network\mcpe\protocol\types\entity\FloatMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\IntMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\LongMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\MetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\ShortMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\Vec3MetadataProperty;
use pocketmine\network\mcpe\protocol\types\FloatGameRule;
use pocketmine\network\mcpe\protocol\types\GameRule;
use pocketmine\network\mcpe\protocol\types\IntGameRule;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\recipe\ComplexAliasItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\IntIdMetaItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\ItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\ItemDescriptorType;
use pocketmine\network\mcpe\protocol\types\recipe\MolangItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\RecipeIngredient;
use pocketmine\network\mcpe\protocol\types\recipe\StringIdMetaItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\TagItemDescriptor;
use pocketmine\network\mcpe\protocol\types\skin\PersonaPieceTintColor;
use pocketmine\network\mcpe\protocol\types\skin\PersonaSkinPiece;
use pocketmine\network\mcpe\protocol\types\skin\SkinAnimation;
use pocketmine\network\mcpe\protocol\types\skin\PersonaPieceType;
use pocketmine\network\mcpe\protocol\types\skin\SkinData;
use pocketmine\network\mcpe\protocol\types\skin\SkinImage;
use pocketmine\network\mcpe\protocol\types\StructureEditorData;
use pocketmine\network\mcpe\protocol\types\StructureSettings;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use function count;
use function array_values;
use function sprintf;
use function str_starts_with;
use function strlen;
use function strrev;
use function substr;

final class CommonTypes{

	private function __construct(){
		//NOOP
	}

	/** @throws DataDecodeException */
	public static function getString(ByteBufferReader $in) : string{
		return $in->readByteArray(VarInt::readUnsignedInt($in));
	}

	public static function putString(ByteBufferWriter $out, string $v) : void{
		VarInt::writeUnsignedInt($out, strlen($v));
		$out->writeByteArray($v);
	}

	/** @throws DataDecodeException */
	public static function getBool(ByteBufferReader $in) : bool{
		return Byte::readUnsigned($in) !== 0;
	}

	public static function putBool(ByteBufferWriter $out, bool $v) : void{
		Byte::writeUnsigned($out, $v ? 1 : 0);
	}

	/** @throws DataDecodeException */
	public static function getUUID(ByteBufferReader $in) : UuidInterface{
		//This is two little-endian longs: bytes 7-0 followed by bytes 15-8
		$p1 = strrev($in->readByteArray(8));
		$p2 = strrev($in->readByteArray(8));
		return Uuid::fromBytes($p1 . $p2);
	}

	public static function putUUID(ByteBufferWriter $out, UuidInterface $uuid) : void{
		$bytes = $uuid->getBytes();
		$out->writeByteArray(strrev(substr($bytes, 0, 8)));
		$out->writeByteArray(strrev(substr($bytes, 8, 8)));
	}

	/**
	 * Writes a skin. Since Bedrock 1.26.40 the skin no longer carries the PlayFab ID, images are byte arrays,
	 * animation types, arm size, piece types and colors are numbers, persona pieces carry a UUID pack ID,
	 * and the trusted skin flag and the profile hash are part of the skin.
	 */
	public static function putSkin(ByteBufferWriter $out, SkinData $skin) : void{
		self::putString($out, $skin->getSkinId());
		self::putString($out, $skin->getResourcePatch());
		self::putSkinImage($out, $skin->getSkinImage());
		VarInt::writeUnsignedInt($out, count($skin->getAnimations()));
		foreach($skin->getAnimations() as $animation){
			self::putSkinImage($out, $animation->getImage());
			VarInt::writeUnsignedInt($out, $animation->getType());
			LE::writeFloat($out, $animation->getFrames());
			VarInt::writeUnsignedInt($out, $animation->getExpressionType());
		}
		self::putSkinImage($out, $skin->getCapeImage());
		self::putString($out, $skin->getGeometryData());
		self::putString($out, $skin->getGeometryDataEngineVersion());
		self::putString($out, $skin->getAnimationData());
		self::putString($out, $skin->getCapeId());
		self::putString($out, $skin->getFullSkinId());
		Byte::writeUnsigned($out, match($skin->getArmSize()){
			SkinData::ARM_SIZE_SLIM => SkinData::ARM_SIZE_ID_SLIM,
			SkinData::ARM_SIZE_WIDE => SkinData::ARM_SIZE_ID_WIDE,
			default => self::colorStringToInteger($skin->getArmSize())
		});
		LE::writeSignedInt($out, self::colorStringToInteger($skin->getSkinColor()));
		VarInt::writeUnsignedInt($out, count($skin->getPersonaPieces()));
		foreach($skin->getPersonaPieces() as $piece){
			self::putString($out, $piece->getPieceId());
			LE::writeUnsignedInt($out, PersonaPieceType::fromName($piece->getPieceType()));
			self::putUUID($out, Uuid::fromString($piece->getPackId()));
			self::putBool($out, $piece->isDefaultPiece());
			self::putString($out, $piece->getProductId());
		}
		//a map of piece type (uint32 LE) to the four tint colors of that piece
		VarInt::writeUnsignedInt($out, count($skin->getPieceTintColors()));
		foreach($skin->getPieceTintColors() as $tint){
			LE::writeUnsignedInt($out, PersonaPieceType::fromName($tint->getPieceType()));
			$colors = array_values($tint->getColors());
			VarInt::writeUnsignedInt($out, self::TINT_MAP_COLOR_COUNT);
			for($i = 0; $i < self::TINT_MAP_COLOR_COUNT; ++$i){
				LE::writeSignedInt($out, self::colorStringToInteger($colors[$i] ?? "#00000000"));
			}
		}
		self::putBool($out, $skin->isPremium());
		self::putBool($out, $skin->isPersona());
		self::putBool($out, $skin->isPersonaCapeOnClassic());
		self::putBool($out, $skin->isPrimaryUser());
		self::putBool($out, $skin->isOverride());
		$trustedSkinFlag = $skin->getTrustedSkinFlag();
		Byte::writeUnsigned($out, $trustedSkinFlag !== SkinData::TRUSTED_SKIN_FLAG_UNSET ? $trustedSkinFlag : ($skin->isVerified() ? SkinData::TRUSTED_SKIN_FLAG_TRUE : SkinData::TRUSTED_SKIN_FLAG_FALSE));
		self::putString($out, $skin->getProfileHash());
	}

	private const TINT_MAP_COLOR_COUNT = 4;

	/**
	 * Converts a color carried as a string by SkinData into the integer written on the wire.
	 * Accepted: "#RRGGBBAA" / "#AARRGGBB" style hex strings and decimal strings.
	 */
	private static function colorStringToInteger(string $value) : int{
		if($value === ""){
			return 0;
		}
		$int = str_starts_with($value, "#") ? (int) hexdec(substr($value, 1)) : (int) $value;
		return $int & 0xffffffff;
	}

	private static function colorIntegerToString(int $value) : string{
		return sprintf("#%08x", $value & 0xffffffff);
	}


	/** @throws DataDecodeException */
	public static function getSkin(ByteBufferReader $in) : SkinData{
		$skinId = self::getString($in);
		$skinResourcePatch = self::getString($in);
		$skinData = self::getSkinImage($in);
		$animationCount = VarInt::readUnsignedInt($in);
		if($animationCount > $in->getUnreadLength()){
			throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " skin animations, got $animationCount");
		}
		$animations = [];
		for($i = 0; $i < $animationCount; ++$i){
			$skinImage = self::getSkinImage($in);
			$animationType = VarInt::readUnsignedInt($in);
			$animationFrames = LE::readFloat($in);
			$expressionType = VarInt::readUnsignedInt($in);
			$animations[] = new SkinAnimation($skinImage, $animationType, $animationFrames, $expressionType);
		}
		$capeData = self::getSkinImage($in);
		$geometryData = self::getString($in);
		$geometryDataVersion = self::getString($in);
		$animationData = self::getString($in);
		$capeId = self::getString($in);
		$fullSkinId = self::getString($in);
		$armSizeId = Byte::readUnsigned($in);
		$armSize = match($armSizeId){
			SkinData::ARM_SIZE_ID_SLIM => SkinData::ARM_SIZE_SLIM,
			SkinData::ARM_SIZE_ID_WIDE => SkinData::ARM_SIZE_WIDE,
			default => (string) $armSizeId
		};
		$skinColor = self::colorIntegerToString(LE::readSignedInt($in));
		$personaPieceCount = VarInt::readUnsignedInt($in);
		if($personaPieceCount > $in->getUnreadLength()){
			throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " persona pieces, got $personaPieceCount");
		}
		$personaPieces = [];
		for($i = 0; $i < $personaPieceCount; ++$i){
			$pieceId = self::getString($in);
			$pieceType = PersonaPieceType::toName(LE::readUnsignedInt($in));
			$packId = CommonTypes::getUUID($in)->toString();
			$isDefaultPiece = self::getBool($in);
			$productId = self::getString($in);
			$personaPieces[] = new PersonaSkinPiece($pieceId, $pieceType, $packId, $isDefaultPiece, $productId);
		}
		$pieceTintColorCount = VarInt::readUnsignedInt($in);
		if($pieceTintColorCount > $in->getUnreadLength()){
			throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " piece tint colors, got $pieceTintColorCount");
		}
		$pieceTintColors = [];
		for($i = 0; $i < $pieceTintColorCount; ++$i){
			$pieceTypeKey = PersonaPieceType::toName(LE::readUnsignedInt($in));
			$colorCount = VarInt::readUnsignedInt($in);
			if($colorCount > self::TINT_MAP_COLOR_COUNT){
				throw new PacketDecodeException("Expected at most " . self::TINT_MAP_COLOR_COUNT . " tint colors, got $colorCount");
			}
			$colors = [];
			for($j = 0; $j < $colorCount; ++$j){
				$colors[] = self::colorIntegerToString(LE::readSignedInt($in));
			}
			$pieceTintColors[] = new PersonaPieceTintColor($pieceTypeKey, $colors);
		}
		$premium = self::getBool($in);
		$persona = self::getBool($in);
		$capeOnClassic = self::getBool($in);
		$isPrimaryUser = self::getBool($in);
		$override = self::getBool($in);
		$trustedSkinFlag = Byte::readUnsigned($in);
		if($trustedSkinFlag !== SkinData::TRUSTED_SKIN_FLAG_UNSET && $trustedSkinFlag !== SkinData::TRUSTED_SKIN_FLAG_FALSE && $trustedSkinFlag !== SkinData::TRUSTED_SKIN_FLAG_TRUE){
			throw new PacketDecodeException("Unknown trusted skin flag $trustedSkinFlag");
		}
		$profileHash = self::getString($in);
		return new SkinData(
			$skinId,
			"", //the PlayFab ID is not part of the skin since Bedrock 1.26.40
			$skinResourcePatch,
			$skinData,
			$animations,
			$capeData,
			$geometryData,
			$geometryDataVersion,
			$animationData,
			$capeId,
			$fullSkinId,
			$armSize,
			$skinColor,
			$personaPieces,
			$pieceTintColors,
			true,
			$premium,
			$persona,
			$capeOnClassic,
			$isPrimaryUser,
			$override,
			$trustedSkinFlag,
			$profileHash
		);
	}

	/** @throws DataDecodeException */
	private static function getSkinImage(ByteBufferReader $in) : SkinImage{
		$width = LE::readUnsignedInt($in);
		$height = LE::readUnsignedInt($in);
		$length = VarInt::readUnsignedInt($in);
		if($length > $in->getUnreadLength()){
			throw new PacketDecodeException("Skin image of $length bytes overruns the remaining " . $in->getUnreadLength() . " bytes");
		}
		$data = $in->readByteArray($length);
		return new SkinImage($height, $width, $data);
	}

	private static function putSkinImage(ByteBufferWriter $out, SkinImage $image) : void{
		LE::writeUnsignedInt($out, $image->getWidth());
		LE::writeUnsignedInt($out, $image->getHeight());
		VarInt::writeUnsignedInt($out, strlen($image->getData()));
		$out->writeByteArray($image->getData());
	}

	/**
	 * @return int[]
	 * @phpstan-return array{0: int, 1: int, 2: int}
	 * @throws DataDecodeException
	 */
	private static function getItemStackHeader(ByteBufferReader $in) : array{
		//since Bedrock 1.26.40 every item stack uses the NetworkItemStackDescriptor layout: a fixed int16 network
		//ID followed by the stack size and the aux value. The legacy "ID 0 ends the stack" shortcut no longer exists.
		$id = LE::readSignedShort($in);
		$count = LE::readUnsignedShort($in);
		$meta = VarInt::readUnsignedInt($in);

		return [$id, $count, $meta];
	}

	private static function putItemStackHeader(ByteBufferWriter $out, ItemStack $itemStack) : void{
		LE::writeSignedShort($out, $itemStack->getId());
		LE::writeUnsignedShort($out, $itemStack->getCount());
		VarInt::writeUnsignedInt($out, $itemStack->getMeta());
	}

	/** @throws DataDecodeException */
	private static function getItemStackFooter(ByteBufferReader $in, int $id, int $meta, int $count) : ItemStack{
		$blockRuntimeId = VarInt::readUnsignedInt($in);
		$rawExtraData = self::getString($in);

		return new ItemStack($id, $meta, $count, $blockRuntimeId, $rawExtraData);
	}

	private static function putItemStackFooter(ByteBufferWriter $out, ItemStack $itemStack) : void{
		VarInt::writeUnsignedInt($out, $itemStack->getBlockRuntimeId());
		self::putString($out, $itemStack->getRawExtraData());
	}

	/**
	 * Reads an item stack in the "NetworkItemInstanceDescriptorData" layout used by creative content and
	 * recipes: ZigZag VarInt item ID, uint16 stack size, VarInt aux value, ZigZag VarInt block runtime ID and
	 * the user data buffer.
	 *
	 * @throws DataDecodeException
	 */
	public static function getItemStackWithoutStackId(ByteBufferReader $in) : ItemStack{
		$id = VarInt::readSignedInt($in);
		$count = LE::readUnsignedShort($in);
		$meta = VarInt::readUnsignedInt($in);
		$blockRuntimeId = VarInt::readSignedInt($in);
		$rawExtraData = self::getString($in);

		return new ItemStack($id, $meta, $count, $blockRuntimeId, $rawExtraData);
	}

	public static function putItemStackWithoutStackId(ByteBufferWriter $out, ItemStack $itemStack) : void{
		VarInt::writeSignedInt($out, $itemStack->getId());
		LE::writeUnsignedShort($out, $itemStack->getCount());
		VarInt::writeUnsignedInt($out, $itemStack->getMeta());
		VarInt::writeSignedInt($out, $itemStack->getBlockRuntimeId());
		self::putString($out, $itemStack->getRawExtraData());
	}

	/** @throws DataDecodeException */
	public static function getItemStackWrapper(ByteBufferReader $in) : ItemStackWrapper{
		return self::getNetworkItemStackDescriptor($in);
	}

	public static function putItemStackWrapper(ByteBufferWriter $out, ItemStackWrapper $itemStackWrapper) : void{
		self::putNetworkItemStackDescriptor($out, $itemStackWrapper);
	}

	public const STACK_ID_VARIANT_SERVER = 0;
	public const STACK_ID_VARIANT_CLIENT_REQUEST = 1;
	public const STACK_ID_VARIANT_LEGACY_CLIENT_REQUEST = 2;

	/**
	 * The network ID variant is a single ZigZag-encoded VarInt since Bedrock 1.26.40:
	 * a non-negative value is a server stack ID, a negative odd value is a client request ID
	 * and a negative even value is a legacy client request ID.
	 *
	 * @throws DataDecodeException
	 */
	public static function getNetworkItemStackDescriptor(ByteBufferReader $in) : ItemStackWrapper{
		[$id, $count, $meta] = self::getItemStackHeader($in);

		$stackId = 0;
		$variant = self::STACK_ID_VARIANT_SERVER;
		if(self::getBool($in)){
			$netIdVariant = VarInt::readSignedInt($in);
			if($netIdVariant >= 0){
				$variant = self::STACK_ID_VARIANT_SERVER;
				$stackId = $netIdVariant;
			}elseif(($netIdVariant & 1) === 1){
				$variant = self::STACK_ID_VARIANT_CLIENT_REQUEST;
				$stackId = ((-$netIdVariant) - 1) >> 1;
			}else{
				$variant = self::STACK_ID_VARIANT_LEGACY_CLIENT_REQUEST;
				$stackId = (-$netIdVariant) >> 1;
			}
		}

		$itemStack = self::getItemStackFooter($in, $id, $meta, $count);

		return new ItemStackWrapper($stackId, $itemStack, $variant);
	}

	public static function putNetworkItemStackDescriptor(ByteBufferWriter $out, ItemStackWrapper $itemStackWrapper) : void{
		self::putItemStackHeader($out, $itemStackWrapper->getItemStack());

		$stackId = $itemStackWrapper->getStackId();
		$hasNetId = $stackId !== 0;
		self::putBool($out, $hasNetId);
		if($hasNetId){
			$netIdVariant = match($itemStackWrapper->getStackIdVariant()){
				self::STACK_ID_VARIANT_SERVER => $stackId,
				self::STACK_ID_VARIANT_CLIENT_REQUEST => -($stackId * 2 + 1),
				self::STACK_ID_VARIANT_LEGACY_CLIENT_REQUEST => -($stackId * 2),
				default => throw new \InvalidArgumentException("Unknown item stack network ID variant " . $itemStackWrapper->getStackIdVariant())
			};
			VarInt::writeSignedInt($out, $netIdVariant);
		}

		self::putItemStackFooter($out, $itemStackWrapper->getItemStack());
	}

	/**
	 * Reads an item descriptor. Since Bedrock 1.26.40 it is a tagged variant whose alternatives repeat the
	 * descriptor type as their first field.
	 *
	 * @throws DataDecodeException
	 * @throws PacketDecodeException
	 */
	public static function getRecipeIngredientDescriptor(ByteBufferReader $in) : ?ItemDescriptor{
		$variant = VarInt::readUnsignedInt($in);
		$descriptorType = Byte::readUnsigned($in);
		if($variant !== $descriptorType){
			throw new PacketDecodeException("Item descriptor variant $variant does not match the descriptor type $descriptorType");
		}
		return match($descriptorType){
			ItemDescriptorType::EMPTY => null,
			ItemDescriptorType::ITEM_NAME => StringIdMetaItemDescriptor::read($in),
			ItemDescriptorType::MOLANG => MolangItemDescriptor::read($in),
			ItemDescriptorType::ITEM_TAG => TagItemDescriptor::read($in),
			default => throw new PacketDecodeException("Unknown item descriptor type $descriptorType")
		};
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function putRecipeIngredientDescriptor(ByteBufferWriter $out, ?ItemDescriptor $descriptor) : void{
		$descriptorType = $descriptor?->getTypeId() ?? ItemDescriptorType::EMPTY;
		$wireType = match(true){
			$descriptor === null => ItemDescriptorType::EMPTY,
			$descriptor instanceof StringIdMetaItemDescriptor => ItemDescriptorType::ITEM_NAME,
			$descriptor instanceof MolangItemDescriptor => ItemDescriptorType::MOLANG,
			$descriptor instanceof TagItemDescriptor => ItemDescriptorType::ITEM_TAG,
			default => throw new \InvalidArgumentException("Item descriptors of type " . $descriptorType . " can't be serialized since Bedrock 1.26.40")
		};
		VarInt::writeUnsignedInt($out, $wireType);
		Byte::writeUnsigned($out, $wireType);
		$descriptor?->write($out);
	}

	/** @throws DataDecodeException */
	public static function getRecipeIngredient(ByteBufferReader $in) : RecipeIngredient{
		$descriptor = self::getRecipeIngredientDescriptor($in);
		$count = LE::readUnsignedShort($in);

		return new RecipeIngredient($descriptor, $count);
	}

	public static function putRecipeIngredient(ByteBufferWriter $out, RecipeIngredient $ingredient) : void{
		self::putRecipeIngredientDescriptor($out, $ingredient->getDescriptor());

		LE::writeUnsignedShort($out, $ingredient->getCount());
	}

	/**
	 * Decodes entity metadata from the stream.
	 *
	 * @return MetadataProperty[]
	 * @phpstan-return array<int, MetadataProperty>
	 *
	 * @throws PacketDecodeException
	 * @throws DataDecodeException
	 */
	public static function getEntityMetadata(ByteBufferReader $in) : array{
		$count = VarInt::readUnsignedInt($in);
		if($count > $in->getUnreadLength()){
			throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " metadata entries, got $count");
		}
		$data = [];
		for($i = 0; $i < $count; ++$i){
			$key = VarInt::readUnsignedInt($in);
			//since Bedrock 1.26.40 every entry is a tagged variant: a control value selects the property type by
			//position, and the property then repeats its type as a byte
			$variant = VarInt::readUnsignedInt($in);
			$type = Byte::readUnsigned($in);
			if($variant !== $type){
				throw new PacketDecodeException("Entity metadata variant $variant does not match the property type $type");
			}

			$data[$key] = self::readMetadataProperty($in, $type);
		}

		return $data;
	}

	/** @throws DataDecodeException */
	private static function readMetadataProperty(ByteBufferReader $in, int $type) : MetadataProperty{
		return match($type){
			ByteMetadataProperty::ID => ByteMetadataProperty::read($in),
			ShortMetadataProperty::ID => ShortMetadataProperty::read($in),
			IntMetadataProperty::ID => IntMetadataProperty::read($in),
			FloatMetadataProperty::ID => FloatMetadataProperty::read($in),
			StringMetadataProperty::ID => StringMetadataProperty::read($in),
			CompoundTagMetadataProperty::ID => CompoundTagMetadataProperty::read($in),
			BlockPosMetadataProperty::ID => BlockPosMetadataProperty::read($in),
			LongMetadataProperty::ID => LongMetadataProperty::read($in),
			Vec3MetadataProperty::ID => Vec3MetadataProperty::read($in),
			default => throw new PacketDecodeException("Unknown entity metadata type " . $type),
		};
	}

	/**
	 * Writes entity metadata to the packet buffer.
	 *
	 * @param MetadataProperty[] $metadata
	 *
	 * @phpstan-param array<int, MetadataProperty> $metadata
	 */
	public static function putEntityMetadata(ByteBufferWriter $out, array $metadata) : void{
		VarInt::writeUnsignedInt($out, count($metadata));
		foreach($metadata as $key => $d){
			$typeId = $d->getTypeId();
			if($typeId > EntityMetadataTypes::VECTOR3F){
				throw new \InvalidArgumentException("Unknown entity metadata type $typeId");
			}
			VarInt::writeUnsignedInt($out, $key);
			VarInt::writeUnsignedInt($out, $typeId);
			Byte::writeUnsigned($out, $typeId);
			$d->write($out);
		}
	}

	/** @throws DataDecodeException */
	public static function getActorUniqueId(ByteBufferReader $in) : int{
		return VarInt::readSignedLong($in);
	}

	public static function putActorUniqueId(ByteBufferWriter $out, int $eid) : void{
		VarInt::writeSignedLong($out, $eid);
	}

	/** @throws DataDecodeException */
	public static function getActorRuntimeId(ByteBufferReader $in) : int{
		return VarInt::readUnsignedLong($in);
	}

	public static function putActorRuntimeId(ByteBufferWriter $out, int $eid) : void{
		VarInt::writeUnsignedLong($out, $eid);
	}

	/**
	 * Reads a block position
	 *
	 * @throws DataDecodeException
	 */
	public static function getBlockPosition(ByteBufferReader $in) : BlockPosition{
		$x = VarInt::readSignedInt($in);
		$y = VarInt::readSignedInt($in);
		$z = VarInt::readSignedInt($in);
		return new BlockPosition($x, $y, $z);
	}

	/**
	 * Writes a block position
	 */
	public static function putBlockPosition(ByteBufferWriter $out, BlockPosition $blockPosition) : void{
		VarInt::writeSignedInt($out, $blockPosition->getX());
		VarInt::writeSignedInt($out, $blockPosition->getY());
		VarInt::writeSignedInt($out, $blockPosition->getZ());
	}

	/**
	 * Reads a floating-point Vector3 object with coordinates rounded to 4 decimal places.
	 *
	 * @throws DataDecodeException
	 */
	public static function getVector3(ByteBufferReader $in) : Vector3{
		$x = LE::readFloat($in);
		$y = LE::readFloat($in);
		$z = LE::readFloat($in);
		return new Vector3($x, $y, $z);
	}

	/**
	 * Reads a floating-point Vector2 object with coordinates rounded to 4 decimal places.
	 *
	 * @throws DataDecodeException
	 */
	public static function getVector2(ByteBufferReader $in) : Vector2{
		$x = LE::readFloat($in);
		$y = LE::readFloat($in);
		return new Vector2($x, $y);
	}

	/**
	 * Writes a floating-point Vector3 object, or 3x zero if null is given.
	 *
	 * Note: ONLY use this where it is reasonable to allow not specifying the vector.
	 * For all other purposes, use the non-nullable version.
	 *
	 * @see CommonTypes::putVector3()
	 */
	public static function putVector3Nullable(ByteBufferWriter $out, ?Vector3 $vector) : void{
		if($vector !== null){
			self::putVector3($out, $vector);
		}else{
			LE::writeFloat($out, 0.0);
			LE::writeFloat($out, 0.0);
			LE::writeFloat($out, 0.0);
		}
	}

	/**
	 * Writes a floating-point Vector3 object
	 */
	public static function putVector3(ByteBufferWriter $out, Vector3 $vector) : void{
		LE::writeFloat($out, $vector->x);
		LE::writeFloat($out, $vector->y);
		LE::writeFloat($out, $vector->z);
	}

	/**
	 * Writes a floating-point Vector2 object
	 */
	public static function putVector2(ByteBufferWriter $out, Vector2 $vector2) : void{
		LE::writeFloat($out, $vector2->x);
		LE::writeFloat($out, $vector2->y);
	}

	/** @throws DataDecodeException */
	public static function getRotationByte(ByteBufferReader $in) : float{
		return Byte::readUnsigned($in) * (360 / 256);
	}

	public static function putRotationByte(ByteBufferWriter $out, float $rotation) : void{
		Byte::writeUnsigned($out, (int) ($rotation / (360 / 256)));
	}

	/** @throws DataDecodeException */
	private static function readGameRule(ByteBufferReader $in, int $type, bool $isPlayerModifiable, bool $isStartGame) : GameRule{
		return match($type){
			BoolGameRule::ID => BoolGameRule::decode($in, $isPlayerModifiable),
			IntGameRule::ID => IntGameRule::decode($in, $isPlayerModifiable, $isStartGame),
			FloatGameRule::ID => FloatGameRule::decode($in, $isPlayerModifiable),
			default => throw new PacketDecodeException("Unknown gamerule type $type"),
		};
	}

	/**
	 * Reads gamerules
	 *
	 * @return GameRule[] game rule name => value
	 * @phpstan-return array<string, GameRule>
	 *
	 * @throws PacketDecodeException
	 * @throws DataDecodeException
	 */
	public static function getGameRules(ByteBufferReader $in, bool $isStartGame) : array{
		$count = VarInt::readUnsignedInt($in);
		$rules = [];
		for($i = 0; $i < $count; ++$i){
			$name = self::getString($in);
			$isPlayerModifiable = self::getBool($in);
			$type = VarInt::readUnsignedInt($in);
			$rules[$name] = self::readGameRule($in, $type, $isPlayerModifiable, $isStartGame);
		}

		return $rules;
	}

	/**
	 * Writes a gamerule array
	 *
	 * @param GameRule[] $rules
	 * @phpstan-param array<string, GameRule> $rules
	 */
	public static function putGameRules(ByteBufferWriter $out, array $rules, bool $isStartGame) : void{
		VarInt::writeUnsignedInt($out, count($rules));
		foreach($rules as $name => $rule){
			self::putString($out, $name);
			self::putBool($out, $rule->isPlayerModifiable());
			VarInt::writeUnsignedInt($out, $rule->getTypeId());
			$rule->encode($out, $isStartGame);
		}
	}

	/** @throws DataDecodeException */
	public static function getEntityLink(ByteBufferReader $in) : EntityLink{
		$fromActorUniqueId = self::getActorUniqueId($in);
		$toActorUniqueId = self::getActorUniqueId($in);
		$type = Byte::readUnsigned($in);
		$immediate = self::getBool($in);
		$causedByRider = self::getBool($in);
		$vehicleAngularVelocity = LE::readFloat($in);
		return new EntityLink($fromActorUniqueId, $toActorUniqueId, $type, $immediate, $causedByRider, $vehicleAngularVelocity);
	}

	public static function putEntityLink(ByteBufferWriter $out, EntityLink $link) : void{
		self::putActorUniqueId($out, $link->fromActorUniqueId);
		self::putActorUniqueId($out, $link->toActorUniqueId);
		Byte::writeUnsigned($out, $link->type);
		self::putBool($out, $link->immediate);
		self::putBool($out, $link->causedByRider);
		LE::writeFloat($out, $link->vehicleAngularVelocity);
	}

	/** @throws DataDecodeException */
	/**
	 * The origin type is a byte-sized enum since the command packets were converted to Cereal
	 * (Bedrock 1.26.40); the request ID and the player ID are optional fields.
	 */
	public static function getCommandOriginData(ByteBufferReader $in) : CommandOriginData{
		$result = new CommandOriginData();

		$result->type = CommandOriginData::typeName(Byte::readUnsigned($in));
		$result->uuid = self::getUUID($in);
		$result->requestId = self::readOptional($in, self::getString(...)) ?? "";
		$result->playerActorUniqueId = self::readOptional($in, LE::readSignedLong(...)) ?? 0;

		return $result;
	}

	public static function putCommandOriginData(ByteBufferWriter $out, CommandOriginData $data) : void{
		Byte::writeUnsigned($out, CommandOriginData::typeId($data->type));
		self::putUUID($out, $data->uuid);
		self::writeOptional($out, $data->requestId === "" ? null : $data->requestId, self::putString(...));
		self::writeOptional($out, $data->playerActorUniqueId === 0 ? null : $data->playerActorUniqueId, LE::writeSignedLong(...));
	}

	/** @throws DataDecodeException */
	public static function getStructureSettings(ByteBufferReader $in) : StructureSettings{
		$result = new StructureSettings();

		$result->paletteName = self::getString($in);

		$result->ignoreEntities = self::getBool($in);
		$result->ignoreBlocks = self::getBool($in);
		$result->allowNonTickingChunks = self::getBool($in);

		$result->dimensions = self::getBlockPosition($in);
		$result->offset = self::getBlockPosition($in);

		$result->lastTouchedByPlayerID = self::getActorUniqueId($in);
		$result->rotation = Byte::readUnsigned($in);
		$result->mirror = Byte::readUnsigned($in);
		$result->animationMode = Byte::readUnsigned($in);
		$result->animationSeconds = LE::readFloat($in);
		$result->integrityValue = LE::readFloat($in);
		$result->integritySeed = LE::readUnsignedInt($in);
		$result->pivot = self::getVector3($in);

		return $result;
	}

	public static function putStructureSettings(ByteBufferWriter $out, StructureSettings $structureSettings) : void{
		self::putString($out, $structureSettings->paletteName);

		self::putBool($out, $structureSettings->ignoreEntities);
		self::putBool($out, $structureSettings->ignoreBlocks);
		self::putBool($out, $structureSettings->allowNonTickingChunks);

		self::putBlockPosition($out, $structureSettings->dimensions);
		self::putBlockPosition($out, $structureSettings->offset);

		self::putActorUniqueId($out, $structureSettings->lastTouchedByPlayerID);
		Byte::writeUnsigned($out, $structureSettings->rotation);
		Byte::writeUnsigned($out, $structureSettings->mirror);
		Byte::writeUnsigned($out, $structureSettings->animationMode);
		LE::writeFloat($out, $structureSettings->animationSeconds);
		LE::writeFloat($out, $structureSettings->integrityValue);
		LE::writeUnsignedInt($out, $structureSettings->integritySeed);
		self::putVector3($out, $structureSettings->pivot);
	}

	/** @throws DataDecodeException */
	public static function getStructureEditorData(ByteBufferReader $in) : StructureEditorData{
		$result = new StructureEditorData();

		//the name is a redactable string (unredacted, optional filtered version)
		$result->structureName = self::getString($in);
		$result->filteredStructureName = self::readOptional($in, self::getString(...)) ?? "";
		$result->structureDataField = self::getString($in);

		$result->includePlayers = self::getBool($in);
		$result->showBoundingBox = self::getBool($in);

		$result->structureBlockType = VarInt::readSignedInt($in);
		$result->structureSettings = self::getStructureSettings($in);
		//an unsigned enum on the wire: a plain (non ZigZag) VarInt
		$result->structureRedstoneSaveMode = VarInt::readUnsignedInt($in);

		return $result;
	}

	public static function putStructureEditorData(ByteBufferWriter $out, StructureEditorData $structureEditorData) : void{
		self::putString($out, $structureEditorData->structureName);
		self::writeOptional($out, $structureEditorData->filteredStructureName === "" ? null : $structureEditorData->filteredStructureName, self::putString(...));
		self::putString($out, $structureEditorData->structureDataField);

		self::putBool($out, $structureEditorData->includePlayers);
		self::putBool($out, $structureEditorData->showBoundingBox);

		VarInt::writeSignedInt($out, $structureEditorData->structureBlockType);
		self::putStructureSettings($out, $structureEditorData->structureSettings);
		VarInt::writeUnsignedInt($out, $structureEditorData->structureRedstoneSaveMode);
	}

	/** @throws PacketDecodeException */
	public static function getNbtRoot(ByteBufferReader $in) : TreeRoot{
		$offset = $in->getOffset();
		try{
			return (new NetworkNbtSerializer())->read($in->getData(), $offset, 512);
		}catch(NbtDataException $e){
			throw PacketDecodeException::wrap($e, "Failed decoding NBT root");
		}finally{
			$in->setOffset($offset);
		}
	}

	public static function getNbtCompoundRoot(ByteBufferReader $in) : CompoundTag{
		try{
			return self::getNbtRoot($in)->mustGetCompoundTag();
		}catch(NbtDataException $e){
			throw PacketDecodeException::wrap($e, "Expected TAG_Compound NBT root");
		}
	}

	/** @throws DataDecodeException */
	public static function readRecipeNetId(ByteBufferReader $in) : int{
		return VarInt::readUnsignedInt($in);
	}

	public static function writeRecipeNetId(ByteBufferWriter $out, int $id) : void{
		VarInt::writeUnsignedInt($out, $id);
	}

	/** @throws DataDecodeException */
	public static function readCreativeItemNetId(ByteBufferReader $in) : int{
		return VarInt::readUnsignedInt($in);
	}

	public static function writeCreativeItemNetId(ByteBufferWriter $out, int $id) : void{
		VarInt::writeUnsignedInt($out, $id);
	}

	/**
	 * This is a union of ItemStackRequestId, LegacyItemStackRequestId, and ServerItemStackId, used in serverbound
	 * packets to allow the client to refer to server known items, or items which may have been modified by a previous
	 * as-yet unacknowledged request from the client.
	 *
	 * - Server itemstack ID is positive
	 * - InventoryTransaction "legacy" request ID is negative and even
	 * - ItemStackRequest request ID is negative and odd
	 * - 0 refers to an empty itemstack (air)
	 *
	 * @throws DataDecodeException
	 */
	public static function readItemStackNetIdVariant(ByteBufferReader $in) : int{
		return VarInt::readSignedInt($in);
	}

	/**
	 * This is a union of ItemStackRequestId, LegacyItemStackRequestId, and ServerItemStackId, used in serverbound
	 * packets to allow the client to refer to server known items, or items which may have been modified by a previous
	 * as-yet unacknowledged request from the client.
	 */
	public static function writeItemStackNetIdVariant(ByteBufferWriter $out, int $id) : void{
		VarInt::writeSignedInt($out, $id);
	}

	/** @throws DataDecodeException */
	public static function readItemStackRequestId(ByteBufferReader $in) : int{
		return VarInt::readSignedInt($in);
	}

	public static function writeItemStackRequestId(ByteBufferWriter $out, int $id) : void{
		VarInt::writeSignedInt($out, $id);
	}

	/** @throws DataDecodeException */
	public static function readLegacyItemStackRequestId(ByteBufferReader $in) : int{
		return VarInt::readSignedInt($in);
	}

	public static function writeLegacyItemStackRequestId(ByteBufferWriter $out, int $id) : void{
		VarInt::writeSignedInt($out, $id);
	}

	/** @throws DataDecodeException */
	public static function readServerItemStackId(ByteBufferReader $in) : int{
		return VarInt::readSignedInt($in);
	}

	public static function writeServerItemStackId(ByteBufferWriter $out, int $id) : void{
		VarInt::writeSignedInt($out, $id);
	}

	/**
	 * @phpstan-template T
	 * @phpstan-param \Closure(ByteBufferReader) : T $reader
	 * @phpstan-return T|null
	 * @throws DataDecodeException
	 */
	public static function readOptional(ByteBufferReader $in, \Closure $reader) : mixed{
		if(self::getBool($in)){
			return $reader($in);
		}
		return null;
	}

	/**
	 * @phpstan-template T
	 * @phpstan-param T|null $value
	 * @phpstan-param \Closure(ByteBufferWriter, T) : void $writer
	 */
	public static function writeOptional(ByteBufferWriter $out, mixed $value, \Closure $writer) : void{
		if($value !== null){
			self::putBool($out, true);
			$writer($out, $value);
		}else{
			self::putBool($out, false);
		}
	}
}
