#!/usr/bin/env python3
"""اختبارات كاملة على Docker: python3 tests/run.py  (لا تلمس الإنتاج ولا تنفذ أي عملية مالية حقيقية)"""
import json, subprocess, sys, time, urllib.request, urllib.error, itertools, os

HERE = os.path.dirname(os.path.abspath(__file__))
TIDB = os.environ.get('TEST_DB') == 'tidb'  # TEST_DB=tidb: قاعدة TiDB مع TLS إلزامي
DC = ['docker', 'compose', '-p', 'sanadtest', '-f', os.path.join(HERE, 'compose.yml')]
if TIDB: DC += ['-f', os.path.join(HERE, 'compose.tidb.yml')]
APP, MOCK = 'http://localhost:8080', 'http://localhost:9111'
SECRET = 'local-simulation-secret-0123456789'
ADMIN, USER, OTHER = 8825820386, 111111, 222222
uid = itertools.count(1)
results = []

def dc(*a, check=True):
    return subprocess.run(DC + list(a), capture_output=True, text=True, check=check)
def http(url, data=None, headers={}):
    try:
        with urllib.request.urlopen(urllib.request.Request(url, data=data, headers=headers), timeout=30) as r:
            return r.status, r.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, ''
def sql(q):
    cmd = ['client', 'mysql', '-N', '-hdb', '-P4000', '-uroot', 'test'] if TIDB else ['db', 'mysql', '-N', '-usanad', '-plocalonly', 'sanad']
    return dc('exec', '-T', *cmd, '-e', q).stdout.strip()
def post(update, secret=SECRET):
    return http(APP + '/webhook.php', json.dumps(update).encode(), {'X-Telegram-Bot-Api-Secret-Token': secret})[0]
def send(update):
    http(MOCK + '/_reset')
    code = post(update)
    return code, json.loads(http(MOCK + '/_calls')[1])
def msg(user, text, **extra):
    n = next(uid)
    return {'update_id': n, 'message': {'message_id': n, 'text': text, 'chat': {'id': user, 'type': 'private'},
            'from': {'id': user, 'first_name': 'Sim'}, **extra}}
def cb(user, data):
    n = next(uid)
    return {'update_id': n, 'callback_query': {'id': f'c{n}', 'data': data, 'from': {'id': user, 'first_name': 'Sim'},
            'message': {'message_id': 5, 'chat': {'id': user, 'type': 'private'}}}}
def say(user, text): return send(msg(user, text))[1]
def tap(user, data): return send(cb(user, data))[1]
def texts(calls, chat=None):
    return ' | '.join(c.get('text', '') for c in calls if chat is None or c.get('chat_id') == str(chat))
def coin(u): return float(sql(f"select coin from users where user='{u}'") or 0)
def check(name, ok, detail=''):
    results.append(ok)
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else f'  -> {str(detail)[:300]}'), flush=True)
def calm():  # يصفّر عداد حد المعدل بين مجموعات الاختبار
    dc('exec', '-T', 'app', 'sh', '-c', 'rm -f storage/locks/rate_*')
def wait_up():
    for _ in range(90):
        try:
            if http(APP + '/')[0] == 200 and 'mysql write+read' in dc('logs', 'app').stdout + dc('logs', 'app').stderr:
                return True
        except Exception:
            pass
        time.sleep(2)
    return False

