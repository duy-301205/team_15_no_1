"""Run No13/No14 against the local MariaDB and an isolated SMTP test relay."""

import base64
import concurrent.futures
import email
import json
import os
import secrets
import socket
import socketserver
import subprocess
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from email import policy
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
AVATARS = ROOT / 'final-api/web/avatar'
PNG = base64.b64decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6ZkAAAAASUVORK5CYII='
)
PREFIX = 'qa-registration-' + secrets.token_hex(6)
PASSWORD = 'Test1234'
INVALID = 'Liên kết kích hoạt không hợp lệ hoặc đã được sử dụng.'
EXPIRED = 'Liên kết kích hoạt đã hết hạn. Vui lòng đăng ký lại.'


def db(sql, *params):
    code = """
        require 'final-api/app/common/db.php';
        [$query, $params] = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
        $statement = db()->prepare($query);
        $statement->execute($params);
        echo json_encode($statement->columnCount() ? $statement->fetchAll() : [], JSON_THROW_ON_ERROR);
    """
    result = subprocess.run(
        ['php', '-r', code], input=json.dumps([sql, params]), text=True,
        capture_output=True, cwd=ROOT, check=True, timeout=10,
    )
    return json.loads(result.stdout)


def account(address):
    rows = db('SELECT * FROM users WHERE email = ?', address)
    return rows[0] if rows else None


class Relay(socketserver.StreamRequestHandler):
    def handle(self):
        self.wfile.write(b'220 registration test relay\r\n')
        for line in self.rfile:
            command = line.split(maxsplit=1)[0].upper()
            if command == b'QUIT':
                self.wfile.write(b'221 bye\r\n')
                return
            if command == b'DATA':
                self.wfile.write(b'354 continue\r\n')
                raw = b''.join(iter(self.rfile.readline, b'.\r\n'))
                message = email.message_from_bytes(raw, policy=policy.default)
                recipient = message['To'].addresses[0].addr_spec
                # Đọc qua một kết nối DB khác ngay khi SMTP nhận thư, trước khi trả kết quả.
                self.server.deliveries[recipient] = (message, account(recipient))
                if '-reject-' in recipient:
                    self.wfile.write(b'554 rejected for test\r\n')
                    continue
            self.wfile.write(b'250 OK\r\n')


