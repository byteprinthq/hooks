# A receiver for Hooks. HOOKS_KEY is the key you saw once when you added the address.
import hashlib
import hmac
import json
import os
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

KEY = os.environ["HOOKS_KEY"].encode()


def fits(sent, body, header):
    if not (sent.isascii() and sent.isdigit()) or abs(time.time() - int(sent)) > 300:
        return False
    ours = "sha256=" + hmac.new(KEY, sent.encode() + b"." + body, hashlib.sha256).hexdigest()
    return any(hmac.compare_digest(ours.encode(), one.strip().encode()) for one in header.split(","))


class Receiver(BaseHTTPRequestHandler):
    def do_POST(self):
        body = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        good = fits(self.headers.get("X-Hooks-Time", ""), body, self.headers.get("X-Hooks-Signature", ""))
        if good:
            message = json.loads(body)
            # Remember message["id"] for a day and stop here when you know it already: a message can come twice.
            print(message["id"], message["kind"], flush=True)
        self.send_response(204 if good else 401)
        self.end_headers()


ThreadingHTTPServer(("", 8080), Receiver).serve_forever()
