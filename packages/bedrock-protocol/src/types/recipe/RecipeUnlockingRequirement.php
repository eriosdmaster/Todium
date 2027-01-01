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

namespace pocketmine\network\mcpe\protocol\types\recipe;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function count;
use function in_array;

final class RecipeUnlockingRequirement{

	public const CONTEXT_NONE = 0;
	public const CONTEXT_ALWAYS_UNLOCKED = 1;
	public const CONTEXT_PLAYER_IN_WATER = 2;
	public const CONTEXT_PLAYER_HAS_MANY_ITEMS = 3;

	/**
	 * @param RecipeIngredient[]|null $unlockingIngredients
	 * @param int|null                $unlockingContext @see self::CONTEXT_*, derived from the ingredients when null
	 * @phpstan-param list<RecipeIngredient>|null $unlockingIngredients
	 * @phpstan-param self::CONTEXT_*|null $unlockingContext
	 */
	public function __construct(
		private ?array $unlockingIngredients,
		private ?int $unlockingContext = null
	){}

	/**
	 * @return RecipeIngredient[]|null
	 * @phpstan-return list<RecipeIngredient>|null
	 */
	public function getUnlockingIngredients() : ?array{ return $this->unlockingIngredients; }

	/** @return self::CONTEXT_* */
	public function getUnlockingContext() : int{
		return $this->unlockingContext ?? ($this->unlockingIngredients === null ? self::CONTEXT_ALWAYS_UNLOCKED : self::CONTEXT_NONE);
	}

	public static function read(ByteBufferReader $in) : self{
		//since Bedrock 1.26.40 this is an unlocking context enum followed by an optional list of ingredients
		$unlockingContext = VarInt::readSignedInt($in);
		if(!in_array($unlockingContext, [self::CONTEXT_NONE, self::CONTEXT_ALWAYS_UNLOCKED, self::CONTEXT_PLAYER_IN_WATER, self::CONTEXT_PLAYER_HAS_MANY_ITEMS], true)){
			throw new PacketDecodeException("Unknown recipe unlocking context $unlockingContext");
		}
		$unlockingIngredients = CommonTypes::readOptional($in, static function(ByteBufferReader $in) : array{
			$ingredients = [];
			$count = VarInt::readUnsignedInt($in);
			if($count > $in->getUnreadLength()){
				throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " unlocking ingredients, got $count");
			}
			for($i = 0; $i < $count; ++$i){
				$ingredients[] = CommonTypes::getRecipeIngredient($in);
			}
			return $ingredients;
		});
		return new self($unlockingIngredients, $unlockingContext);
	}

	public function write(ByteBufferWriter $out) : void{
		VarInt::writeSignedInt($out, $this->getUnlockingContext());
		CommonTypes::writeOptional($out, $this->unlockingIngredients, static function(ByteBufferWriter $out, array $unlockingIngredients) : void{
			VarInt::writeUnsignedInt($out, count($unlockingIngredients));
			foreach($unlockingIngredients as $ingredient){
				CommonTypes::putRecipeIngredient($out, $ingredient);
			}
		});
	}
}
