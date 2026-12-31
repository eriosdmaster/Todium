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

/**
 * Values of the "SCTP Recovery Profile" field of NetworkSettingsPacket (added in Bedrock 1.26.70).
 * Binary values differ from the declaration order.
 */
final class SctpRecoveryProfile{
	public const DEFAULT = 0;
	public const FAST = 1;
	public const BALANCED = 2;
}
