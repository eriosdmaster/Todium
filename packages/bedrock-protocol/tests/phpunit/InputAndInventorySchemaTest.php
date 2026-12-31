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

use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\serializer\BitSet;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\HandSlot;
use pocketmine\network\mcpe\protocol\types\inventory\FullContainerName;
use pocketmine\network\mcpe\protocol\types\inventory\InventoryTransactionChangedSlotsHack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\inventory\NetworkInventoryAction;
use pocketmine\network\mcpe\protocol\types\inventory\PredictedResult;
use pocketmine\network\mcpe\protocol\types\inventory\TriggerType;
use pocketmine\network\mcpe\protocol\types\inventory\UseItemTransactionData;
use pocketmine\network\mcpe\protocol\types\PlayerAction;
use pocketmine\network\mcpe\protocol\types\PlayerAuthInputFlags;
use pocketmine\network\mcpe\protocol\types\PlayerAuthInputVehicleInfo;
use pocketmine\network\mcpe\protocol\types\PlayerBlockActionStopBreak;
use pocketmine\network\mcpe\protocol\types\PlayerBlockActionWithBlockInfo;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;

/**
 * Item stacks, inventory transactions and the per-tick player input.
 * Schemas checked against Mojang's documentation for 1.26.70.
 */
final class InputAndInventorySchemaTest extends MojangSchemaTestCase{

	private static function itemStack(int $id, int $count, int $aux, int $blockRuntimeId = 0, string $extraData = "") : ItemStack{
		return new ItemStack($id, $aux, $count, $blockRuntimeId, $extraData);
	}

		/** @return array<string, mixed> */
private static function itemTree(int $id, int $count, int $aux, ?int $netIdVariant = null, int $blockRuntimeId = 0, string $buffer = "") : array{
		$tree = ["Id" => $id, "Stack size" => $count, "Aux value" => $aux];
		if($netIdVariant !== null){
			$tree["Net Id Variant"] = $netIdVariant;
		}
		$tree["Block Runtime Id"] = $blockRuntimeId;
		$tree["User Data Buffer"] = $buffer;
		return $tree;
	}

	public function testMobEquipment() : void{
		$packet = MobEquipmentPacket::create(12, new ItemStackWrapper(3, self::itemStack(300, 5, 2, 1500, "\x0a\x00")), 4, 4, 120);
		$this->assertEncodesToSchema("MobEquipmentPacket", $packet, [
			"Target Runtime ID" => ["Actor Runtime ID" => 12],
			"Item" => self::itemTree(300, 5, 2, 3, 1500, "\x0a\x00"),
			"Slot" => 4,
			"Selected Slot" => 4,
			"Container ID" => 120
		]);
	}

	public function testMobEquipmentEmptyItem() : void{
		$packet = MobEquipmentPacket::create(1, ItemStackWrapper::legacy(ItemStack::null()), 0, 0, 0);
		$this->assertEncodesToSchema("MobEquipmentPacket", $packet, [
			"Target Runtime ID" => ["Actor Runtime ID" => 1],
			"Item" => self::itemTree(0, 0, 0),
			"Slot" => 0,
			"Selected Slot" => 0,
			"Container ID" => 0
		]);
	}

	public function testItemStackNetIdVariants() : void{
		//a server stack ID 3 is written as 3, a client request ID 2 as a negative odd value and a legacy request ID 2 as a negative even value
		$packet = MobEquipmentPacket::create(1, new ItemStackWrapper(3, self::itemStack(1, 1, 0)), 0, 0, 0);
		$this->assertEncodesToSchema("MobEquipmentPacket", $packet, ["Target Runtime ID" => ["Actor Runtime ID" => 1], "Item" => self::itemTree(1, 1, 0, 3), "Slot" => 0, "Selected Slot" => 0, "Container ID" => 0]);

		$packet = MobEquipmentPacket::create(1, new ItemStackWrapper(2, self::itemStack(1, 1, 0), CommonTypes::STACK_ID_VARIANT_CLIENT_REQUEST), 0, 0, 0);
		$this->assertEncodesToSchema("MobEquipmentPacket", $packet, ["Target Runtime ID" => ["Actor Runtime ID" => 1], "Item" => self::itemTree(1, 1, 0, -5), "Slot" => 0, "Selected Slot" => 0, "Container ID" => 0]);

		$packet = MobEquipmentPacket::create(1, new ItemStackWrapper(2, self::itemStack(1, 1, 0), CommonTypes::STACK_ID_VARIANT_LEGACY_CLIENT_REQUEST), 0, 0, 0);
		$this->assertEncodesToSchema("MobEquipmentPacket", $packet, ["Target Runtime ID" => ["Actor Runtime ID" => 1], "Item" => self::itemTree(1, 1, 0, -4), "Slot" => 0, "Selected Slot" => 0, "Container ID" => 0]);
	}

