#!/usr/bin/env python3
"""Test-only loopback SMTPS sink. Not a relay, not a production service."""
import argparse
import base64
import email
import email.policy
import json
import os
import re
import socket
import ssl
from pathlib import Path


def stage(receipt, name):
    # Only fixed diagnostic codes, never commands, addresses or exception details.
    with receipt.with_suffix(".trace").open("a", encoding="ascii") as out:
        out.write(name + "\n")


def serve_connection(conn, mode, receipt):
    conn.settimeout(5)
    reader = conn.makefile("rb")
    write = conn.sendall
    authenticated = False
    sender = recipient = None
    write(b"220 abm-synthetic.test ESMTP\r\n")
    while True:
        line = reader.readline(8193)
        if not line or len(line) > 8192:
            return
        command = line.rstrip(b"\r\n")
        upper = command.upper()
        if upper.startswith(b"EHLO "):
            write(b"250-abm-synthetic.test\r\n250-AUTH PLAIN\r\n250 8BITMIME\r\n")
        elif upper.startswith(b"AUTH PLAIN "):
            try:
                credentials = base64.b64decode(command.split(b" ", 2)[2], validate=True)
                # RFC 4616 permits an empty or matching authorization identity.
                # Python's client uses the first form; Symfony uses the second.
                authenticated = credentials in (
                    b"\x00synthetic-user\x00synthetic-password",
                    b"synthetic-user\x00synthetic-user\x00synthetic-password",
                )
            except ValueError:
                authenticated = False
            stage(receipt, "auth_accepted" if authenticated else "auth_rejected")
            write(b"235 2.7.0 Authenticated\r\n" if authenticated else b"535 5.7.8 Rejected\r\n")
        elif upper.startswith(b"MAIL FROM:"):
            if not authenticated or re.fullmatch(rb"MAIL FROM:<alerts@example\.test>(?: .*)?", command, re.I) is None:
                write(b"550 5.7.1 Synthetic sender required\r\n")
                continue
            stage(receipt, "sender_accepted")
            sender = "alerts@example.test"
            recipient = None
            write(b"250 2.1.0 OK\r\n")
        elif upper.startswith(b"RCPT TO:"):
            if sender is None or recipient is not None or re.fullmatch(rb"RCPT TO:<admin@example\.test>(?: .*)?", command, re.I) is None:
                write(b"550 5.7.1 Synthetic recipient required\r\n")
                continue
            stage(receipt, "recipient_accepted")
            recipient = "admin@example.test"
            write(b"250 2.1.5 OK\r\n")
        elif upper == b"DATA" and recipient:
            write(b"354 End with dot line\r\n")
            data = bytearray()
            while True:
                part = reader.readline(8193)
                if not part or len(part) > 8192 or len(data) > 65536:
                    return
                if part == b".\r\n":
                    break
                if part.startswith(b".."):
                    part = part[1:]
                data.extend(part)
            message = email.message_from_bytes(bytes(data), policy=email.policy.default)
            body = message.get_body(preferencelist=("plain",))
            record = dict(sender=sender, recipient=recipient, authenticated=authenticated,
                          tls=conn.version(), message_id=str(message["Message-ID"]),
                          subject=str(message["Subject"]),
                          body=body.get_content() if body else "")
            # Persist before acknowledgment to create a real ambiguous DATA handoff.
            with receipt.open("a", encoding="utf-8") as output:
                output.write(json.dumps(record, ensure_ascii=False) + "\n")
                output.flush()
                os.fsync(output.fileno())
            stage(receipt, "data_persisted")
            if mode == "drop-after-data":
                stage(receipt, "data_ack_dropped")
                return
            sender = recipient = None
            write(b"250 2.0.0 Synthetic accepted\r\n")
            stage(receipt, "data_ack_sent")
        elif upper == b"RSET":
            sender = recipient = None
            write(b"250 2.0.0 OK\r\n")
        elif upper == b"NOOP":
            write(b"250 2.0.0 OK\r\n")
        elif upper == b"QUIT":
            write(b"221 2.0.0 Bye\r\n")
            return
        else:
            write(b"500 5.5.1 Unsupported synthetic command\r\n")


def main():
    args = argparse.ArgumentParser()
    args.add_argument("--certificate", type=Path, required=True)
    args.add_argument("--key", type=Path, required=True)
    args.add_argument("--ready", type=Path, required=True)
    args.add_argument("--receipt", type=Path, required=True)
    args.add_argument("--mode", choices=("accept", "drop-after-data"), required=True)
    cfg = args.parse_args()
    os.umask(0o077)
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    tls.minimum_version = ssl.TLSVersion.TLSv1_2
    tls.load_cert_chain(cfg.certificate, cfg.key)
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as listener:
        listener.bind(("127.0.0.1", 0))
        listener.listen(4)
        ready_tmp = cfg.ready.with_suffix(".tmp")
        ready_tmp.write_text(str(listener.getsockname()[1]), encoding="ascii")
        os.replace(ready_tmp, cfg.ready)
        while True:
            client, address = listener.accept()
            with client:
                if address[0] != "127.0.0.1":
                    continue
                try:
                    client.settimeout(5)
                    with tls.wrap_socket(client, server_side=True) as conn:
                        stage(cfg.receipt, "tls_connected")
                        serve_connection(conn, cfg.mode, cfg.receipt)
                except ssl.SSLError:
                    stage(cfg.receipt, "tls_rejected")
                    continue
                except (OSError, ValueError):
                    # Deliberate TLS/transport failures are tested client-side.
                    # Never log raw payload, credentials or exception text.
                    continue


if __name__ == "__main__":
    main()
