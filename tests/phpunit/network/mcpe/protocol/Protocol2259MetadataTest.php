<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
 */

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol;

use PHPUnit\Framework\TestCase;

final class Protocol2259MetadataTest extends TestCase{

	public function testTargetProtocolMetadata() : void{
		self::assertEquals(2259, ProtocolInfo::CURRENT_PROTOCOL);
		self::assertEquals("v26.70", ProtocolInfo::MINECRAFT_VERSION);
		self::assertEquals("1.26.70", ProtocolInfo::MINECRAFT_VERSION_NETWORK);
	}

	public function testNewPacketIds() : void{
		self::assertEquals(0x161, ProtocolInfo::CLIENTBOUND_MATCHMAKING_STATE_PACKET);
		self::assertEquals(0x162, ProtocolInfo::SERVERBOUND_STONECUTTER_SET_RECIPE_PACKET);
		self::assertEquals(0x163, ProtocolInfo::CLIENTBOUND_STONECUTTER_SET_RECIPE_PACKET);
		self::assertEquals(0x164, ProtocolInfo::SERVERBOUND_MATCHMAKING_CANCEL_PACKET);
		self::assertEquals(0x165, ProtocolInfo::SET_PASSENGER_OF_BLOCK_PACKET);
		self::assertEquals(0x166, ProtocolInfo::SERVERBOUND_CURSOR_ITEM_DRAG_PACKET);
		self::assertEquals(0x167, ProtocolInfo::CLIENTBOUND_PLAY_AUDIO_CONTENT_PACKET);
		self::assertEquals(0x168, ProtocolInfo::SERVERBOUND_REGISTER_AUDIO_CONTENT_PACKET);
		self::assertEquals(0x169, ProtocolInfo::CHAT_PACKET);
		self::assertEquals(0x16a, ProtocolInfo::SERVERBOUND_REQUEST_ONLINE_MUSIC_PLAYBACK_PACKET);
		self::assertEquals(0x16b, ProtocolInfo::CLIENTBOUND_ONLINE_MUSIC_PLAYBACK_RESPONSE_PACKET);
		self::assertEquals(0x16c, ProtocolInfo::PLAYER_TOGGLE_ARMOR_VISIBILITY_REQUEST_PACKET);
		self::assertEquals(0x16d, ProtocolInfo::CLIENTBOUND_MUSIC_PLAYBACK_FAILURE_PACKET);
		self::assertEquals(0x16e, ProtocolInfo::VIRTUAL_CONTAINER_OPEN_PACKET);
		self::assertEquals(0x16f, ProtocolInfo::VIRTUAL_CONTAINER_CLOSE_PACKET);
	}

	public function testIntermediate12660PacketsAreRegistered() : void{
		$pool = new PacketPool();
		self::assertInstanceOf(ClientboundMatchmakingStatePacket::class, $pool->getPacketById(0x161));
		self::assertInstanceOf(ServerboundStonecutterSetRecipePacket::class, $pool->getPacketById(0x162));
		self::assertInstanceOf(ClientboundStonecutterSetRecipePacket::class, $pool->getPacketById(0x163));
		self::assertInstanceOf(ServerboundMatchmakingCancelPacket::class, $pool->getPacketById(0x164));
		self::assertInstanceOf(SetPassengerOfBlockPacket::class, $pool->getPacketById(0x165));
		self::assertInstanceOf(ServerboundCursorItemDragPacket::class, $pool->getPacketById(0x166));
		self::assertInstanceOf(ClientboundPlayAudioContentPacket::class, $pool->getPacketById(0x167));
		self::assertInstanceOf(ServerboundRegisterAudioContentPacket::class, $pool->getPacketById(0x168));
	}

	public function testNetworkSettingsSctpProfileDefaultsToDefault() : void{
		$packet = NetworkSettingsPacket::create(256, NetworkSettingsPacket::COMPRESS_EVERYTHING, false, 0, 0.0);
		self::assertEquals(NetworkSettingsPacket::SCTP_RECOVERY_PROFILE_DEFAULT, $packet->getSctpRecoveryProfile());
	}
	public function testNetworkSettingsRejectsUnknownSctpProfile() : void{
		$this->expectException(\InvalidArgumentException::class);
		NetworkSettingsPacket::create(256, NetworkSettingsPacket::COMPRESS_EVERYTHING, false, 0, 0.0, 3);
	}

	public function testNewServerboundPacketsAreRegistered() : void{
		$pool = new PacketPool();
		self::assertInstanceOf(
			ClientboundOnlineMusicPlaybackResponsePacket::class,
			$pool->getPacketById(ProtocolInfo::CLIENTBOUND_ONLINE_MUSIC_PLAYBACK_RESPONSE_PACKET)
		);
		self::assertInstanceOf(
			ClientboundMusicPlaybackFailurePacket::class,
			$pool->getPacketById(ProtocolInfo::CLIENTBOUND_MUSIC_PLAYBACK_FAILURE_PACKET)
		);
		self::assertInstanceOf(
			ServerboundRequestOnlineMusicPlaybackPacket::class,
			$pool->getPacketById(ProtocolInfo::SERVERBOUND_REQUEST_ONLINE_MUSIC_PLAYBACK_PACKET)
		);
		self::assertInstanceOf(
			PlayerToggleArmorVisibilityRequestPacket::class,
			$pool->getPacketById(ProtocolInfo::PLAYER_TOGGLE_ARMOR_VISIBILITY_REQUEST_PACKET)
		);
		self::assertInstanceOf(
			ChatPacket::class,
			$pool->getPacketById(ProtocolInfo::CHAT_PACKET)
		);
		self::assertInstanceOf(
			VirtualContainerOpenPacket::class,
			$pool->getPacketById(ProtocolInfo::VIRTUAL_CONTAINER_OPEN_PACKET)
		);
		self::assertInstanceOf(
			VirtualContainerClosePacket::class,
			$pool->getPacketById(ProtocolInfo::VIRTUAL_CONTAINER_CLOSE_PACKET)
		);
	}

	public function testOnlineMusicRequestValidatesSoundEventName() : void{
		$packet = ServerboundRequestOnlineMusicPlaybackPacket::create(42, "music.test");
		self::assertEquals(42, $packet->getRequestId());
		self::assertEquals("music.test", $packet->getSoundEventName());

		$this->expectException(\InvalidArgumentException::class);
		ServerboundRequestOnlineMusicPlaybackPacket::create(42, "");
	}

	public function testArmorVisibilityRequestStoresFlag() : void{
		self::assertTrue(PlayerToggleArmorVisibilityRequestPacket::create(true)->isHideArmor());
		self::assertFalse(PlayerToggleArmorVisibilityRequestPacket::create(false)->isHideArmor());
	}

	public function testVirtualContainerCloseValidatesAndStoresFields() : void{
		$packet = VirtualContainerClosePacket::create(
			123,
			VirtualContainerClosePacket::KIND_CLOSED,
			VirtualContainerClosePacket::CAUSE_USER_CLOSED
		);
		self::assertEquals(123, $packet->getSessionId());
		self::assertEquals(VirtualContainerClosePacket::KIND_CLOSED, $packet->getKind());
		self::assertEquals(VirtualContainerClosePacket::CAUSE_USER_CLOSED, $packet->getCause());
	}

	public function testVirtualContainerCloseRejectsInvalidSessionId() : void{
		$this->expectException(\InvalidArgumentException::class);
		VirtualContainerClosePacket::create(0, VirtualContainerClosePacket::KIND_REQUEST, VirtualContainerClosePacket::CAUSE_UNKNOWN);
	}
}
