# Bedrock 1.26.70 protocol migration

Target game version: **1.26.70**  
Target network protocol: **2259**

Todium must implement the protocol from the official PocketMine-MP / BedrockProtocol source and Mojang's versioned protocol schema. Third-party PocketMine forks are not implementation dependencies or code sources.

## Implemented in this branch

- A more-specific Composer PSR-4 mapping for `pocketmine\\network\\mcpe\\protocol\\`, intended to let Todium override upstream BedrockProtocol classes while retaining the PocketMine namespace.
- Protocol metadata set to 1.26.70 / 2259 in the local `ProtocolInfo`.
- Constants for the seven packet IDs added by the 1.26.70 schema (361-367).
- `NetworkSettingsPacket` includes the trailing SCTP recovery profile byte after the client throttle scalar, with values Default=0, Fast=1 and Balanced=2.
- A metadata test covering the protocol version, new packet IDs and default SCTP profile.

**Important:** these are partial compatibility changes, not proof of 1.26.70 client compatibility. The existing upstream packet registry and most packet serializers are still from the older protocol.

## Complete protocol change inventory

### Seven added packet types

| Packet | ID | Direction / purpose |
|---|---:|---|
| `ChatPacket` | 361 | Client chat relayed with Mojang Managed Chat signature data |
| `ServerboundRequestOnlineMusicPlaybackPacket` | 362 | Client request for online music playback |
| `ClientboundOnlineMusicPlaybackResponsePacket` | 363 | Server response to online music playback request |
| `PlayerToggleArmorVisibilityRequestPacket` | 364 | Client request to toggle armor visibility |
| `ClientboundMusicPlaybackFailurePacket` | 365 | Server reports online music playback failure |
| `VirtualContainerOpenPacket` | 366 | Server opens a script-owned virtual inventory and sends initial slots |
| `VirtualContainerClosePacket` | 367 | Coordinates close/confirmation of a virtual container session |

### Two removed packet types

- `AddVolumeEntityPacket` (166)
- `RemoveVolumeEntityPacket` (167)

Their constants, serializers and packet-pool registrations must be removed consistently; merely leaving their IDs unused is insufficient.

### Twenty-six changed packet types

1. `AddActorPacket` — `PassengerOfBlockArguments` adds `BlockType` (uint64) and `PackUUID` (mce::UUID).
2. `AddPlayerPacket` — same `PassengerOfBlockArguments` change.
3. `ClientboundAttributeLayerSyncPacket` — supports string attribute data.
4. `ClientboundDataStorePacket` — data-store wire structure changed.
5. `ClientboundPlayAudioContentPacket` — audio content structure changed.
6. `CommandBlockUpdatePacket` — adds `Last Output Is Raw Message`.
7. `CommandOutputPacket` — `CommandOutputMessage` adds optional raw-message payload.
8. `CommandRequestPacket` — command request structure changed.
9. `ContainerRegistryCleanupPacket` — registry cleanup structure changed.
10. `DisconnectPacket` — disconnect reason enum gains values 151-159.
11. `InventoryContentPacket` — inventory content structure changed.
12. `InventorySlotPacket` — inventory slot structure changed.
13. `InventoryTransactionPacket` — transaction structure changed.
14. `ItemStackRequestPacket` — craft action/enums and request structures changed; `CraftDiscPress` replaces `CraftReservedAction`.
15. `ItemStackResponsePacket` — response structures changed.
16. `NetworkSettingsPacket` — adds trailing SCTP recovery profile byte.
17. `PlayerActionPacket` — `SwapOffhand` replaces `InternalUpdate`.
18. `PlayerAuthInputPacket` — input/action enums and fields changed, including `GamePadAndMouse`.
19. `PlaySoundPacket` — adds start delay and attach options.
20. `ResourcePackStackPacket` — editor-pack boolean becomes editor-pack-types byte.
21. `ServerboundDataStorePacket` — data-store wire structure changed.
22. `SetPassengerOfBlockPacket` — passenger block arguments gain block type and pack UUID.
23. `StartGamePacket` — server join configuration adds optional managed-chat information.
24. `StructureBlockUpdatePacket` — adds `KeepStructureVoid`.
25. `TextPacket` — message-and-params adds queue flag.
26. `TransferPacket` — adds server transfer settings.

Supporting enums and types also need updating, including `ContainerEnumName` values 67-71, `InputMode`, `DisconnectFailReason`, and virtual-container types.

## Remaining implementation and verification

- [ ] Implement all seven new packet classes from the Mojang 1.26.70 schema, including supporting types and exact field order.
- [ ] Override and update the packet pool: register all seven new packet classes and stop registering the two removed packet classes.
- [ ] Update every changed packet and supporting serializer listed above.
- [ ] Update enums and all affected packet/type mappings.
- [ ] Update first-party Bedrock data, block palettes, item mappings and upgrade schemas to the 1.26.70 data release. Do not substitute assets from third-party forks.
- [ ] Verify Composer autoload precedence for the more-specific protocol namespace, including optimized/classmap-authoritative autoloading used by the server build.
- [ ] Add encode/decode round-trip tests and malformed-packet tests for every changed/new packet.
- [ ] Run PHPUnit, PHPStan and code generation.
- [ ] Test real client login, resource-pack negotiation, world start, inventory interactions, chat and disconnect against Bedrock 1.26.70/1.26.71 clients.

Do not advertise full 1.26.70 support until all required items are implemented and verified. Behavior Pack work remains deferred until this protocol migration is complete.
