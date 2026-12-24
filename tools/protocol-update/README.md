# Protocol update tooling

This directory contains first-party tooling for the Todium protocol migration.
It is not copied from Axolotl-PM or another PocketMine fork.

## GopherTunnel trace inventory

The official PMMP update guide permits packet traces produced by a proxy such as
GopherTunnel as an alternative to the Frida tracer. GopherTunnel traces use one
packet per line:

```text
read:<base64>
write:<base64>
```

Run the inventory tool with Python 3:

```sh
python3 tools/protocol-update/inspect-gophertunnel-trace.py packets.txt \
  --output packets-report.json
```

The report records direction, packet ID (unsigned VarInt), raw payload bytes,
and per-direction packet counts. It deliberately does not guess packet field
layouts. The capture must be taken at the decoded Bedrock packet layer, after
transport encryption/compression has been removed.

## What traces can and cannot provide

A GopherTunnel trace is useful for:
- confirming which packet IDs occur in a tested client/server session;
- retaining representative payloads for later decode/encode regression tests;
- comparing packet direction and payload changes between client versions;
- extracting packet-derived data only after the matching packet serializers
  have been implemented.

A proxy trace is not a complete replacement for a vanilla BDS instrumentation
trace. Proxy implementations can alter packet order, timing, or visibility.
A trace also cannot reveal packets that the test session never caused the
client or server to send.

## 1.26.70 migration source of truth

Use the Mojang protocol schemas pinned to tag
[`v1.26.70`](https://github.com/Mojang/bedrock-protocol-docs/tree/v1.26.70)
for packet IDs, field order, wire types, and enum values. Keep the upstream
PocketMine-MP / BedrockProtocol implementation as the code baseline.

## Implemented in Todium

The current development branch contains first-pass packet implementations for:
- `ServerboundRequestOnlineMusicPlaybackPacket` (0x16a);
- `PlayerToggleArmorVisibilityRequestPacket` (0x16c);
- `ChatPacket` (0x169), including `SignedChat` and optional `ChatFormatting`;
- `ClientboundOnlineMusicPlaybackResponsePacket` (0x16b);
- `ClientboundMusicPlaybackFailurePacket` (0x16d);
- `VirtualContainerOpenPacket` (0x16e);
- `VirtualContainerClosePacket` (0x16f).

These packets are registered in Todium's local PacketPool override and have
basic metadata, validation, and handler coverage. The online-music and virtual
container services are not implemented by the vanilla server API; requests
are safely accepted/ignored rather than pretending that playback or a virtual
inventory was created. Armor visibility is treated as a client-side display
preference and does not alter authoritative equipment.

This is a partial implementation, not full 1.26.70 support. In particular,
ChatPacket, online music response/failure, VirtualContainerOpen, the remaining
26 changed serializers, and the 1.26.70 data/upgrade schemas are still pending.

The migration still requires:
1. implementing and testing every remaining changed packet serializer;
2. updating PacketPool and PacketHandlerInterface plus all implementers;
3. removing obsolete packet registrations and references;
4. updating BedrockData and world/item upgrade data using reproducible sources;
5. running PHPUnit, PHPStan, and real 1.26.70 client integration tests.

The trace inspector is an analysis aid, not a protocol implementation and not
evidence that the server supports 1.26.70.
