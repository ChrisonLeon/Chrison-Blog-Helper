#!/usr/bin/env python3
"""Select a free, reserved-range IPv4 loopback port without stopping any service."""
import random
import re
import socket
import subprocess
import sys

FIRST, LAST = 18100, 18199

def choose_port(candidates, published=()):
    for port in candidates:
        if any(start <= port <= end for start, end in published):
            continue
        try:
            with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as probe:
                probe.bind(("127.0.0.1", port))
                probe.listen(1)
            return port
        except OSError:
            continue
    raise RuntimeError(f"No free local verification port in {FIRST}-{LAST}")

def main():
    # Respect ports published by Docker even if its host listener is not visible.
    mappings = subprocess.check_output(
        ["docker", "ps", "--format", "{{.Ports}}"], text=True
    )
    published = [
        (int(start), int(end or start))
        for start, end in re.findall(r":(\d+)(?:-(\d+))?->", mappings)
    ]
    candidates = list(range(FIRST, LAST + 1))
    random.SystemRandom().shuffle(candidates)
    try:
        print(choose_port(candidates, published))
    except RuntimeError as exc:
        print(str(exc), file=sys.stderr)
        return 1
    return 0

if __name__ == "__main__":
    sys.exit(main())
