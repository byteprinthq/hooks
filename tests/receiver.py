# receiver.py <cert> <key>: the far side for the tests. What it answers is in the path: /ok, /500, /slow ... Port 8081 tells what came: GET /, and /clear, /mode.
import json, ssl, sys, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

log, modes, lock = [], {}, threading.Lock()


class Face(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def log_message(self, *a):
        pass

    def answer(self, code, body=b'', heads=None):
        self.send_response(code)
        for name, value in ({'Content-Length': str(len(body)), 'Connection': 'close'} | (heads or {})).items():
            self.send_header(name, value)
        self.end_headers()
        self.wfile.write(body)

    def go(self):
        body = self.rfile.read(int(self.headers.get('Content-Length') or 0)).decode('utf8', 'replace')
        name = self.path.strip('/').split('/')[0].split('?')[0]
        with lock:
            log.append({'at': time.time(), 'host': self.headers.get('Host'), 'path': self.path, 'method': self.command, 'heads': {k.lower(): v for k, v in self.headers.items()}, 'body': body})
        mode = modes.get(name, name)
        if mode.isdigit():
            return self.answer(int(mode), b'no' if mode[0] != '2' else b'')
        if mode == 'later':  # busy, ask again in two minutes
            return self.answer(429, b'later', {'Retry-After': '120'})
        if mode == 'moved':
            return self.answer(302, b'', {'Location': 'https://hooks.example.net/ok/followed'})
        if mode == 'inward':
            return self.answer(302, b'', {'Location': 'http://169.254.169.254/latest/'})
        if mode == 'slow':
            time.sleep(5)
        if mode == 'dead':
            time.sleep(30)
        if mode == 'html':
            return self.answer(200, '<script>alert(1)</script>\x00\x1b[31m <b>\u202e'.encode() + b'\xff' + b'a' * 5000)
        if mode in ('big', 'drip'):
            self.send_response(200)
            self.send_header('Connection', 'close')
            self.end_headers()
            for _ in range(200 if mode == 'drip' else 4000):
                self.wfile.write(b'x' * (1 if mode == 'drip' else 65536))
                if mode == 'drip':
                    self.wfile.flush()
                    time.sleep(0.5)
            with lock:
                log.append({'path': '/whole', 'body': ''})
            return
        self.answer(200, b'thanks')

    do_GET = do_POST = go


class Control(Face):
    def go(self):
        body = json.loads(self.rfile.read(int(self.headers.get('Content-Length') or 0)) or b'{}')
        with lock:
            if self.path == '/clear':
                log.clear(); modes.clear()
            elif self.path == '/mode':
                modes.update(body)
            told = json.dumps(log).encode()
        self.answer(200, told)

    do_GET = do_POST = go


class Server(ThreadingHTTPServer):
    daemon_threads = True

    def handle_error(self, *a):
        pass


tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
tls.load_cert_chain(sys.argv[1], sys.argv[2])
outer = Server(('0.0.0.0', 443), Face)
outer.socket = tls.wrap_socket(outer.socket, server_side=True, do_handshake_on_connect=False)
threading.Thread(target=outer.serve_forever, daemon=True).start()
threading.Thread(target=Server(('0.0.0.0', 80), Face).serve_forever, daemon=True).start()
Server(('0.0.0.0', 8081), Control).serve_forever()
