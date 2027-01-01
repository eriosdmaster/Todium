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

use Ramsey\Uuid\UuidInterface;

/**
 * Gatherings context carried by a TransferPacket so that the destination server can keep the
 * player in the same gathering. Serialized since Bedrock 1.26.40.
 */
final class GatheringsConfiguration{

	public function __construct(
		private UuidInterface $experienceId,
		private string $experienceName,
		private UuidInterface $worldId,
		private string $worldName,
		private string $creatorId,
		private UuidInterface $targetId,
		private string $scenarioId,
		private string $serverId
	){}

	public function getExperienceId() : UuidInterface{ return $this->experienceId; }

	public function getExperienceName() : string{ return $this->experienceName; }

	public function getWorldId() : UuidInterface{ return $this->worldId; }

	public function getWorldName() : string{ return $this->worldName; }

	public function getCreatorId() : string{ return $this->creatorId; }

	public function getTargetId() : UuidInterface{ return $this->targetId; }

	public function getScenarioId() : string{ return $this->scenarioId; }

	public function getServerId() : string{ return $this->serverId; }
}