	public function testInventoryContent() : void{
		$packet = InventoryContentPacket::create(64, [
			new ItemStackWrapper(1, self::itemStack(10, 64, 0)),
			ItemStackWrapper::legacy(ItemStack::null())
		], new FullContainerName(29, null), ItemStackWrapper::legacy(ItemStack::null()));
		$this->assertEncodesToSchema("InventoryContentPacket", $packet, [
			"Container Id" => 64,
			"Slots" => [self::itemTree(10, 64, 0, 1), self::itemTree(0, 0, 0)],
			"Full Container Name" => ["Container Name" => "InventoryContainer"],
			"Storage Item" => self::itemTree(0, 0, 0)
		]);
	}

	public function testInventoryTransactionUseItem() : void{
		$action = new NetworkInventoryAction();
		$action->sourceType = NetworkInventoryAction::SOURCE_CONTAINER;
		$action->windowId = 2;
		$action->inventorySlot = 3;
		$action->oldItem = new ItemStackWrapper(1, self::itemStack(5, 3, 0));
		$action->newItem = ItemStackWrapper::legacy(ItemStack::null());

		$data = UseItemTransactionData::new(
			[$action],
			UseItemTransactionData::ACTION_CLICK_BLOCK,
			TriggerType::PLAYER_INPUT,
			new BlockPosition(1, 2, 3),
			1,
			5,
			new ItemStackWrapper(2, self::itemStack(7, 1, 0), CommonTypes::STACK_ID_VARIANT_CLIENT_REQUEST),
			new Vector3(0.5, 65.0, 0.5),
			new Vector3(0.1, 0.2, 0.3),
			42,
			PredictedResult::SUCCESS,
			0,
			HandSlot::OFF_HAND
		);

		$packet = InventoryTransactionPacket::create(9, [new InventoryTransactionChangedSlotsHack(28, [0, 1])], $data);
		$this->assertEncodesToSchema("InventoryTransactionPacket", $packet, [
			"Legacy Request ID" => ["ID" => 9],
			"Legacy Set Item Slots" => [["Container Enum" => "HotbarContainer", "Slots" => [0, 1]]],
			"Transaction" => [
				SchemaCodec::VARIANT => 2,
				SchemaCodec::VALUE => [
					"Actions" => ["Actions" => [
						[
							"Source" => ["Source Type" => "Container Inventory", "Container ID" => 2],
							"Slot" => 3,
							"From Item" => self::itemTree(5, 3, 0, 1),
							"To Item" => self::itemTree(0, 0, 0)
						]
					]],
					"Action Type" => "Place",
					"Trigger Type" => "Player Input",
					"Position" => ["X" => 1, "Y" => 2, "Z" => 3],
					"Face" => 1,
					"Slot" => 5,
					"Hand" => "Offhand",
					"Item" => self::itemTree(7, 1, 0, -5),
					"From Position" => ["X" => 0.5, "Y" => 65.0, "Z" => 0.5],
					"Click Position" => ["X" => 0.1, "Y" => 0.2, "Z" => 0.3],
					"Target Block Id" => 42,
					"Client Interact Prediction" => "Success",
					"Client Cooldown State" => "Off"
				]
			]
		]);
	}

