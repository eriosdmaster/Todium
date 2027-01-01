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
 * Options for the loading screen shown during a server-to-server transfer (TransferPacket).
 * Fields not set use the client's defaults. Serialized since Bedrock 1.26.70.
 */
final class ServerTransferSettings{

	/**
	 * @param string|null $titleText           when null, the title is not sent
	 * @param bool|null   $titleVisible
	 * @param string|null $bodyText
	 * @param bool|null   $bodyVisible
	 * @param string|null $cancelButtonText
	 * @param bool|null   $cancelButtonVisible
	 */
	public function __construct(
		private ?string $titleText,
		private ?bool $titleVisible,
		private ?string $bodyText,
		private ?bool $bodyVisible,
		private ?string $cancelButtonText,
		private ?bool $cancelButtonVisible,
		private float $cancelButtonDelaySeconds = 0.0
	){}

	public function getTitleText() : ?string{ return $this->titleText; }

	public function getTitleVisible() : ?bool{ return $this->titleVisible; }

	public function getBodyText() : ?string{ return $this->bodyText; }

	public function getBodyVisible() : ?bool{ return $this->bodyVisible; }

	public function getCancelButtonText() : ?string{ return $this->cancelButtonText; }

	public function getCancelButtonVisible() : ?bool{ return $this->cancelButtonVisible; }

	public function getCancelButtonDelaySeconds() : float{ return $this->cancelButtonDelaySeconds; }
}
