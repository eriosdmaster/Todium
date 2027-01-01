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

namespace pocketmine\network\mcpe\protocol\types\inventory\stackrequest;

use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use function count;

final class ItemStackRequest{
	/**
	 * @param ItemStackRequestAction[] $actions
	 * @param string[]                 $filterStrings
	 * @phpstan-param list<string> $filterStrings
	 */
	public function __construct(
		private int $requestId,
		private array $actions,
		private array $filterStrings,
		private int $filterStringCause
	){}

	public function getRequestId() : int{ return $this->requestId; }

	/** @return ItemStackRequestAction[] */
	public function getActions() : array{ return $this->actions; }

	/**
	 * @return string[]
	 * @phpstan-return list<string>
	 */
	public function getFilterStrings() : array{ return $this->filterStrings; }

	public function getFilterStringCause() : int{ return $this->filterStringCause; }

	/**
	 * Position of each action type in the tagged variant that wraps every action of a request,
	 * indexed by ItemStackRequestActionType. The order is the one documented by Mojang for 1.26.70.
	 */
	public const ACTION_VARIANTS = [
		ItemStackRequestActionType::TAKE => 0,
		ItemStackRequestActionType::PLACE => 1,
		ItemStackRequestActionType::SWAP => 2,
		ItemStackRequestActionType::DROP => 3,
		ItemStackRequestActionType::DESTROY => 4,
		ItemStackRequestActionType::CRAFTING_CONSUME_INPUT => 5,
		ItemStackRequestActionType::CRAFTING_CREATE_SPECIFIC_RESULT => 6,
		ItemStackRequestActionType::LAB_TABLE_COMBINE => 7,
		ItemStackRequestActionType::BEACON_PAYMENT => 8,
		ItemStackRequestActionType::MINE_BLOCK => 9,
		ItemStackRequestActionType::CRAFTING_RECIPE => 10,
		ItemStackRequestActionType::CRAFTING_RECIPE_AUTO => 11,
		ItemStackRequestActionType::CREATIVE_CREATE => 12,
		ItemStackRequestActionType::CRAFTING_RECIPE_OPTIONAL => 13,
		ItemStackRequestActionType::CRAFTING_GRINDSTONE => 14,
		ItemStackRequestActionType::CRAFTING_LOOM => 15,
		ItemStackRequestActionType::CRAFTING_DISC_PRESS => 16,
		ItemStackRequestActionType::CRAFTING_NON_IMPLEMENTED_DEPRECATED_ASK_TY_LAING => 17,
		ItemStackRequestActionType::CRAFTING_RESULTS_DEPRECATED_ASK_TY_LAING => 18
	];

	/**
	 * @throws DataDecodeException
	 * @throws PacketDecodeException
	 */
	private static function readAction(ByteBufferReader $in, int $typeId) : ItemStackRequestAction{
		return match($typeId){
			TakeStackRequestAction::ID => TakeStackRequestAction::read($in),
			PlaceStackRequestAction::ID => PlaceStackRequestAction::read($in),
			SwapStackRequestAction::ID => SwapStackRequestAction::read($in),
			DropStackRequestAction::ID => DropStackRequestAction::read($in),
			DestroyStackRequestAction::ID => DestroyStackRequestAction::read($in),
			CraftingConsumeInputStackRequestAction::ID => CraftingConsumeInputStackRequestAction::read($in),
			CraftingCreateSpecificResultStackRequestAction::ID => CraftingCreateSpecificResultStackRequestAction::read($in),
			LabTableCombineStackRequestAction::ID => LabTableCombineStackRequestAction::read($in),
			BeaconPaymentStackRequestAction::ID => BeaconPaymentStackRequestAction::read($in),
			MineBlockStackRequestAction::ID => MineBlockStackRequestAction::read($in),
			CraftRecipeStackRequestAction::ID => CraftRecipeStackRequestAction::read($in),
			CraftRecipeAutoStackRequestAction::ID => CraftRecipeAutoStackRequestAction::read($in),
			CreativeCreateStackRequestAction::ID => CreativeCreateStackRequestAction::read($in),
			CraftRecipeOptionalStackRequestAction::ID => CraftRecipeOptionalStackRequestAction::read($in),
			GrindstoneStackRequestAction::ID => GrindstoneStackRequestAction::read($in),
			LoomStackRequestAction::ID => LoomStackRequestAction::read($in),
			CraftDiscPressStackRequestAction::ID => CraftDiscPressStackRequestAction::read($in),
			DeprecatedCraftingNonImplementedStackRequestAction::ID => DeprecatedCraftingNonImplementedStackRequestAction::read($in),
			DeprecatedCraftingResultsStackRequestAction::ID => DeprecatedCraftingResultsStackRequestAction::read($in),
			default => throw new PacketDecodeException("Unhandled item stack request action type $typeId")
		};
	}

	/**
	 * @throws DataDecodeException
	 * @throws PacketDecodeException
	 */
	public static function read(ByteBufferReader $in) : self{
		$requestId = CommonTypes::readItemStackRequestId($in);
		$actionCount = VarInt::readUnsignedInt($in);
		if($actionCount > $in->getUnreadLength()){
			throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " actions, got $actionCount");
		}
		$actions = [];
		for($i = 0; $i < $actionCount; ++$i){
			//since Bedrock 1.26.40 every action is a tagged variant: the control value selects the action type
			//by its position, and the action then repeats its type as the first field
			$variant = VarInt::readUnsignedInt($in);
			$typeId = Byte::readUnsigned($in);
			if(!isset(self::ACTION_VARIANTS[$typeId]) || self::ACTION_VARIANTS[$typeId] !== $variant){
				throw new PacketDecodeException("Item stack request action variant $variant does not match the action type $typeId");
			}
			$actions[] = self::readAction($in, $typeId);
		}
		$filterStrings = [];
		$stringCount = VarInt::readUnsignedInt($in);
		if($stringCount > $in->getUnreadLength()){
			throw new PacketDecodeException("Expected at most " . $in->getUnreadLength() . " strings to filter, got $stringCount");
		}
		for($i = 0; $i < $stringCount; ++$i){
			$filterStrings[] = CommonTypes::getString($in);
		}
		$filterStringCause = LE::readSignedInt($in);
		return new self($requestId, $actions, $filterStrings, $filterStringCause);
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function write(ByteBufferWriter $out) : void{
		CommonTypes::writeItemStackRequestId($out, $this->requestId);
		VarInt::writeUnsignedInt($out, count($this->actions));
		foreach($this->actions as $action){
			$typeId = $action->getTypeId();
			if(!isset(self::ACTION_VARIANTS[$typeId])){
				throw new \InvalidArgumentException("Unknown item stack request action type $typeId");
			}
			VarInt::writeUnsignedInt($out, self::ACTION_VARIANTS[$typeId]);
			Byte::writeUnsigned($out, $typeId);
			$action->write($out);
		}
		VarInt::writeUnsignedInt($out, count($this->filterStrings));
		foreach($this->filterStrings as $string){
			CommonTypes::putString($out, $string);
		}
		LE::writeSignedInt($out, $this->filterStringCause);
	}
}
