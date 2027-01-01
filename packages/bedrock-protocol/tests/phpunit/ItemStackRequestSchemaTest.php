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

use pocketmine\network\mcpe\protocol\types\inventory\FullContainerName;
use pocketmine\network\mcpe\protocol\types\inventory\NetworkItemInstanceDescriptor;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\CraftDiscPressStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\CraftRecipeAutoStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\DeprecatedCraftingResultsStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\DeprecatedCraftingNonImplementedStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\GrindstoneStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequest;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequestSlotInfo;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\TakeStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponse;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponseContainerInfo;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponseSlotInfo;
use pocketmine\network\mcpe\protocol\types\recipe\RecipeIngredient;
use pocketmine\network\mcpe\protocol\types\recipe\StringIdMetaItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\TagItemDescriptor;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;

/**
 * Item stack requests (client to server) and responses. Schemas checked against Mojang's documentation for 1.26.70.
 */
final class ItemStackRequestSchemaTest extends MojangSchemaTestCase{

	private static function slotInfo(int $containerId, int $slot, int $netId) : ItemStackRequestSlotInfo{
		return new ItemStackRequestSlotInfo(new FullContainerName($containerId, null), $slot, $netId);
	}

		/** @return array<string, mixed> */
private static function slotInfoTree(string $container, int $slot, int $netId) : array{
		return ["Full container name." => ["Container Name" => $container], "Slot" => $slot, "Net Id Variant" => $netId];
	}

	public function testItemStackRequest() : void{
		$request = new ItemStackRequest(-3, [
			new TakeStackRequestAction(2, self::slotInfo(28, 3, 5), self::slotInfo(29, 10, 0)),
			new CraftRecipeAutoStackRequestAction(77, 2, 2, [
				new RecipeIngredient(new StringIdMetaItemDescriptor("minecraft:oak_planks", 0), 3),
				new RecipeIngredient(new TagItemDescriptor("minecraft:planks"), 1)
			]),
			new GrindstoneStackRequestAction(9, 4, 1),
			new CraftDiscPressStackRequestAction("music_disc.cat", 1),
			new DeprecatedCraftingNonImplementedStackRequestAction(),
			new DeprecatedCraftingResultsStackRequestAction([
				new NetworkItemInstanceDescriptor(new StringIdMetaItemDescriptor("minecraft:stick", 0), 4, 0, "")
			], 1)
		], ["bad word"], 2);

		$this->assertEncodesToSchema("ItemStackRequestPacket", ItemStackRequestPacket::create([$request]), [
			"Requests" => [[
			"Client Request Id" => ["ID" => -3],
			"Actions" => [
				[SchemaCodec::VARIANT => 0, SchemaCodec::VALUE => ["Action type" => "Take", "Amount" => 2, "Source" => self::slotInfoTree("HotbarContainer", 3, 5), "Destination" => self::slotInfoTree("InventoryContainer", 10, 0)]],
				[SchemaCodec::VARIANT => 11, SchemaCodec::VALUE => ["Action type" => "CraftRecipeAuto", "Recipe Net Id" => ["Raw Id" => 77], "Number of requested crafts" => 2, "Ingredients" => [
					["Item Descriptor" => [SchemaCodec::VARIANT => 1, SchemaCodec::VALUE => ["Descriptor Type" => "ItemName", "Full Name" => "minecraft:oak_planks", "Aux Value" => 0]], "StackSize" => 3],
					["Item Descriptor" => [SchemaCodec::VARIANT => 3, SchemaCodec::VALUE => ["Descriptor Type" => "ItemTag", "Item Tag" => "minecraft:planks"]], "StackSize" => 1]
				]]],
				[SchemaCodec::VARIANT => 14, SchemaCodec::VALUE => ["Action type" => "CraftRepairAndDisenchant", "Recipe Net Id" => 9, "Number of requested crafts" => 1, "Repair Cost" => 4]],
				[SchemaCodec::VARIANT => 16, SchemaCodec::VALUE => ["Action type" => "CraftDiscPress", "Track Sound Event Id" => "music_disc.cat", "Num Crafts" => 1]],
				[SchemaCodec::VARIANT => 17, SchemaCodec::VALUE => ["Action type" => "CraftNonImplemented"]],
				[SchemaCodec::VARIANT => 18, SchemaCodec::VALUE => ["Action type" => "CraftResults", "Craft Results" => [
					["Item Descriptor" => [SchemaCodec::VARIANT => 1, SchemaCodec::VALUE => ["Descriptor Type" => "ItemName", "Full Name" => "minecraft:stick", "Aux Value" => 0]], "Stack size" => 4, "Block Runtime Id" => 0, "User Data Buffer" => ""]
				], "Num Crafts" => 1]]
			],
			"Strings To Filter" => ["bad word"],
			"StringsToFilterOrigin" => "SignText"
		]]]);
	}

