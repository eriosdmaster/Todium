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

namespace pocketmine\network\mcpe\protocol\tools\mojang_schema;

use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\AvailableCommandsPacket;
use pocketmine\network\mcpe\protocol\ClientMovementPredictionSyncPacket;
use pocketmine\network\mcpe\protocol\CraftingDataPacket;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\MovementEffectPacket;
use pocketmine\network\mcpe\protocol\ClientboundUpdateSoundDataPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\DimensionDataPacket;
use pocketmine\network\mcpe\protocol\PacketViolationWarningPacket;
use pocketmine\network\mcpe\protocol\PositionTrackingDBClientRequestPacket;
use pocketmine\network\mcpe\protocol\ServerboundLoadingScreenPacket;
use pocketmine\network\mcpe\protocol\VoxelShapesPacket;
use pocketmine\network\mcpe\protocol\GameRulesChangedPacket;
use pocketmine\network\mcpe\protocol\InteractPacket;
use pocketmine\network\mcpe\protocol\serializer\BitSet;
use pocketmine\network\mcpe\protocol\types\BoolGameRule;
use pocketmine\network\mcpe\protocol\types\command\raw\CommandOverloadRawData;
use pocketmine\network\mcpe\protocol\types\command\raw\CommandParameterRawData;
use pocketmine\network\mcpe\protocol\types\command\raw\CommandRawData;
use pocketmine\network\mcpe\protocol\types\DimensionData;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\hud\LoadingScreenType;
use pocketmine\network\mcpe\protocol\types\MovementEffectType;
use Ramsey\Uuid\Uuid;
use function json_decode;
use function array_diff_key;
use function array_keys;
use function ucfirst;

/**
 * Builds sample packets for the schema round-trip audit. The auto filler provides the bulk of the
 * values; the adjustments below replace values that are invalid for a packet (an enum member that
 * does not exist, a map key of the wrong type, ...). They only make the sample acceptable to the
 * schema; they do not influence how the packets are serialized.
 */
final class PacketSamples{

	/**
	 * Packets that are deliberately not checked against Mojang's schemas, and why.
	 */
	public const EXCLUDED = [
		//new in Bedrock 1.26.70; Todium ships the packet IDs without serializers
		"SetPlayerFurnaceOptionsPacket" => "no serializer (new in 1.26.70)",
		"RecordStartedPacket" => "no serializer (new in 1.26.70)",
		"ClientboundMatchmakingStatePacket" => "no serializer (new in 1.26.70)",
		"ServerboundStonecutterSetRecipePacket" => "no serializer (new in 1.26.70)",
		"ClientboundStonecutterSetRecipePacket" => "no serializer (new in 1.26.70)",
		"ServerboundMatchmakingCancelPacket" => "no serializer (new in 1.26.70)",
		"SetPassengerOfBlockPacket" => "no serializer (new in 1.26.70)",
		"ServerboundCursorItemDragPacket" => "no serializer (new in 1.26.70)",
		"ClientboundPlayAudioContentPacket" => "no serializer (new in 1.26.70)",
		"ServerboundRegisterAudioContentPacket" => "no serializer (new in 1.26.70)",
		"ChatPacket" => "no serializer (new in 1.26.70)",
		"ServerboundRequestOnlineMusicPlaybackPacket" => "no serializer (new in 1.26.70)",
		"ClientboundOnlineMusicPlaybackResponsePacket" => "no serializer (new in 1.26.70)",
		"PlayerToggleArmorVisibilityRequestPacket" => "no serializer (new in 1.26.70)",
		"ClientboundMusicPlaybackFailurePacket" => "no serializer (new in 1.26.70)",
		"VirtualContainerOpenPacket" => "no serializer (new in 1.26.70)",
		"VirtualContainerClosePacket" => "no serializer (new in 1.26.70)",
		"GraphicsOverrideParameterPacket" => "no serializer (new in 1.26.70)",

		//not converted to the Cereal layout; see docs/todium/01-auditoria-1.26.70.md
		"LegacyTelemetryEventPacket" => "deprecated by Mojang; the layout became a set of 22 tagged payloads and no vanilla client sends it",
		"PrimitiveShapesPacket" => "extra shape data became a tagged payload set that Todium does not model",
		"CameraSplinePacket" => "spline definition layout changed (optional string spline type) and is not converted",
		"CameraAimAssistPresetsPacket" => "priorities became maps keyed by actor or block type and are not converted",

		//the schema does not describe the legacy layout that PocketMine-MP verified against real clients
		"LevelEventGenericPacket" => "the schema does not say whether the raw NBT carries a compound header; PocketMine-MP writes it headless",
		"StructureTemplateDataResponsePacket" => "the schema marks the NBT as required while PocketMine-MP precedes it with a presence byte",
		"CameraPresetsPacket" => "the schema describes a single preset where the packet has always carried a list"
	];

