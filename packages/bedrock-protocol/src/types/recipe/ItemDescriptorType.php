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

final class ItemDescriptorType{

	/** @deprecated No longer valid on the wire since Bedrock 1.26.40 */
	public const INT_ID_META = 1;
	public const MOLANG = 2;
	public const TAG = 3;
	/** Serialized as the "ItemName" descriptor (wire value 1) since Bedrock 1.26.40 */
	public const STRING_ID_META = 4;
	/** @deprecated No longer valid on the wire since Bedrock 1.26.40 */
	public const COMPLEX_ALIAS = 5;

	/** Descriptor type values used on the wire since Bedrock 1.26.40 */
	public const EMPTY = 0;
	public const ITEM_NAME = 1;
	public const ITEM_TAG = 3;
}
