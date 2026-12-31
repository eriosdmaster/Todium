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

/**
 * An environment attribute whose value eases between two values over time, driven by a noise function
 * (Mojang's NoiseTransitionAttributeData).
 */
final class AttributeEnvironmentNoiseTransition extends EnvironmentAttributePayload{

	public const ID = 2;

	public function __construct(
		private AttributeValue $fromAttribute,
		private AttributeValue $toAttribute,
		private AttributeNoiseTransitionSettings $settings,
	){}

	public function getTypeId() : int{
		return self::ID;
	}

	public function getFromAttribute() : AttributeValue{ return $this->fromAttribute; }

	public function getToAttribute() : AttributeValue{ return $this->toAttribute; }

	public function getSettings() : AttributeNoiseTransitionSettings{ return $this->settings; }

	public static function read(ByteBufferReader $in) : self{
		return new self(
			AttributeValue::read($in),
			AttributeValue::read($in),
			AttributeNoiseTransitionSettings::read($in),
		);
	}

	public function write(ByteBufferWriter $out) : void{
		$this->fromAttribute->write($out);
		$this->toAttribute->write($out);
		$this->settings->write($out);
	}
}