def start_api(relay_port):
    with socket.socket() as reservation:
        reservation.bind(('127.0.0.1', 0))
        port = reservation.getsockname()[1]
    base = f'http://127.0.0.1:{port}'
    env = dict(os.environ, MAIL_FROM='sender@example.test', MAIL_SMTP_HOST='127.0.0.1',
               MAIL_SMTP_PORT=str(relay_port), MAIL_SMTP_USERNAME='', MAIL_SMTP_PASSWORD='',
               MAIL_SMTP_ENCRYPTION='', APP_API_BASE_URL=base)
    process = subprocess.Popen(
        ['php', '-S', f'127.0.0.1:{port}', '-t', 'final-api'],
        cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    return process, base


def post(url, payload=b'', content_type='application/json'):
    request = urllib.request.Request(url, payload, {'Content-Type': content_type}, method='POST')
    try:
        with urllib.request.urlopen(request, timeout=20) as response:
            return response.status, json.load(response)
    except urllib.error.HTTPError as error:
        return error.code, json.load(error)


def register(base, address, avatar=False):
    values = dict(email=address, password=PASSWORD, confirmation=PASSWORD, name='Registration QA')
    if not avatar:
        return post(base + '/app/controller/registration.php?action=register',
                    urllib.parse.urlencode(values).encode(), 'application/x-www-form-urlencoded')
    boundary = secrets.token_hex(16)
    body = b''.join(
        f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
        for key, value in values.items()
    )
    body += (f'--{boundary}\r\nContent-Disposition: form-data; name="avatar"; filename="qa.png"\r\n'
             'Content-Type: image/png\r\n\r\n').encode() + PNG + f'\r\n--{boundary}--\r\n'.encode()
    return post(base + '/app/controller/registration.php?action=register', body,
                'multipart/form-data; boundary=' + boundary)


def login(base, address):
    return post(base + '/app/controller/auth.php?action=login',
                json.dumps(dict(login=address, password=PASSWORD)).encode())


def activate(base, token):
    return post(base + '/user/activate.php?' + urllib.parse.urlencode({'token': token}))


def verify(condition, case):
    if not condition:
        raise AssertionError(case)
    print('PASS', case, flush=True)


def address(label):
    return f'{PREFIX}-{label}@example.test'


def fresh_case(base, relay):
    target = address('new')
    verify(register(base, target)[0] == 201, 'đăng ký mới thành công')
    message, committed = relay.deliveries[target]
    pending = account(target)
    token = pending['activation_token']
    verify(committed == pending and pending['status'] == 0, 'SMTP thấy tài khoản đã commit')
    verify(f'{base}/user/activate.php?token={token}' in message.get_content()
           and 'đăng ký lại' in message.get_content() and 'sẽ bị xóa' not in message.get_content(),
           'nội dung thư có link đúng và hướng dẫn đăng ký lại')
    verify(login(base, target)[0] == 403, 'chưa kích hoạt thì không đăng nhập được')
    verify(activate(base, token)[0] == 200, 'kích hoạt thành công')
    active = account(target)
    verify(active['status'] == 1 and active['activation_token'] == '' and active['token_expired'] is None
           and login(base, target)[0] == 200, 'xóa thông tin token và đăng nhập sau kích hoạt')
    for value, label in [(token, 'đã dùng'), (secrets.token_hex(32), 'sai'), ('', 'trống')]:
        status, response = activate(base, value)
        verify(status == 404 and response['message'] == INVALID, f'token {label}')


def expired_account(target):
    db('UPDATE users SET token_expired = NOW() - INTERVAL 1 MINUTE, '
       'created = NOW() - INTERVAL 25 HOUR WHERE email = ?', target)
    return account(target)


def repeat_case(first, second):
    target = address('repeat')
    verify(register(first, target, avatar=True)[0] == 201, 'tạo tài khoản có ảnh để đăng ký lại')
    old = expired_account(target)
    status, response = activate(first, old['activation_token'])
    verify(status == 410 and response['message'] == EXPIRED and account(target) == old,
           'token hết hạn và không đổi dữ liệu')
    verify(register(first, target, avatar=True)[0] == 201, 'đăng ký lại tài khoản hết hạn')
    updated = account(target)
    token = updated['activation_token']
    verify(updated['id'] == old['id'] and token != old['activation_token']
           and updated['token_expired'] > old['token_expired']
           and updated['avatar'] != old['avatar'] and (AVATARS / updated['avatar']).read_bytes() == PNG
           and not (AVATARS / old['avatar']).exists(), 'giữ ID, thay token và dọn ảnh cũ')
    verify(activate(first, old['activation_token'])[0] == 404, 'token cũ mất hiệu lực sau đăng ký lại')
    barrier = threading.Barrier(2)

    def request_activation(base):
        barrier.wait(timeout=10)
        return activate(base, token)[0]

    with concurrent.futures.ThreadPoolExecutor(2) as workers:
        results = list(workers.map(request_activation, [first, second]))
    verify(sorted(results) == [200, 404] and account(target)['status'] == 1,
           'hai yêu cầu đồng thời chỉ kích hoạt một lần')


def failure_cases(base, relay):
    target = address('reject-new')
    verify(register(base, target, avatar=True)[0] == 500, 'SMTP từ chối đăng ký mới')
    _, attempted = relay.deliveries[target]
    verify(attempted['avatar'] and account(target) is None and not (AVATARS / attempted['avatar']).exists(),
           'xóa tài khoản mới và ảnh khi SMTP thất bại')

    target = address('reject-repeat')
    old_avatar = PREFIX + '.png'
    (AVATARS / old_avatar).write_bytes(PNG)
    db("INSERT INTO users (email, password, name, avatar, activation_token, token_expired, created) "
       "VALUES (?, 'old-hash', 'Previous registration', ?, ?, NOW() - INTERVAL 1 MINUTE, NOW() - INTERVAL 25 HOUR)",
       target, old_avatar, secrets.token_hex(32))
    old = account(target)
    verify(register(base, target, avatar=True)[0] == 500, 'SMTP từ chối đăng ký lại')
    _, attempted = relay.deliveries[target]
    verify(attempted['id'] == old['id'] and attempted['activation_token'] != old['activation_token']
           and attempted['avatar'] != old_avatar and account(target) == old
           and (AVATARS / old_avatar).read_bytes() == PNG and not (AVATARS / attempted['avatar']).exists(),
           'khôi phục dữ liệu và ảnh cũ khi SMTP thất bại')


def main():
    if not (ROOT / 'final-api/vendor/autoload.php').is_file():
        raise SystemExit('Chạy composer install --working-dir=final-api trước khi test.')
    with socketserver.TCPServer(('127.0.0.1', 0), Relay) as relay:
        relay.deliveries = {}
        threading.Thread(target=relay.serve_forever, daemon=True).start()
        servers = [start_api(relay.server_address[1]) for _ in range(2)]
        try:
            for _, base in servers:
                for attempt in range(40):
                    try:
                        post(base + '/user/activate.php')
                        break
                    except urllib.error.URLError:
                        if attempt == 39:
                            raise
                        time.sleep(0.1)
            first, second = (base for _, base in servers)
            fresh_case(first, relay)
            repeat_case(first, second)
            failure_cases(first, relay)
        finally:
            for process, _ in servers:
                process.terminate()
                process.wait(timeout=10)
            relay.shutdown()
            avatars = {row['avatar'] for row in db('SELECT avatar FROM users WHERE email LIKE ?', PREFIX + '-%')}
            avatars.update(row['avatar'] for _, row in relay.deliveries.values() if row)
            db('DELETE FROM users WHERE email LIKE ?', PREFIX + '-%')
            for name in avatars | {PREFIX + '.png'}:
                if name:
                    (AVATARS / name).unlink(missing_ok=True)


if __name__ == '__main__':
    main()