	public function testPlayerAuthInput() : void{
		$flags = new BitSet(PlayerAuthInputFlags::NUMBER_OF_FLAGS);
		$flags->set(PlayerAuthInputFlags::ASCEND, true);
		$flags->set(PlayerAuthInputFlags::SNEAKING, true);
		$flags->set(PlayerAuthInputFlags::PERFORM_BLOCK_ACTIONS, true);
		$flags->set(PlayerAuthInputFlags::SWAP_OFFHAND, true);
		$packet = PlayerAuthInputPacket::create(
			new Vector3(10.0, 64.0, -5.0),
			15.5,
			90.0,
			45.0,
			0.25,
			-0.75,
			$flags,
			1,
			0,
			1,
			new Vector2(0.1, 0.2),
			777,
			new Vector3(0.01, -0.02, 0.03),
			null,
			null,
			[
				new PlayerBlockActionWithBlockInfo(PlayerAction::START_BREAK, new BlockPosition(1, 2, 3), 4),
				new PlayerBlockActionStopBreak()
			],
			new PlayerAuthInputVehicleInfo(0.5, 0.25, 88),
			0.1,
			0.2,
			new Vector3(0.3, 0.4, 0.5),
			new Vector2(0.6, 0.7)
		);
		$this->assertEncodesToSchema("PlayerAuthInputPacket", $packet, [
			"Player Rotation" => ["X" => 15.5, "Y" => 90.0],
			"Position" => ["X" => 10.0, "Y" => 64.0, "Z" => -5.0],
			"Move Vector" => ["X" => 0.25, "Y" => -0.75],
			"Player Head Rotation" => 45.0,
			"Input Data" => ["Ascend", "Sneaking", "PerformBlockActions", "IsInClientPredictedVehicle", "SwapOffhand"],
			"Input Mode" => "Mouse",
			"Play Mode" => "Normal",
			"New Interaction Model" => "Crosshair",
			"Interact Rotation" => ["X" => 0.1, "Y" => 0.2],
			"Client Tick" => ["Input tick" => 777],
			"Pos Delta" => ["X" => 0.01, "Y" => -0.02, "Z" => 0.03],
			"Player Block Actions" => [
				["Player Action Type" => "StartDestroyBlock", "Position" => ["X" => 1, "Y" => 2, "Z" => 3], "Facing" => 4],
				["Player Action Type" => "StopDestroyBlock", "Position" => ["X" => 0, "Y" => 0, "Z" => 0], "Facing" => 0]
			],
			"Vehicle Rotation" => ["X" => 0.5, "Y" => 0.25],
			"Client Predicted Vehicle" => ["Actor Unique ID" => 88],
			"Analog Move Vector" => ["X" => 0.1, "Y" => 0.2],
			"Camera Orientation" => ["X" => 0.3, "Y" => 0.4, "Z" => 0.5],
			"Raw Move Vector" => ["X" => 0.6, "Y" => 0.7]
		]);
	}

	public function testPlayerAuthInputDecode() : void{
		$packet = $this->decodeFromSchema("PlayerAuthInputPacket", new PlayerAuthInputPacket(), [
			"Player Rotation" => ["X" => 1.0, "Y" => 2.0],
			"Position" => ["X" => 3.0, "Y" => 4.0, "Z" => 5.0],
			"Move Vector" => ["X" => 0.0, "Y" => 0.0],
			"Player Head Rotation" => 6.0,
			"Input Data" => ["Sprinting", "SwapOffhand"],
			"Input Mode" => "Touch",
			"Play Mode" => "Normal",
			"New Interaction Model" => "Classic",
			"Interact Rotation" => ["X" => 0.0, "Y" => 0.0],
			"Client Tick" => ["Input tick" => 5],
			"Pos Delta" => ["X" => 0.0, "Y" => 0.0, "Z" => 0.0],
			"Analog Move Vector" => ["X" => 0.0, "Y" => 0.0],
			"Camera Orientation" => ["X" => 0.0, "Y" => 0.0, "Z" => 0.0],
			"Raw Move Vector" => ["X" => 0.0, "Y" => 0.0]
		]);
		self::assertSame(1.0, $packet->getPitch());
		self::assertTrue($packet->getInputFlags()->get(PlayerAuthInputFlags::SPRINTING));
		self::assertTrue($packet->getInputFlags()->get(PlayerAuthInputFlags::SWAP_OFFHAND));
		self::assertFalse($packet->getInputFlags()->get(PlayerAuthInputFlags::ASCEND));
		self::assertNull($packet->getItemInteractionData());
		self::assertNull($packet->getBlockActions());
		self::assertNull($packet->getVehicleInfo());
	}
}
