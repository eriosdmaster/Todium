# Todium schema check plugin

A development plugin that encodes the packets Todium builds from the real `bedrock-data` files
during login (biome definitions, actor identifiers, crafting data, item registry, available
commands, network settings) and decodes them with the packet schemas published by Mojang for the
target version. A packet is reported as `OK` only when the schema decoder consumes every byte.

It complements `packages/bedrock-protocol/tests/phpunit/SchemaRoundTripTest.php`, which checks
every packet class with generated sample values, by checking the packets the server really sends.

## Usage

1. Check out [Mojang/bedrock-protocol-docs](https://github.com/Mojang/bedrock-protocol-docs) at the
   tag of the target Minecraft version (for 1.26.70 that is `v1.26.70`) and point
   `MOJANG_PROTOCOL_DOCS` at its `json/` directory. The schemas are licensed by Mojang and are not
   distributed with Todium.
2. Build the plugin:

   ```sh
   php -d phar.readonly=0 -r '$p = new Phar("TodiumCheck.phar"); $p->buildFromDirectory("tools/todium-schema-check"); $p->setStub($p->createDefaultStub("plugin.yml"));'
   ```

3. Put `TodiumCheck.phar` in the plugins folder of a test server and start the server with a data
   folder that permits development builds (`settings.enable-dev-builds: true`). The plugin writes
   the report to `schema-check.txt` in the data folder (or the file named by
   `TODIUM_SCHEMA_CHECK_REPORT`) and shuts the server down.
