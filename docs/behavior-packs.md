# Todium Behavior Packs

Todium's Behavior Pack support is being implemented as a native server subsystem.
The implementation is independent of third-party PocketMine forks.

## Current implementation

- A strict parser for Bedrock manifest format version 2.
- Validation of pack header metadata, UUIDs, three-part versions and module types.
- Parsing of data, script and resources modules.
- Validation of script module entry points.
- Parsing of pack dependencies.
- A dedicated `todium\\behaviorpack\\manifest` namespace, loaded by Composer.

The manifest parser validates metadata only. It does not yet execute scripts, register
custom blocks or items, load entity definitions, or claim compatibility with the full
Bedrock Script API.

## Planned implementation sequence

1. Pack discovery, safe directory/archive handling and manifest diagnostics.
2. Dependency resolution, version matching and deterministic load ordering.
3. Per-world pack activation and persistence of enabled pack identifiers.
4. A JavaScript runtime isolated from the PHP server process, with execution limits.
5. A versioned `@minecraft/server` compatibility layer, implemented API by API.
6. Data-driven entities, components, items, blocks, recipes and events where supported
   by the server's network and world model.
7. Protocol 2259 updates for Bedrock 1.26.70, verified against Mojang's protocol
   documentation and packet tests.

## Security requirements

Behavior Pack code must never receive unrestricted PHP, filesystem, network or process
access. Script execution must use a sandbox with bounded execution time, memory limits,
controlled host APIs and a clear shutdown lifecycle. Pack paths must be normalized and
must not allow traversal outside the selected pack directory.
