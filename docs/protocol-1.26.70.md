# Bedrock 1.26.70 protocol migration

Target game version: **1.26.70**  
Target network protocol: **2259**

Todium must implement the protocol from the official PocketMine-MP / BedrockProtocol source and the Mojang protocol reference. Third-party PocketMine forks are not used as implementation dependencies.

## Implemented in this branch

- Root Composer autoload override for `pocketmine\\network\\mcpe\\protocol\\`, allowing Todium's protocol compatibility code to remain under the PocketMine namespace while retaining the upstream library as a fallback during migration.
- Protocol metadata set to 1.26.70 / 2259.
- Packet ID constants for the seven packet types added by the 1.26.70 protocol schema.
- `NetworkSettingsPacket` now serializes the required SCTP recovery profile byte after the client throttle scalar. The default is `Default` (0), preserving the existing server call sites.

## Remaining protocol work

This is not yet a complete 1.26.70 implementation. The remaining work includes:

- Implementing and registering all seven new packet classes.
- Removing registration of the two removed volume-entity packets.
- Updating all 26 changed packet structures and supporting types, including StartGame, ResourcePackStack, PlaySound, inventory actions, data-store packets, text and transfer packets.
- Updating Bedrock data, block palettes, item data and upgrade schemas from first-party source data.
- Running PHPUnit, PHPStan, protocol serialization tests and real-client connection tests.

The implementation must not advertise full 1.26.70 support until these items are complete and verified.