	public function testItemStackRequestDecode() : void{
		$packet = $this->decodeFromSchema("ItemStackRequestPacket", new ItemStackRequestPacket(), [
			"Requests" => [[
				"Client Request Id" => ["ID" => -1],
				"Actions" => [[SchemaCodec::VARIANT => 0, SchemaCodec::VALUE => ["Action type" => "Take", "Amount" => 1, "Source" => self::slotInfoTree("HotbarContainer", 0, 7), "Destination" => self::slotInfoTree("CraftingInputContainer", 1, 0)]]],
				"Strings To Filter" => [],
				"StringsToFilterOrigin" => "ServerChatPublic"
			]]
		]);
		$request = $packet->getRequests()[0];
		self::assertSame(-1, $request->getRequestId());
		$action = $request->getActions()[0];
		self::assertInstanceOf(TakeStackRequestAction::class, $action);
		self::assertSame(1, $action->getCount());
		self::assertSame(7, $action->getSource()->getStackId());
	}

	public function testItemStackRequestRejectsInconsistentActionType() : void{
		$this->assertRejectsSchemaTree("ItemStackRequestPacket", new ItemStackRequestPacket(), [
			"Requests" => [[
				"Client Request Id" => ["ID" => -1],
				"Actions" => [[SchemaCodec::VARIANT => 0, SchemaCodec::VALUE => ["Action type" => "Place", "Amount" => 1, "Source" => self::slotInfoTree("HotbarContainer", 0, 0), "Destination" => self::slotInfoTree("HotbarContainer", 1, 0)]]],
				"Strings To Filter" => [],
				"StringsToFilterOrigin" => "ServerChatPublic"
			]]
		]);
	}

	public function testItemStackResponse() : void{
		$response = new ItemStackResponse(ItemStackResponse::RESULT_OK, -3, [
			new ItemStackResponseContainerInfo(new FullContainerName(28, 12), [
				new ItemStackResponseSlotInfo(0, 0, 5, 9, "Sword", "Filtered", -1),
				new ItemStackResponseSlotInfo(1, 1, 0, 0, "", "", 0)
			])
		]);
		$this->assertEncodesToSchema("ItemStackResponsePacket", ItemStackResponsePacket::create([$response]), [
			"Responses" => [[
				"Result" => "Success",
				"Client Request Id" => ["ID" => -3],
				"Containers" => [[
					"Full Container Name" => ["Container Name" => "HotbarContainer", "Dynamic ID" => 12],
					"Slots" => [
						["Requested Slot" => 0, "Slot" => 0, "Amount" => 5, "Item Stack Net Id" => ["ID" => 9], "Custom Name" => ["Unredacted" => "Sword", "Redacted" => "Filtered"], "Durability Correction" => -1],
						["Requested Slot" => 1, "Slot" => 1, "Amount" => 0, "Custom Name" => ["Unredacted" => ""], "Durability Correction" => 0]
					]
				]]
			]]
		]);
	}

	public function testItemStackResponseError() : void{
		$response = new ItemStackResponse(ItemStackResponse::RESULT_ERROR, -3, []);
		$this->assertEncodesToSchema("ItemStackResponsePacket", ItemStackResponsePacket::create([$response]), [
			"Responses" => [["Result" => "Error", "Client Request Id" => ["ID" => -3]]]
		]);
	}
}
