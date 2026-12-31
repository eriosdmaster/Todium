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

namespace pocketmine\network\mcpe\protocol\types\skin;

use function is_int;
use function preg_replace;
use function strtolower;

/**
 * Values of the "PieceType" field of persona pieces and piece tint colors on the wire
 * since Bedrock 1.26.40. SkinData exposes piece types as strings; numeric strings are
 * written as they are and names are resolved with fromName().
 */
final class PersonaPieceType{

	public const UNKNOWN = 0;
	public const SKELETON = 1;
	public const BODY = 2;
	public const SKIN = 3;
	public const BOTTOM = 4;
	public const FEET = 5;
	public const DRESS = 6;
	public const TOP = 7;
	public const HIGH_PANTS = 8;
	public const HANDS = 9;
	public const OUTERWEAR = 10;
	public const FACIAL_HAIR = 11;
	public const MOUTH = 12;
	public const EYES = 13;
	public const HAIR = 14;
	public const HOOD = 15;
	public const BACK = 16;
	public const FACE_ACCESSORY = 17;
	public const HEAD = 18;
	public const LEGS = 19;
	public const LEFT_LEG = 20;
	public const RIGHT_LEG = 21;
	public const ARMS = 22;
	public const LEFT_ARM = 23;
	public const RIGHT_ARM = 24;
	public const CAPES = 25;
	public const CLASSIC_SKIN = 26;
	public const EMOTE = 27;
	public const COCO = 28;
	public const UNSUPPORTED = 29;

	private const NAMES = [
		self::UNKNOWN => "unknown",
		self::SKELETON => "skeleton",
		self::BODY => "body",
		self::SKIN => "skin",
		self::BOTTOM => "bottom",
		self::FEET => "feet",
		self::DRESS => "dress",
		self::TOP => "top",
		self::HIGH_PANTS => "high_pants",
		self::HANDS => "hands",
		self::OUTERWEAR => "outerwear",
		self::FACIAL_HAIR => "facial_hair",
		self::MOUTH => "mouth",
		self::EYES => "eyes",
		self::HAIR => "hair",
		self::HOOD => "hood",
		self::BACK => "back",
		self::FACE_ACCESSORY => "face_accessory",
		self::HEAD => "head",
		self::LEGS => "legs",
		self::LEFT_LEG => "left_leg",
		self::RIGHT_LEG => "right_leg",
		self::ARMS => "arms",
		self::LEFT_ARM => "left_arm",
		self::RIGHT_ARM => "right_arm",
		self::CAPES => "capes",
		self::CLASSIC_SKIN => "classic_skin",
		self::EMOTE => "emote",
		self::COCO => "coco",
		self::UNSUPPORTED => "unsupported"
	];

	private function __construct(){
		//NOOP
	}

	public static function toName(int $id) : string{
		return self::NAMES[$id] ?? (string) $id;
	}

	public static function fromName(string $name) : int{
		//underscores and other separators are ignored so that "facial_hair", "facialhair" and
		//"FacialHair" all resolve to the same value
		$normalized = (string) preg_replace('/[^a-z0-9]/', '', strtolower($name));
		foreach(self::NAMES as $id => $known){
			if((string) preg_replace('/[^a-z0-9]/', '', $known) === $normalized){
				return $id;
			}
		}
		return (string) (int) $name === $name ? (int) $name : self::UNKNOWN;
	}
}