	/**
	 * Property replacements per packet class, applied after filling. Each entry maps a property
	 * name to the value to assign.
	 *
	 * @return array<class-string<DataPacket>, array<string, mixed>>
	 */
	private static function adjustments() : array{
		$flags = new BitSet(EntityMetadataFlags::NUMBER_OF_FLAGS);
		$flags->set(3, true);
		return [
			InteractPacket::class => ["action" => InteractPacket::ACTION_MOUSEOVER],
			GameRulesChangedPacket::class => ["gameRules" => ["abc" => new BoolGameRule(true, true)]],
			DimensionDataPacket::class => ["definitions" => ["minecraft:overworld" => new DimensionData(384, -64, 1, 0, Uuid::fromString(Uuid::NIL))]],
			ClientboundUpdateSoundDataPacket::class => ["soundEvent" => ClientboundUpdateSoundDataPacket::EVENT_FADE, "fadeDuration" => 1.5, "fadeTargetVolume" => 0.5],
			ClientMovementPredictionSyncPacket::class => ["flags" => $flags],
			AvailableCommandsPacket::class => ["commandData" => [new CommandRawData("cmd", "description", 0, "any", -1, [], [new CommandOverloadRawData(false, [new CommandParameterRawData("arg", 1, false, 0)])])]],
			ServerboundLoadingScreenPacket::class => ["loadingScreenType" => LoadingScreenType::START_LOADING_SCREEN],
			CraftingDataPacket::class => ["recipesWithTypeIds" => []],
			VoxelShapesPacket::class => ["nameMap" => ["abc" => 1]],
			MovementEffectPacket::class => ["effectType" => MovementEffectType::GLIDE_BOOST],
			PacketViolationWarningPacket::class => ["type" => PacketViolationWarningPacket::TYPE_MALFORMED],
			PositionTrackingDBClientRequestPacket::class => ["action" => PositionTrackingDBClientRequestPacket::ACTION_QUERY],
			CameraInstructionPacket::class => ["set" => null, "fieldOfView" => null, "spline" => null] //the filler cannot build a valid ease type
		];
	}

	public function __construct(
		private PacketAutoFiller $filler = new PacketAutoFiller()
	){}

	/**
	 * @template T of DataPacket
	 * @param class-string<T> $class
	 * @return T
	 */
	public function create(string $class) : DataPacket{
		$packet = $this->filler->fill((new \ReflectionClass($class))->newInstanceWithoutConstructor());
		foreach(self::adjustments()[$class] ?? [] as $property => $value){
			$this->set($packet, $property, $value);
		}
		return $packet;
	}

	/**
	 * Sets a property through its setter when one exists, or directly otherwise.
	 */
	private function set(object $object, string $property, mixed $value) : void{
		$setter = "set" . ucfirst($property);
		if(method_exists($object, $setter)){
			$object->$setter($value);
			return;
		}
		(new \ReflectionProperty($object, $property))->setValue($object, $value);
	}

	/**
	 * Builds a sample packet for every packet of the protocol that has a serializer.
	 *
	 * @param string $packetIdsFile tools/mojang-docs/<version>/packet_ids.json
	 * @return array<string, DataPacket>
	 */
	/**
	 * @return class-string<DataPacket>
	 */
	public static function packetClass(string $name) : string{
		$class = "pocketmine\\network\\mcpe\\protocol\\" . $name;
		if(!is_a($class, DataPacket::class, true)){
			throw new \InvalidArgumentException("$name is not a packet class");
		}
		return $class;
	}

	/**
	 * @return list<string>
	 */
	public static function names(string $packetIdsFile) : array{
		$ids = json_decode((string) file_get_contents($packetIdsFile), true, flags: JSON_THROW_ON_ERROR)["packets"];
		return array_keys(array_diff_key($ids, self::EXCLUDED));
	}

	/**
	 * @param class-string<DataPacket> $class
	 */
	public static function shortName(string $class) : string{
		return substr($class, (int) strrpos($class, "\\") + 1);
	}

	public static function encode(DataPacket $packet) : string{
		$writer = new ByteBufferWriter();
		$packet->encode($writer);
		return $writer->getData();
	}
}
