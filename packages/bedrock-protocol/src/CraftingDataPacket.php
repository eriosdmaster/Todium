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
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\recipe\MaterialReducerRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\MaterialReducerRecipeOutput;
use pocketmine\network\mcpe\protocol\types\recipe\MultiRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\PotionContainerChangeRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\PotionTypeRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\RecipeWithTypeId;
use pocketmine\network\mcpe\protocol\types\recipe\ShapedRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\ShapelessRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\SmithingTransformRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\SmithingTrimRecipe;
use function count;

class CraftingDataPacket extends DataPacket implements ClientboundPacket{
	public const NETWORK_ID = ProtocolInfo::CRAFTING_DATA_PACKET;

	public const ENTRY_SHAPELESS = 0;
	public const ENTRY_SHAPED = 1;
	public const ENTRY_MULTI = 4;
	public const ENTRY_USER_DATA_SHAPELESS = 5;
	public const ENTRY_SHAPELESS_CHEMISTRY = 6;
	public const ENTRY_SHAPED_CHEMISTRY = 7;
	public const ENTRY_SMITHING_TRANSFORM = 8;
	public const ENTRY_SMITHING_TRIM = 9;

	/** @var RecipeWithTypeId[] */
	public array $recipesWithTypeIds = [];
	/** @var PotionTypeRecipe[] */
	public array $potionTypeRecipes = [];
	/** @var PotionContainerChangeRecipe[] */
	public array $potionContainerRecipes = [];
	/** @var MaterialReducerRecipe[] */
	public array $materialReducerRecipes = [];
	public bool $cleanRecipes = false;

	/**
	 * @generate-create-func
	 * @param RecipeWithTypeId[]            $recipesWithTypeIds
	 * @param PotionTypeRecipe[]            $potionTypeRecipes
	 * @param PotionContainerChangeRecipe[] $potionContainerRecipes
	 * @param MaterialReducerRecipe[]       $materialReducerRecipes
	 */
	public static function create(array $recipesWithTypeIds, array $potionTypeRecipes, array $potionContainerRecipes, array $materialReducerRecipes, bool $cleanRecipes) : self{
		$result = new self;
		$result->recipesWithTypeIds = $recipesWithTypeIds;
		$result->potionTypeRecipes = $potionTypeRecipes;
		$result->potionContainerRecipes = $potionContainerRecipes;
		$result->materialReducerRecipes = $materialReducerRecipes;
		$result->cleanRecipes = $cleanRecipes;
		return $result;
	}

	/**
	 * Recipe vectors of the packet in wire order, indexed by CraftingDataPacket::ENTRY_*.
	 * Since Bedrock 1.26.40 the recipes are grouped by type instead of being a tagged list.
	 */
	private const RECIPE_VECTORS = [
		self::ENTRY_SHAPED => "Shaped Recipes",
		self::ENTRY_SHAPELESS => "Shapeless Recipes",
		self::ENTRY_MULTI => "Multi Recipes",
		self::ENTRY_USER_DATA_SHAPELESS => "User Data Shapeless Recipes",
		self::ENTRY_SHAPELESS_CHEMISTRY => "Shapeless Chemistry Recipes",
		self::ENTRY_SHAPED_CHEMISTRY => "Shaped Chemistry Recipes",
		self::ENTRY_SMITHING_TRANSFORM => "Smithing Transform Recipes",
		self::ENTRY_SMITHING_TRIM => "Smithing Trim Recipes"
	];

