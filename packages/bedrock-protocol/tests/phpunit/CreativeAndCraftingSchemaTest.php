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

use pocketmine\network\mcpe\protocol\types\inventory\CreativeGroupEntry;
use pocketmine\network\mcpe\protocol\types\inventory\CreativeItemEntry;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\recipe\MaterialReducerRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\MaterialReducerRecipeOutput;
use pocketmine\network\mcpe\protocol\types\recipe\MultiRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\PotionContainerChangeRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\PotionTypeRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\RecipeIngredient;
use pocketmine\network\mcpe\protocol\types\recipe\RecipeUnlockingRequirement;
use pocketmine\network\mcpe\protocol\types\recipe\ShapedRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\ShapelessRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\SmithingTransformRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\StringIdMetaItemDescriptor;
use pocketmine\network\mcpe\protocol\types\recipe\TagItemDescriptor;
use pocketmine\network\mcpe\protocol\tools\mojang_schema\SchemaCodec;
use Ramsey\Uuid\Uuid;

/**
 * Creative content and crafting data. Schemas checked against Mojang's documentation for 1.26.70.
 */
final class CreativeAndCraftingSchemaTest extends MojangSchemaTestCase{

	private const UUID_MSB = 0x0123456789abcdef;
	private const UUID_LSB = 0x7edcba9876543210;

		/** @return array<string, mixed> */
private static function itemTree(int $id, int $count, int $aux, int $blockRuntimeId = 0, string $buffer = "") : array{
		return ["Id" => $id, "Stack size" => $count, "Aux value" => $aux, "Block Runtime Id" => $blockRuntimeId, "User Data Buffer" => $buffer];
	}

		/**
	 * @param array<string, mixed> $descriptor
	 * @return array<string, mixed>
	 */
private static function ingredientTree(int $variant, array $descriptor, int $count) : array{
		return ["Item Descriptor" => [SchemaCodec::VARIANT => $variant, SchemaCodec::VALUE => $descriptor], "StackSize" => $count];
	}

	public function testCreativeContent() : void{
		$packet = CreativeContentPacket::create(
			[new CreativeGroupEntry(1, "Construction", new ItemStack(17, 0, 1, 0, ""))],
			[
				new CreativeItemEntry(3, new ItemStack(300, 0, 1, 1500, "\x0a"), 0),
				new CreativeItemEntry(4, ItemStack::null(), -1)
			]
		);
		$this->assertEncodesToSchema("CreativeContentPacket", $packet, [
			"Groups" => [["Creative Category" => "Construction", "Name" => "Construction", "Group Icon Item" => self::itemTree(17, 1, 0)]],
			"Entries" => [
				["Creative Net Id" => ["ID" => 3], "Item Instance" => self::itemTree(300, 1, 0, 1500, "\x0a"), "Group Index" => 0],
				["Creative Net Id" => ["ID" => 4], "Item Instance" => self::itemTree(0, 0, 0), "Group Index" => 4294967295]
			]
		]);
	}

