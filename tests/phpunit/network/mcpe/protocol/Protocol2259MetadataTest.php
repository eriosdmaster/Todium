<?php

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol;

use PHPUnit\Framework\TestCase;

final class Protocol2259MetadataTest extends TestCase{

	public function testTargetProtocolMetadata() : void{
		self::assertSame(2259, ProtocolInfo::CURRENT_PROTOCOL);
		self::assertSame("v26.70", ProtocolInfo::MINECRAFT_VERSION);
		self::assertSame("1.26.70", ProtocolInfo::MINECRAFT_VERSION_NETWORK);
	}

	public function testNewPacketIds() : void{
		self::assertSame(0x169, ProtocolInfo::CHAT_PACKET);
		self::assertSame(0x16a, ProtocolInfo::SERVERBOUND_REQUEST_ONLINE_MUSIC_PLAYBACK_PACKET);
		self::assertSame(0x16b, ProtocolInfo::CLIENTBOUND_ONLINE_MUSIC_PLAYBACK_RESPONSE_PACKET);
		self::assertSame(0x16c, ProtocolInfo::PLAYER_TOGGLE_ARMOR_VISIBILITY_REQUEST_PACKET);
		self::assertSame(0x16d, ProtocolInfo::CLIENTBOUND_MUSIC_PLAYBACK_FAILURE_PACKET);
		self::assertSame(0x16e, ProtocolInfo::VIRTUAL_CONTAINER_OPEN_PACKET);
		self::assertSame(0x16f, ProtocolInfo::VIRTUAL_CONTAINER_CLOSE_PACKET);
	}

	public function testNetworkSettingsSctpProfileDefaultsToDefault() : void{
		$packet = NetworkSettingsPacket::create(256, NetworkSettingsPacket::COMPRESS_EVERYTHING, false, 0, 0.0);
		self::assertSame(NetworkSettingsPacket::SCTP_RECOVERY_PROFILE_DEFAULT, $packet->getSctpRecoveryProfile());
	}
	public function testNetworkSettingsRejectsUnknownSctpProfile() : void{
		$this->expectException(\\InvalidArgumentException::class);
		NetworkSettingsPacket::create(256, NetworkSettingsPacket::COMPRESS_EVERYTHING, false, 0, 0.0, 3);
	}

}