	/**
	 * @template T
	 *
	 * @param \Closure(ByteBufferReader) : T $reader
	 * @return T[]
	 * @phpstan-return list<T>
	 */
	private static function readVector(ByteBufferReader $in, \Closure $reader) : array{
		$count = VarInt::readUnsignedInt($in);
		if($count > $in->getUnreadLength()){
			throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " entries, got $count");
		}
		$result = [];
		for($i = 0; $i < $count; ++$i){
			$result[] = $reader($in);
		}
		return $result;
	}

	/**
	 * @template T
	 *
	 * @param T[]    $entries
	 * @param \Closure(ByteBufferWriter, T) : void $writer
	 */
	private static function writeVector(ByteBufferWriter $out, array $entries, \Closure $writer) : void{
		VarInt::writeUnsignedInt($out, count($entries));
		foreach($entries as $entry){
			$writer($out, $entry);
		}
	}

	protected function decodePayload(ByteBufferReader $in) : void{
		$this->recipesWithTypeIds = [];
		foreach(self::RECIPE_VECTORS as $recipeType => $ignored){
			foreach(self::readVector($in, fn(ByteBufferReader $in) : RecipeWithTypeId => match($recipeType){
				self::ENTRY_SHAPELESS, self::ENTRY_USER_DATA_SHAPELESS, self::ENTRY_SHAPELESS_CHEMISTRY => ShapelessRecipe::decode($recipeType, $in),
				self::ENTRY_SHAPED, self::ENTRY_SHAPED_CHEMISTRY => ShapedRecipe::decode($recipeType, $in),
				self::ENTRY_MULTI => MultiRecipe::decode($recipeType, $in),
				self::ENTRY_SMITHING_TRANSFORM => SmithingTransformRecipe::decode($recipeType, $in),
				self::ENTRY_SMITHING_TRIM => SmithingTrimRecipe::decode($recipeType, $in)
			}) as $recipe){
				$this->recipesWithTypeIds[] = $recipe;
			}
		}
		$this->potionTypeRecipes = self::readVector($in, static function(ByteBufferReader $in) : PotionTypeRecipe{
			$inputId = VarInt::readSignedInt($in);
			$inputMeta = VarInt::readSignedInt($in);
			$ingredientId = VarInt::readSignedInt($in);
			$ingredientMeta = VarInt::readSignedInt($in);
			$outputId = VarInt::readSignedInt($in);
			$outputMeta = VarInt::readSignedInt($in);
			return new PotionTypeRecipe($inputId, $inputMeta, $ingredientId, $ingredientMeta, $outputId, $outputMeta);
		});
		$this->potionContainerRecipes = self::readVector($in, static function(ByteBufferReader $in) : PotionContainerChangeRecipe{
			$input = VarInt::readSignedInt($in);
			$ingredient = VarInt::readSignedInt($in);
			$output = VarInt::readSignedInt($in);
			return new PotionContainerChangeRecipe($input, $ingredient, $output);
		});
		$this->materialReducerRecipes = self::readVector($in, static function(ByteBufferReader $in) : MaterialReducerRecipe{
			$inputIdAndData = VarInt::readSignedInt($in);
			[$inputId, $inputMeta] = [$inputIdAndData >> 16, $inputIdAndData & 0x7fff];
			$outputs = self::readVector($in, static function(ByteBufferReader $in) : MaterialReducerRecipeOutput{
				$outputItemId = VarInt::readSignedInt($in);
				$outputItemCount = VarInt::readSignedInt($in);
				return new MaterialReducerRecipeOutput($outputItemId, $outputItemCount);
			});
			return new MaterialReducerRecipe($inputId, $inputMeta, $outputs);
		});
		$this->cleanRecipes = CommonTypes::getBool($in);
	}

	protected function encodePayload(ByteBufferWriter $out) : void{
		$grouped = [];
		foreach($this->recipesWithTypeIds as $recipe){
			$typeId = $recipe->getTypeId();
			if(!isset(self::RECIPE_VECTORS[$typeId])){
				throw new \InvalidArgumentException("Unknown crafting data recipe type $typeId");
			}
			$grouped[$typeId][] = $recipe;
		}
		foreach(self::RECIPE_VECTORS as $recipeType => $ignored){
			self::writeVector($out, $grouped[$recipeType] ?? [], static function(ByteBufferWriter $out, RecipeWithTypeId $recipe) : void{
				$recipe->encode($out);
			});
		}
		self::writeVector($out, $this->potionTypeRecipes, static function(ByteBufferWriter $out, PotionTypeRecipe $recipe) : void{
			VarInt::writeSignedInt($out, $recipe->getInputItemId());
			VarInt::writeSignedInt($out, $recipe->getInputItemMeta());
			VarInt::writeSignedInt($out, $recipe->getIngredientItemId());
			VarInt::writeSignedInt($out, $recipe->getIngredientItemMeta());
			VarInt::writeSignedInt($out, $recipe->getOutputItemId());
			VarInt::writeSignedInt($out, $recipe->getOutputItemMeta());
		});
		self::writeVector($out, $this->potionContainerRecipes, static function(ByteBufferWriter $out, PotionContainerChangeRecipe $recipe) : void{
			VarInt::writeSignedInt($out, $recipe->getInputItemId());
			VarInt::writeSignedInt($out, $recipe->getIngredientItemId());
			VarInt::writeSignedInt($out, $recipe->getOutputItemId());
		});
		self::writeVector($out, $this->materialReducerRecipes, static function(ByteBufferWriter $out, MaterialReducerRecipe $recipe) : void{
			VarInt::writeSignedInt($out, ($recipe->getInputItemId() << 16) | $recipe->getInputItemMeta());
			self::writeVector($out, $recipe->getOutputs(), static function(ByteBufferWriter $out, MaterialReducerRecipeOutput $output) : void{
				VarInt::writeSignedInt($out, $output->getItemId());
				VarInt::writeSignedInt($out, $output->getCount());
			});
		});
		CommonTypes::putBool($out, $this->cleanRecipes);
	}

	public function handle(PacketHandlerInterface $handler) : bool{
		return $handler->handleCraftingData($this);
	}
}
