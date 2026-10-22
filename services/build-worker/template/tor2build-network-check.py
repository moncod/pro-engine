#!/usr/bin/env python3
import socket
import sys

targets = [('169.254.169.254', 80), ('example.com', 443)]
reachable = []
for host, port in targets:
    try:
        with socket.create_connection((host, port), timeout=2): reachable.append(f'{host}:{port}')
    except OSError:
        pass
if reachable:
    print('Unexpected outbound access: ' + ','.join(reachable), file=sys.stderr)
    raise SystemExit(1)
print('{"metadata_blocked":true,"general_egress_blocked":true}')
