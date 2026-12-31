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

namespace pocketmine\network\mcpe\protocol\types;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

/**
 * Timing of an environment attribute transition (Mojang's TransitionSettingsData).
 *
 * @see AttributeEnvironmentTransition
 */
final class AttributeTransitionSettings{

	public function __construct(
		private int $totalTransitionTicks,
		private int $currentTransitionTicks,
		private int $easing,
		private string $clockName,
	){}

	public function getTotalTransitionTicks() : int{ return $this->totalTransitionTicks; }

	public function getCurrentTransitionTicks() : int{ return $this->currentTransitionTicks; }

	/**
	 * One of the AttributeTransitionEasing constants.
	 */
	public function getEasing() : int{ return $this->easing; }

	public function getClockName() : string{ return $this->clockName; }

	public static function read(ByteBufferReader $in) : self{
		return new self(
			LE::readUnsignedInt($in),
			LE::readUnsignedInt($in),
			VarInt::readSignedInt($in),
			CommonTypes::getString($in),
		);
	}

	public function write(ByteBufferWriter $out) : void{
		LE::writeUnsignedInt($out, $this->totalTransitionTicks);
		LE::writeUnsignedInt($out, $this->currentTransitionTicks);
		VarInt::writeSignedInt($out, $this->easing);
		CommonTypes::putString($out, $this->clockName);
	}
}
