#!/usr/bin/env python3
"""Inspect GopherTunnel packet traces without modifying or decoding game state.

Accepted input format (one packet per line):
    read:<base64>
    write:<base64>

The payload must be captured at the decoded Bedrock packet layer, before
RakNet/WebSocket encryption or compression. The first unsigned VarInt is
reported as the packet ID; the remaining bytes are preserved verbatim.
"""
from __future__ import annotations

import argparse
import base64
import binascii
import json
import sys
from collections import Counter
from pathlib import Path


def read_varuint(data: bytes, offset: int = 0) -> tuple[int, int]:
    value = 0
    shift = 0
    while True:
        if offset >= len(data):
            raise ValueError("truncated packet ID VarInt")
        byte = data[offset]
        offset += 1
        value |= (byte & 0x7F) << shift
        if byte < 0x80:
            return value, offset
        shift += 7
        if shift >= 35:
            raise ValueError("packet ID VarInt exceeds 5 bytes")


def parse_trace(path: Path) -> tuple[list[dict], list[str]]:
    packets: list[dict] = []
    errors: list[str] = []
    for line_number, raw_line in enumerate(path.read_text(encoding="utf-8").splitlines(), 1):
        line = raw_line.strip()
        if not line or line.startswith("#"):
            continue
        direction, separator, encoded = line.partition(":")
        if not separator or direction not in {"read", "write"}:
            errors.append(f"line {line_number}: expected read:<base64> or write:<base64>")
            continue
        try:
            payload = base64.b64decode(encoded.strip(), validate=True)
            packet_id, payload_offset = read_varuint(payload)
        except (binascii.Error, ValueError) as exc:
            errors.append(f"line {line_number}: {exc}")
            continue
        packets.append({
            "line": line_number,
            "direction": direction,
            "packet_id": packet_id,
            "packet_id_hex": f"0x{packet_id:02x}",
            "payload_length": len(payload) - payload_offset,
            "raw_base64": base64.b64encode(payload).decode("ascii"),
            "payload_hex": payload[payload_offset:].hex(),
        })
    return packets, errors


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("trace", type=Path, help="GopherTunnel read:/write: base64 trace")
    parser.add_argument("-o", "--output", type=Path, help="write JSON report (default: stdout)")
    args = parser.parse_args()

    try:
        packets, errors = parse_trace(args.trace)
    except OSError as exc:
        parser.error(str(exc))
    counts = Counter((p["direction"], p["packet_id"]) for p in packets)
    report = {
        "format": "todium-gophertunnel-trace-report-v1",
        "source": args.trace.name,
        "packet_count": len(packets),
        "counts": [
            {"direction": direction, "packet_id": packet_id,
             "packet_id_hex": f"0x{packet_id:02x}", "count": count}
            for (direction, packet_id), count in sorted(counts.items())
        ],
        "packets": packets,
        "errors": errors,
        "limitations": [
            "This tool inventories packet IDs and preserves raw payload bytes; it does not infer packet schemas.",
            "Capture must occur after transport decryption/decompression and before packet decoding.",
            "A proxy trace is not equivalent to an instrumented vanilla BDS trace: direction, ordering, timing, and packet visibility may differ.",
            "Do not use this report alone to claim protocol compatibility."
        ]
    }
    rendered = json.dumps(report, indent=2, ensure_ascii=False) + "\n"
    if args.output:
        args.output.write_text(rendered, encoding="utf-8")
    else:
        sys.stdout.write(rendered)
    print(f"Parsed {len(packets)} packets; {len(errors)} malformed lines.", file=sys.stderr)
    return 1 if errors else 0


if __name__ == "__main__":
    raise SystemExit(main())
