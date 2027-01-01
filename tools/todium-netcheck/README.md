# Todium network check

`netcheck.php` boots the real server from this source tree and talks to it over UDP the way a Bedrock client starts
a connection (RakNet handshake, `RequestNetworkSettingsPacket`, first game packets). It then checks that Todium's
connection diagnostics appear in the server log and that the packets the server sends back decode with the real
packet classes — and, when Mojang's schemas are available, with the schemas too.

No player logs in: the check stops where a real client would send its `LoginPacket`.

## Usage

Run it with the PocketMine PHP binary (it needs the `pmmpthread`, `encoding` and `sockets` extensions):

```
php tools/todium-netcheck/netcheck.php [--php=/path/to/php] [--port=19199] [--data=/tmp/todium-netcheck-data] [--docs=/path/to/bedrock-protocol-docs/json]
```

| Option | Meaning |
|---|---|
| `--php` | binary used to start the server (default: the binary running this script) |
| `--port` | IPv4 port of the test server (default 19199; the IPv6 port is the next one) |
| `--data` | data folder of the test server, reused between runs |
| `--docs` | `json/` directory of a [Mojang/bedrock-protocol-docs](https://github.com/Mojang/bedrock-protocol-docs) checkout for the target version; also read from `MOJANG_PROTOCOL_DOCS` |

The exit code is 0 when every check passes and 1 otherwise. The complete server output is written to
`<data>/netcheck-server.log`. Port 19132 stays free: nothing touches a server that may already be running.

## Scenarios

1. A client announcing protocol 1001 (Minecraft 1.26.30) receives `PlayStatusPacket` with `LOGIN_FAILED_CLIENT`,
   and the log carries the warning that names both protocols.
2. A client announcing protocol 2259 receives `NetworkSettingsPacket`.
3. A `LoginPacket` reduced to its header is rejected; the log names the packet, its ID and its size.
4. A packet with an unknown ID is rejected; the log names the ID.
5. The `todium` command answers on the real console.

Details and the rationale behind the diagnostics are in `docs/todium/03-melhorias-todium.md`.