dc('down', '-v', check=False)
try:
    dc('up', '-d', '--build')
    check('الإقلاع وصفحة الحالة 200', wait_up(), dc('logs', 'app').stdout)
    lint = dc('exec', '-T', 'app', 'sh', '-c', 'for f in $(find . -name "*.php"); do php -l $f >/dev/null || echo $f; done')
    check('PHP syntax لكل الملفات', lint.stdout.strip() == '', lint.stdout)
    check('إضافات PHP: mysqli curl mbstring json', dc('exec', '-T', 'app', 'php', '-r',
          'exit(extension_loaded("mysqli")&&extension_loaded("curl")&&extension_loaded("mbstring")&&extension_loaded("json")?0:1);', check=False).returncode == 0)
    log = dc('logs', 'app'); log = log.stdout + log.stderr
    check('الترحيل وقراءة/كتابة MySQL عند الإقلاع', '[check] OK   mysql schema' in log and '[check] OK   mysql write+read' in log, log)
    check('ملفات حساسة غير متاحة من الويب', all(http(APP + p)[0] in (400, 403, 404) for p in ['/.env', '/app/config.php', '/../app/val.php', '/bin/boot.php', '/cron.php']))
    check('Webhook بلا سر أو بسر خاطئ = 403', post(msg(USER, '/start'), '') == 403 and post(msg(USER, '/start'), 'x' * 30) == 403)

    u = msg(USER, '/start'); code, c = send(u)
    check('/start يرد ويسجل المستخدم', code == 200 and 'مرحباً' in texts(c, USER) and sql(f"select count(*) from users where user='{USER}'") == '1', c)
    check('تكرار التحديث لا ينفذ مرتين', send(u)[1] == [])
    check('/help يرد بالتعليمات', 'تعليمات' in texts(say(USER, '/help'), USER))
    check('رسالة غير معروفة يأتيها رد', '/start' in texts(say(USER, 'xyz'), USER))
    for d in ['addusers', 'mama', 'sendmoney', 'my', 'myaccount', 'fafs', 'fofo', 'help', 'changecoin', 'selectcoin|usd', 'back2']:
        c = tap(USER, d); m = [x['method'] for x in c]
        check(f'زر {d}: تعديل الرسالة وإنهاء الضغطة', 'editmessagetext' in m and 'answerCallbackQuery' in m, c)

    calm()
    check('مستخدم عادي لا يفتح لوحة الإدارة', all('لوحة إدارة' not in texts(say(USER, t)) for t in ['م', '/admin']))
    for t in [f'/ban {OTHER}', '/stop', '/ledger']: say(USER, t)
    tap(USER, 'addbalance'); say(USER, str(USER)); say(USER, '999')
    check('مستخدم عادي لا يغير رصيداً ولا إعداداً', coin(USER) == 0 and sql('select count(*) from sanad_ledger') == '0')

    say(OTHER, '/start'); say(ADMIN, '/start')
    check('المدير يفتح اللوحة وأرصدة المزودين', 'لوحة إدارة' in texts(say(ADMIN, '/admin'), ADMIN))
    tap(ADMIN, 'addbalance'); say(ADMIN, str(USER)); say(ADMIN, '20')
    check('المدير يضيف رصيداً ويسجل في السجل المالي', coin(USER) == 20 and 'admin_charge' in sql('select reason from sanad_ledger'), coin(USER))
    tap(ADMIN, 'addbalance'); say(ADMIN, str(USER)); say(ADMIN, '-5')
    check('رفض مبلغ سالب', coin(USER) == 20); tap(ADMIN, 'back')
    tap(ADMIN, 'delbalance'); say(ADMIN, str(USER)); say(ADMIN, '2')
    check('المدير يخصم رصيداً', coin(USER) == 18, coin(USER))
    check('سجل العمليات /ledger', 'admin_deduct' in texts(say(ADMIN, f'/ledger {USER}'), ADMIN))
    check('معلومات مستخدم غير موجود', 'غير موجود' in texts(say(ADMIN, '/get_user 999999'), ADMIN))

    tap(USER, 'sendmoney'); say(USER, str(OTHER)); say(USER, '3')
    check('تحويل الرصيد يحفظ المجموع', coin(USER) == 15 and coin(OTHER) == 3, (coin(USER), coin(OTHER)))
    tap(USER, 'sendmoney'); say(USER, str(OTHER)); say(USER, '500')
    check('رفض تحويل أكبر من الرصيد', coin(USER) == 15 and coin(OTHER) == 3)

    calm()
    tap(ADMIN, 'addcoll'); say(ADMIN, 'قسم'); say(ADMIN, 'وصف'); say(ADMIN, '/ok')
    main = sql('select code from buttons limit 1')
    tap(ADMIN, 'adddivi'); tap(ADMIN, 'codedivi|' + main); say(ADMIN, 'فرعي'); say(ADMIN, 'وصف')
    div = sql('select code from divi limit 1')
    tap(ADMIN, 'addserv'); tap(ADMIN, 'codeserv|' + div)
    for t in ['خدمة', '7', '1', 'وصف', '0']: say(ADMIN, t)
    serv = sql('select codeserv from serv limit 1')
    check('المدير يضيف قسماً وخدمة', bool(main and div and serv), (main, div, serv, sql('select * from buttons')))
    calm()
    tap(USER, 'selcetdivi|' + main); tap(USER, 'selcetcoll|' + div); tap(USER, f'selcetserv|7|{serv}')
    say(USER, 'https://example.com/a'); c = say(USER, '1000')
    nonce = next((b['callback_data'] for x in c if x.get('reply_markup') for row in json.loads(x['reply_markup'])['inline_keyboard']
                  for b in row if b.get('callback_data', '').startswith('done|')), '')
    check('عرض السعر قبل التأكيد', bool(nonce), c)
    tap(USER, nonce); tap(USER, nonce)
    check('طلب (مزود محاكى): خصم مرة واحدة رغم النقر المزدوج',
          coin(USER) == 12 and len(json.loads(http(MOCK + '/_orders')[1])) == 1, coin(USER))
    order = sql('select order_id from order_waiting')
    http(MOCK + '/_status', json.dumps({order: {'status': 'Canceled'}}).encode())
    for _ in range(2): dc('exec', '-T', '-u', 'www-data', 'app', 'php', 'app/check.php')
    check('متابعة الطلب: الإلغاء يعيد الرصيد مرة واحدة', coin(USER) == 15 and sql('select count(*) from order_done') == '1', coin(USER))
    check('السجل المالي يطابق الأرصدة', sql('select count(*) from users u where abs(u.coin-(select coalesce(sum(delta),0) from sanad_ledger l where l.user=u.user))>0.000001') == '0')
    say(USER, "/start ' OR 1=1 --"); tap(USER, "selectcoin|'; DROP TABLE users; --"); tap(USER, "selcetdivi|' OR '1'='1")
    check('محاولات حقن SQL لا تغير شيئاً', coin(USER) == 15 and sql('select count(*) from users') == '3')

    calm()
    say(ADMIN, f'/ban {OTHER}'); banned = texts(say(OTHER, '/start'), OTHER); say(ADMIN, f'/unban {OTHER}')
    check('الحظر وإلغاؤه', 'لا يمكنك' in banned and 'مرحباً' in texts(say(OTHER, '/start'), OTHER), banned)
    say(ADMIN, '/stop'); stopped = texts(say(USER, '/start'), USER); say(ADMIN, '/run')
    check('إيقاف البوت وتشغيله', 'تحت التحديث' in stopped and 'مرحباً' in texts(say(USER, '/start'), USER))

    calm()
    tap(USER, 'selcetdivi|' + main); tap(USER, f'selcetserv|7|{serv}'); say(USER, 'https://example.com/b'); c = say(USER, '1000')
    nonce = next((b['callback_data'] for x in c if x.get('reply_markup') for row in json.loads(x['reply_markup'])['inline_keyboard']
                  for b in row if b.get('callback_data', '').startswith('done|')), '')
    tap(USER, nonce)
    order = sql('select order_id from order_waiting')
    dc('restart'); ok = wait_up()
    calm()
    check('بعد إعادة التشغيل: /start يعمل والرصيد والطلب محفوظان', ok and 'مرحباً' in texts(say(USER, '/start'), USER) and coin(USER) == 12 and bool(order), (ok, coin(USER), order))
    http(MOCK + '/_status', json.dumps({order: {'status': 'Completed'}}).encode())
    for _ in range(30):
        if sql('select count(*) from order_waiting') == '0': break
        time.sleep(5)
    check('المتابعة الخلفية تغلق الطلب المكتمل تلقائياً', sql("select count(*) from order_done where type='Completed'") == '1')
    b = dc('exec', '-T', 'app', 'php', 'bin/backup.php', '/tmp/bk', check=False)
    check('النسخ الاحتياطي لقاعدة MySQL', b.returncode == 0, b.stdout + b.stderr)

    calm()
    sent = sum(1 for _ in range(80) if 'مرحباً' in texts(say(333333, '/start')))
    check('حد المعدل يوقف الإغراق', 50 <= sent <= 60, sent)
    log = dc('logs', 'app'); log = log.stdout + log.stderr
    check('السجلات خالية من الأسرار', SECRET not in log and 'local-simulation-key' not in log and 'localonly' not in log)
    bad = [l for l in log.splitlines() if 'Fatal' in l or '[error]' in l or '[php]' in l or 'AH00534' in l]
    check('لا أخطاء PHP/قاعدة بيانات في السجلات', not bad, bad[:5])
finally:
    dc('down', '-v', check=False)
print(f'\n{sum(results)}/{len(results)} PASS')
sys.exit(0 if all(results) else 1)