	public function testCraftingData() : void{
		$planks = new RecipeIngredient(new StringIdMetaItemDescriptor("minecraft:oak_planks", 0), 1);
		$anyPlanks = new RecipeIngredient(new TagItemDescriptor("minecraft:planks"), 2);
		$uuid = Uuid::fromString("01234567-89ab-cdef-7edc-ba9876543210");

		$shaped = new ShapedRecipe(
			CraftingDataPacket::ENTRY_SHAPED,
			"minecraft:crafting_table",
			[[$planks, $planks], [$planks, $planks]],
			[new ItemStack(58, 0, 1, 58, "")],
			$uuid,
			"crafting_table",
			0,
			false,
			new RecipeUnlockingRequirement([$planks]),
			100
		);
		$shapeless = new ShapelessRecipe(
			CraftingDataPacket::ENTRY_SHAPELESS,
			"minecraft:bone_meal",
			[$anyPlanks],
			[new ItemStack(351, 15, 3, 0, "")],
			$uuid,
			"",
			1,
			new RecipeUnlockingRequirement(null),
			101
		);
		$smithing = new SmithingTransformRecipe(
			CraftingDataPacket::ENTRY_SMITHING_TRANSFORM,
			"minecraft:netherite_sword_smithing",
			$planks,
			$planks,
			$planks,
			new ItemStack(743, 0, 1, 0, ""),
			"smithing_table",
			102
		);
		$packet = CraftingDataPacket::create(
			[$shapeless, $shaped, $smithing, new MultiRecipe(CraftingDataPacket::ENTRY_MULTI, $uuid, 103)],
			[new PotionTypeRecipe(373, 0, 331, 0, 373, 1)],
			[new PotionContainerChangeRecipe(374, 384, 373)],
			[new MaterialReducerRecipe(265, 0, [new MaterialReducerRecipeOutput(265, 1)])],
			true
		);
		$this->assertEncodesToSchema("CraftingDataPacket", $packet, [
			"Shaped Recipes" => [[
				"Recipe Id" => "minecraft:crafting_table",
				"Width" => 2,
				"Height" => 2,
				"Ingredients" => array_fill(0, 4, self::ingredientTree(1, ["Descriptor Type" => "ItemName", "Full Name" => "minecraft:oak_planks", "Aux Value" => 0], 1)),
				"Results" => [self::itemTree(58, 1, 0, 58)],
				"UUID" => ["Most Significant Bits" => self::UUID_MSB, "Least Significant Bits" => self::UUID_LSB],
				"Tag" => "crafting_table",
				"Priority" => 0,
				"Assume Symmetry" => false,
				"Unlocking Requirement" => ["Unlocking Context" => "None", "Unlocking Ingredients" => [self::ingredientTree(1, ["Descriptor Type" => "ItemName", "Full Name" => "minecraft:oak_planks", "Aux Value" => 0], 1)]],
				"Net Id" => ["Raw Id" => 100]
			]],
			"Shapeless Recipes" => [[
				"Recipe Id" => "minecraft:bone_meal",
				"Ingredients" => [self::ingredientTree(3, ["Descriptor Type" => "ItemTag", "Item Tag" => "minecraft:planks"], 2)],
				"Results" => [self::itemTree(351, 3, 15)],
				"UUID" => ["Most Significant Bits" => self::UUID_MSB, "Least Significant Bits" => self::UUID_LSB],
				"Tag" => "",
				"Priority" => 1,
				"Unlocking Requirement" => ["Unlocking Context" => "AlwaysUnlocked"],
				"Net Id" => ["Raw Id" => 101]
			]],
			"Multi Recipes" => [["Multi-Recipe UUID" => ["Most Significant Bits" => self::UUID_MSB, "Least Significant Bits" => self::UUID_LSB], "Net Id" => ["Raw Id" => 103]]],
			"User Data Shapeless Recipes" => [],
			"Shapeless Chemistry Recipes" => [],
			"Shaped Chemistry Recipes" => [],
			"Smithing Transform Recipes" => [[
				"Recipe Id" => "minecraft:netherite_sword_smithing",
				"Template Ingredient" => self::ingredientTree(1, ["Descriptor Type" => "ItemName", "Full Name" => "minecraft:oak_planks", "Aux Value" => 0], 1),
				"Base Ingredient" => self::ingredientTree(1, ["Descriptor Type" => "ItemName", "Full Name" => "minecraft:oak_planks", "Aux Value" => 0], 1),
				"Addition Ingredient" => self::ingredientTree(1, ["Descriptor Type" => "ItemName", "Full Name" => "minecraft:oak_planks", "Aux Value" => 0], 1),
				"Result" => self::itemTree(743, 1, 0),
				"Tag" => "smithing_table",
				"Net Id" => ["Raw Id" => 102]
			]],
			"Smithing Trim Recipes" => [],
			"Potion Mixes" => [["From Potion Id" => 373, "From Item Aux" => 0, "Reagent Item Id" => 331, "Reagent Item Aux" => 0, "To Potion Id" => 373, "To Item Aux" => 1]],
			"Container Mixes" => [["From Item Id" => 374, "Reagent Item Id" => 384, "To Item Id" => 373]],
			"Material Reducers" => [["From Item Key" => (265 << 16), "Item Ids and Counts" => [["Item Id" => 265, "Item Count" => 1]]]],
			"Clear Recipes" => true
		]);
	}

	public function testCraftingDataDecodeKeepsRecipeTypes() : void{
		$packet = $this->decodeFromSchema("CraftingDataPacket", new CraftingDataPacket(), [
			"Shaped Recipes" => [],
			"Shapeless Recipes" => [],
			"Multi Recipes" => [["Multi-Recipe UUID" => ["Most Significant Bits" => 0, "Least Significant Bits" => 1], "Net Id" => ["Raw Id" => 5]]],
			"User Data Shapeless Recipes" => [],
			"Shapeless Chemistry Recipes" => [[
				"Recipe Id" => "chem",
				"Ingredients" => [],
				"Results" => [self::itemTree(1, 1, 0)],
				"UUID" => ["Most Significant Bits" => 0, "Least Significant Bits" => 2],
				"Tag" => "",
				"Priority" => 0,
				"Net Id" => ["Raw Id" => 7]
			]],
			"Shaped Chemistry Recipes" => [],
			"Smithing Transform Recipes" => [],
			"Smithing Trim Recipes" => [],
			"Potion Mixes" => [],
			"Container Mixes" => [],
			"Material Reducers" => [],
			"Clear Recipes" => false
		]);
		$recipes = $packet->recipesWithTypeIds;
		self::assertCount(2, $recipes);
		self::assertInstanceOf(MultiRecipe::class, $recipes[0]);
		self::assertInstanceOf(ShapelessRecipe::class, $recipes[1]);
		self::assertSame(CraftingDataPacket::ENTRY_SHAPELESS_CHEMISTRY, $recipes[1]->getTypeId());
		self::assertNull($recipes[1]->getUnlockingRequirement()->getUnlockingIngredients());
	}
}
