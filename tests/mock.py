"""محاكي محلي لـ Telegram Bot API وللمزودين. لا يتصل بأي خدمة حقيقية."""
import http.server, json, urllib.parse, itertools
calls, orders, status, ids = [], [], {}, itertools.count(1000)
class H(http.server.BaseHTTPRequestHandler):
    def reply(s, obj):
        b = json.dumps(obj).encode(); s.send_response(200); s.end_headers(); s.wfile.write(b)
    def do_GET(s):
        if s.path == '/_calls': return s.reply(calls)
        if s.path == '/_orders': return s.reply(orders)
        if s.path == '/_reset': calls.clear(); return s.reply({})
    def do_POST(s):
        raw = s.rfile.read(int(s.headers.get('content-length', 0)))
        d = dict(urllib.parse.parse_qsl(raw.decode('utf-8', 'replace')))
        if s.path == '/_status':
            status.update(json.loads(raw)); return s.reply({})
        if s.path == '/provider':
            a = d.get('action')
            if a == 'services': return s.reply([{'service': 7, 'rate': '3', 'min': 100, 'max': 10000}])
            if a == 'balance': return s.reply({'balance': '50'})
            if a == 'add': orders.append(d.get('link')); return s.reply({'order': next(ids)})
            if a == 'status': return s.reply(status.get(d.get('order'), {'status': 'In progress'}))
        method = s.path.rsplit('/', 1)[-1]
        calls.append({'method': method, **d})
        s.reply({'ok': True, 'result': {'message_id': 7, 'status': 'member'}})
    def log_message(s, *a): pass
http.server.ThreadingHTTPServer(('0.0.0.0', 9000), H).serve_forever()
