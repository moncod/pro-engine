#!/usr/bin/env python3
from __future__ import annotations

import http.client
import http.cookies
import http.server
import mimetypes
import os
import pathlib
import urllib.parse

ROOT = pathlib.Path('/workspace/web/dist').resolve()
INERTIA_MANIFEST = ROOT / '.vite' / 'manifest.json'
TOKEN = os.environ['TOR2BUILD_PREVIEW_TOKEN']


class PreviewHandler(http.server.BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def authorized(self) -> bool:
        query = urllib.parse.parse_qs(urllib.parse.urlsplit(self.path).query)
        if query.get('preview_token', [''])[0] == TOKEN:
            return True
        cookies = http.cookies.SimpleCookie(self.headers.get('Cookie', ''))
        return cookies.get('tor2build_preview') is not None and cookies['tor2build_preview'].value == TOKEN

    def do_GET(self) -> None:
        self.dispatch()

    def do_POST(self) -> None:
        self.dispatch()

    def do_PUT(self) -> None:
        self.dispatch()

    def do_PATCH(self) -> None:
        self.dispatch()

    def do_DELETE(self) -> None:
        self.dispatch()

    def do_HEAD(self) -> None:
        self.dispatch()

    def dispatch(self) -> None:
        if not self.authorized():
            self.send_error(403, 'Preview authorization is required.')
            return
        parsed = urllib.parse.urlsplit(self.path)
        path = parsed.path
        query = urllib.parse.parse_qs(parsed.query)
        query.pop('preview_token', None)
        backend_target = path
        if query:
            backend_target += '?' + urllib.parse.urlencode(query, doseq=True)
        if INERTIA_MANIFEST.is_file():
            if path.startswith('/build/'):
                self.serve_frontend(path.removeprefix('/build/'))
            else:
                self.proxy_backend(backend_target)
        elif path.startswith('/api/') or path == '/sanctum/csrf-cookie':
            self.proxy_backend(backend_target)
        else:
            self.serve_frontend(path)

    def proxy_backend(self, path: str) -> None:
        length = min(int(self.headers.get('Content-Length', '0')), 2_000_000)
        body = self.rfile.read(length) if length else None
        headers = {key: value for key, value in self.headers.items()
                   if key.lower() not in {'host', 'connection', 'content-length', 'accept-encoding', 'cookie'}}
        raw_cookie = self.headers.get('Cookie', '')
        application_cookies = [part.strip() for part in raw_cookie.split(';')
                               if part.strip() and not part.strip().startswith('tor2build_preview=')]
        if application_cookies:
            headers['Cookie'] = '; '.join(application_cookies)
        connection = http.client.HTTPConnection('127.0.0.1', 8000, timeout=30)
        connection.request(self.command, path, body=body, headers=headers)
        response = connection.getresponse()
        payload = response.read(2_000_001)
        if len(payload) > 2_000_000:
            self.send_error(502, 'Preview response is oversized.')
            return
        self.send_response(response.status)
        for key, value in response.getheaders():
            if key.lower() not in {'connection', 'transfer-encoding', 'content-length'}:
                self.send_header(key, value)
        self.preview_cookie()
        self.send_header('Content-Length', str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    def serve_frontend(self, request_path: str) -> None:
        relative = request_path.lstrip('/') or 'index.html'
        target = (ROOT / relative).resolve()
        if (ROOT not in target.parents and target != ROOT) or not target.is_file():
            target = ROOT / 'index.html'
        if not target.is_file():
            self.send_error(404, 'Compiled preview asset is unavailable.')
            return
        payload = target.read_bytes()
        self.send_response(200)
        self.send_header('Content-Type', mimetypes.guess_type(target.name)[0] or 'application/octet-stream')
        self.send_header('Cache-Control', 'no-store')
        self.send_header('X-Content-Type-Options', 'nosniff')
        self.send_header('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'")
        self.preview_cookie()
        self.send_header('Content-Length', str(len(payload)))
        self.end_headers()
        if self.command != 'HEAD':
            self.wfile.write(payload)

    def preview_cookie(self) -> None:
        self.send_header('Set-Cookie', f'tor2build_preview={TOKEN}; Path=/; HttpOnly; SameSite=Strict')

    def log_message(self, _format: str, *_args: object) -> None:
        pass


http.server.ThreadingHTTPServer(('0.0.0.0', 8080), PreviewHandler).serve_forever()
