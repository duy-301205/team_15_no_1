const fs = require('node:fs'),
  path = require('node:path'),
  os = require('node:os'),
  {
    spawn,
    execFileSync
  } = require('node:child_process'),
  assert = require('node:assert/strict');
// Run from any directory with Node 22+ and Windows XAMPP.
process.chdir(path.resolve(__dirname, '..'));
const xampp = process.env.XAMPP_HOME || 'C:/xampp';
const phpBin = path.join(xampp, 'php', 'php.exe');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'no9-http-')),
  dataDir = path.join(tmp, 'data'),
  api = path.join(tmp, 'api'),
  bin = path.join(xampp, 'mysql', 'bin') + path.sep,
  port = 19394,
  httpPort = 18494;
const run = (file, args, input) => execFileSync(file, args, {
  input,
  encoding: 'utf8',
  windowsHide: true
});
const sql = s => run(bin + 'mysql.exe', ['--host=127.0.0.1', '--port=' + port, '-uroot', '--default-character-set=utf8mb4', '-BN'], s).trim();
const servers = [];
const { createIngress } = require('../tools/no9-api-ingress.cjs');
const gateways = [];
async function startIngress(publicPort, phpPort) {
  const gateway = createIngress(phpPort);
  await new Promise((resolve, reject) =>
    gateway.once('error', reject).listen(publicPort, '127.0.0.1', resolve));
  gateways.push(gateway);
}
const delay = t => new Promise(r => setTimeout(r, t));
async function ready(fn) {
  for (let i = 0; i < 40; i++) {
    try {
      return await fn();
    } catch (e) {
      if (i === 39) throw e;
      await delay(150);
    }
  }
}
let owned = false,
  count = 0;
async function assertPortFree(port) {
  const listener = require('node:net').createServer();
  await new Promise((resolve, reject) => listener.once('error', reject).listen(port, '127.0.0.1', resolve));
  await new Promise(resolve => listener.close(resolve));
}
async function main() {
  for (const portNumber of [port, httpPort, httpPort + 1, httpPort + 2, httpPort + 3]) await assertPortFree(portNumber);
  run(bin + 'mysql_install_db.exe', ['--datadir=' + dataDir, '--port=' + port]);
  const db = spawn(bin + 'mysqld.exe', ['--no-defaults', '--basedir=' + path.join(xampp, 'mysql'), '--datadir=' + dataDir, '--port=' + port, '--bind-address=127.0.0.1'], {
    stdio: 'ignore',
    windowsHide: true
  });
  servers.push(db);
  const actual = await ready(() => sql('SELECT @@datadir'));
  assert.equal(fs.realpathSync.native(actual.replaceAll('\\\\', '\\')), fs.realpathSync.native(dataDir));
  owned = true;
  sql(fs.readFileSync('database/schema.sql', 'utf8'));
  sql(fs.readFileSync('database/seed.sql', 'utf8'));
  const query = s => sql('USE final_course; ' + s);
  for (const c of 'ABCDEFGHIJKLMNO') query("INSERT INTO device_types(code,name) VALUES ('Z" + c + "','Type Z" + c + "')");
  query("INSERT INTO devices(code,device_type_id,name,description) VALUES ('MC0001',1,'one','desc'),('MC0017',1,'gap','desc'),('MC9A99',1,'mixed','desc'),('LT9999',2,'last','desc'),('MIABCD',4,'manual','desc')");
  fs.cpSync('final-api/app', path.join(api, 'app'), {
    recursive: true
  });
  const config = path.join(api, 'app/common/db.php'),
    orig = fs.readFileSync(config, 'utf8');
  assert.ok(orig.includes("'port' => 3306"));
  fs.writeFileSync(config, orig.replace("'port' => 3306", "'port' => " + port));
  const php = spawn(phpBin, ['-d', 'post_max_size=8M', '-d', 'display_errors=0', '-d', 'session.save_path=' + tmp, '-S', '127.0.0.1:' + (httpPort + 2), '-t', api], {
    stdio: 'ignore',
    windowsHide: true
  });
  servers.push(php);
  await startIngress(httpPort, httpPort + 2);
  const url = 'http://127.0.0.1:' + httpPort + '/app/controller/';
  await ready(async () => {
    assert.equal((await fetch(url + 'device.php?action=types')).status, 401);
    assert.equal(php.exitCode, null);
  });
  async function login(login, password) {
    const res = await fetch(url + 'auth.php?action=login', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        login,
        password
      })
    });
    assert.equal(res.status, 200);
    return res.headers.get('set-cookie').split(';')[0];
  }
  // Only the isolated seed accounts receive this per-run credential.
  const password = require('node:crypto').randomUUID();
  const hash = run(phpBin, ['-r', 'echo password_hash(trim(stream_get_contents(STDIN)), PASSWORD_DEFAULT);'], password);
  query("UPDATE admins SET password='" + hash + "' WHERE login_id='admin'");
  query("UPDATE users SET password='" + hash + "' WHERE email='teacher@example.com'");
  const admin = await login('admin', password),
    user = await login('teacher@example.com', password);
  async function check(label, q, status, cookie = admin, verify = () => {}, method = 'GET', endpoint = 'device.php') {
    const res = await fetch(url + endpoint + '?' + q, {
      method,
      headers: {
        Cookie: cookie
      }
    });
    assert.equal(res.status, status, label);
    const json = await res.json();
    assert.equal(json.code, status);
    assert.equal(json.success, status === 200);
    verify(json);
    console.log('PASS', ++count, label);
  }
  const snap = () => ['device_types', 'devices', 'device_images'].map(t => query('SELECT * FROM ' + t + ' ORDER BY id')).join('\n---\n');
  const before = snap(),
    types = query('SELECT id,code,name FROM device_types ORDER BY code,id').split(/\r?\n/).map(line => {
      const [id, code, name] = line.split('\t');
      return {
        id: Number(id),
        code,
        name
      };
    });
  const sug = 'action=suggest-code&device_type_id=';
  await check('all types incl. page 2', 'action=types', 200, admin, x => assert.deepEqual(x.data.items, types));
  for (const q of ['action=types', sug + 1]) {
    await check(q + ' guest', q, 401, '');
    await check(q + ' user', q, 403, user);
  }
  for (const [id, code] of [[3, 'LO0001'], [4, 'MI0001'], [1, 'MC0018'], [1, 'MC0018']]) await check('suggest ' + id + ' ' + code, sug + id, 200, admin, x => assert.deepEqual(x.data, {
    device_type_id: id,
    code
  }));
  await check('exhausted', sug + 2, 409);
  await check('missing type', sug + 999999, 404);
  for (const id of ['', '0', 'abc']) await check('invalid id ' + id, sug + id, 422, admin, x => assert.ok(x.errors.device_type_id));
  await check('invalid action', 'action=other', 400);
  await check('method', 'action=types', 405, admin, undefined, 'POST');
  await check('No5 pagination', 'page=1&per_page=10', 200, admin, x => assert.equal(x.data.pagination.total, types.length), 'GET', 'device_type.php');
  assert.equal(snap(), before);
  console.log('PASS', ++count, 'rows unchanged across both GET actions');
  const png = new Blob([Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jx1sAAAAASUVORK5CYII=', 'base64')], {
    type: 'image/png'
  });
  const directory = path.join(api, 'web/device'),
    files = () => fs.existsSync(directory) ? fs.readdirSync(directory).sort() : null,
    initialFiles = files();
  const fields = {
    code: 'MC12AB',
    device_type_id: '1',
    name: '  Máy chiếu  ',
    description: ' Dòng 1\r\nDòng 2 '
  };
  async function post(label, changes = {}, status = 200, field = null, cookie = admin, verify = () => {}, img = png, extraFile = null) {
    const f = new FormData();
    for (const [k, v] of Object.entries({
      ...fields,
      ...changes
    })) if (v !== null) f.append(k, v);
    if (img) f.append('image', img, 'device.png');
    if (extraFile) f.append(extraFile, png, 'second.png');
    const res = await fetch(url + 'device.php?action=validate', {
      method: 'POST',
      headers: {
        Cookie: cookie
      },
      body: f
    });
    assert.equal(res.status, status, label);
    const body = await res.json();
    assert.equal(body.code, status);
    assert.equal(body.success, status === 200);
    if (field) assert.ok(body.errors[field], label);
    verify(body);
    console.log('PASS', ++count, label);
  }
  await post('normalized UTF8, default, type label', {}, 200, null, admin, x => {
    assert.equal(x.data.name, 'Máy chiếu');
    assert.equal(x.data.description, 'Dòng 1\nDòng 2');
    assert.equal(x.data.available_flag, 1);
    assert.deepEqual(x.data.device_type, types.find(t => t.id === 1));
  });
  await post('100 and 1000 UTF8 / explicit zero', {
    name: 'ế'.repeat(100),
    description: 'ả'.repeat(1000),
    available_flag: '0'
  }, 200, null, admin, x => assert.equal(x.data.available_flag, 0));
  for (const [k, v] of [['code', null], ['code', 'MC123'], ['code', 'MC12345'], ['code', 'Mc1234'], ['code', 'MC!234'], ['code', 'LT0123'], ['code', 'MC0001'], ['device_type_id', '999999'], ['device_type_id', null], ['name', ' '], ['description', null], ['name', 'ả'.repeat(101)], ['description', 'ế'.repeat(1001)], ['available_flag', '2']]) await post('reject ' + k + ' ' + (v || 'missing').slice(0, 8), {
    [k]: v
  }, 422, k);
  await post('array input', {
    name: null,
    'name[]': 'invalid'
  }, 422, 'name');
  await post('guest validate', {}, 401, null, '');
  await post('user validate', {}, 403, null, user);
  await post('missing image', {}, 422, 'image', admin, undefined, null);
  await post('fake MIME', {}, 422, 'image', admin, undefined, new Blob(['invalid'], {
    type: 'image/png'
  }));
  await post('over 2MiB', {}, 422, 'image', admin, undefined, new Blob([Buffer.alloc(2097153)]));
  await post('second file', {}, 422, 'image', admin, undefined, png, 'another');
  await post('file array', {}, 422, 'image', admin, undefined, null, 'image[]');
  await post('request too large', {}, 413, null, admin, undefined, new Blob([Buffer.alloc(9 * 1024 * 1024)]));
  // Leave the last multipart bytes in flight after the limit is crossed.
  // A PHP response on a closing connection must not cut off the upload.
  const boundary = 'no9-size-regression';
  const prefix = Buffer.from('--' + boundary + '\r\nContent-Disposition: form-data; name="image"; filename="test.png"\r\n\r\n');
  const payload = Buffer.alloc(8 * 1024 * 1024 + 1);
  const ending = Buffer.from('\r\n--' + boundary + '--\r\n');
  for (const chunked of [false, true]) {
    const observed = [];
    const observe = (req, res) => res.on('finish', () => observed.push([req.complete, res.statusCode]));
    gateways[0].on('request', observe);
    try {
      for (let attempt = 0; attempt < 3; attempt++) {
        const headers = { Cookie: admin, 'Content-Type': 'multipart/form-data; boundary=' + boundary };
        if (!chunked) headers['Content-Length'] = String(prefix.length + payload.length + ending.length);
        async function* upload() {
          yield prefix;
          yield payload;
          await delay(150);
          yield ending;
        }
        const response = await fetch(url + 'device.php?action=validate', {
          method: 'POST', headers, body: upload(), duplex: 'half',
        });
        assert.equal(response.status, 413);
        assert.equal((await response.json()).code, 413);
      }
      assert.deepEqual(observed, [[true, 413], [true, 413], [true, 413]]);
      console.log('PASS', ++count, 'complete upload and JSON 413 x3, chunked=' + chunked);
    } finally {
      gateways[0].off('request', observe);
    }
  }
  assert.deepEqual(files(), initialFiles);
  assert.equal(snap(), before);
  console.log('PASS', ++count, 'validation success and failures leave database and device directory unchanged');
  async function create(changes = {}, cookie = admin, endpoint = url, image = png) {
    const f = new FormData();
    for (const [k, v] of Object.entries({
      ...fields,
      ...changes
    })) f.append(k, v);
    if (image) f.append('image', image, 'input.png');
    const res = await fetch(endpoint + 'device.php?action=create', {
      method: 'POST',
      body: f,
      headers: {
        Cookie: cookie
      }
    });
    const body = await res.json();
    assert.equal(body.code, res.status);
    assert.equal(body.success, res.status === 201);
    return body;
  }
  function ok(condition, label) {
    assert.ok(condition, label);
    console.log('PASS', ++count, label);
  }
  ok((await create({}, '')).code === 401, 'guest create');
  ok((await create({}, user)).code === 403, 'user create');
  const created = await create();
  ok(created.code === 201 && created.data.code === fields.code, 'create default');
  const {
    id,
    file_name
  } = created.data;
  assert.match(file_name, /^[0-9a-f]{32}\.png$/);
  ok(query("SELECT code,device_type_id,name,HEX(description),available_flag FROM devices WHERE id=" + id) === ['MC12AB', '1', 'Máy chiếu', Buffer.from('Dòng 1\nDòng 2').toString('hex').toUpperCase(), '1'].join('\t'), 'persisted normalized fields and flag');
  ok(query('SELECT file_name,sort_order FROM device_images WHERE device_id=' + id) === file_name + '\t1', 'image metadata');
  const served = await fetch('http://127.0.0.1:' + httpPort + '/web/device/' + file_name);
  ok(served.ok && Buffer.from(await served.arrayBuffer()).equals(Buffer.from(await png.arrayBuffer())), 'download image bytes');
  const unavailable = await create({
    code: 'MC00ZZ',
    available_flag: '0'
  });
  ok(unavailable.code === 201 && query('SELECT available_flag FROM devices WHERE id=' + unavailable.data.id) === '0', 'explicit unavailable');
  ok((await create()).errors.code, 'duplicate code');
  ok((await create({
    code: 'LT1234'
  })).errors.code, 'prefix revalidated');
  ok((await create({
    code: 'MC3333'
  }, admin, url, null)).errors.image, 'missing image revalidated');
  const removed = types.find(t => t.code === 'ZO');
  await post('validate before type deletion', {
    device_type_id: removed.id,
    code: 'ZO1234'
  });
  query('DELETE FROM device_types WHERE id=' + removed.id);
  ok((await create({
    device_type_id: removed.id,
    code: 'ZO1234'
  })).errors.device_type_id, 'deleted type');
  const secondCookie = await login('admin', password);
  const p2 = httpPort + 1,
    php2 = spawn(phpBin, ['-d', 'display_errors=0', '-d', 'session.save_path=' + tmp, '-S', '127.0.0.1:' + (p2 + 2), '-t', api], {
      stdio: 'ignore',
      windowsHide: true
    });
  try {
    await startIngress(p2, p2 + 2);
    const url2 = url.replace(String(httpPort), String(p2));
    await ready(async () => {
      assert.equal((await fetch(url2 + 'device.php?action=types')).status, 401);
      assert.equal(php2.exitCode, null);
    });
    query('CREATE TRIGGER no9_delay BEFORE INSERT ON devices FOR EACH ROW DO SLEEP(0.5)');
    const pair = await Promise.all([create({
      code: 'MC7777'
    }), create({
      code: 'MC7777'
    }, secondCookie, url2)]);
    ok(pair.filter(x => x.code === 201).length === 1 && pair.filter(x => x.code === 422 && x.errors.code).length === 1, 'parallel duplicate on independent servers');
    ok(query("SELECT COUNT(*) FROM devices d JOIN device_images i ON i.device_id=d.id WHERE d.code='MC7777'") === '1', 'one device/image pair for race');
    query('DROP TRIGGER no9_delay');
  } finally {
    php2.kill();
    await waitExit(php2);
  }
  async function failCheck(label) {
    const beforeRows = snap(),
      beforeFiles = files();
    const x = await create({
      code: 'MC8888'
    });
    ok(x.code === 500 && !JSON.stringify(x).includes('SQLSTATE') && snap() === beforeRows && JSON.stringify(files()) === JSON.stringify(beforeFiles), label);
  }
  query("CREATE TRIGGER no9_fail BEFORE INSERT ON device_images FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='image insert failure'");
  await failCheck('image INSERT failure rolls back rows and removes new file');
  query('DROP TRIGGER no9_fail');
  query("CREATE TRIGGER no9_fail BEFORE INSERT ON devices FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='device insert failure'");
  await failCheck('device INSERT failure');
  query('DROP TRIGGER no9_fail');
  const beforeRows = snap(),
    beforeFiles = files();
  fs.renameSync(directory, directory + '-saved');
  fs.writeFileSync(directory, 'fixture');
  try {
    const x = await create({
      code: 'MC8888'
    });
    ok(x.code === 500 && snap() === beforeRows && fs.readFileSync(directory, 'utf8') === 'fixture', 'file save failure rolls back device');
  } finally {
    fs.unlinkSync(directory);
    fs.renameSync(directory + '-saved', directory);
  }
  ok(JSON.stringify(files()) === JSON.stringify(beforeFiles) && JSON.stringify(files()) === JSON.stringify(query('SELECT file_name FROM device_images ORDER BY file_name').split(/\r?\n/).sort()), 'all test files correspond to DB rows');
  await check('suggest after create', sug + 1, 200, admin, x => assert.equal(x.data.code, 'MC7778'));
  await check('Auth session', 'action=me', 200, admin, body => assert.equal(body.data.role, 'admin'), 'GET', 'auth.php');
  const typeResponse = await fetch(url + 'device_type.php', {
    method: 'POST',
    headers: {
      Cookie: admin,
      'Content-Type': 'application/json'
    },
    body: JSON.stringify({
      code: 'XY',
      name: 'Integration Type',
      max_hours: 8
    })
  });
  const typeResult = await typeResponse.json();
  ok(typeResponse.status === 201 && typeResult.data.id > 0, 'No6 register type');
  await check('No5 finds No6 type', 'q=Integration', 200, admin, body => assert.ok(body.data.items.some(item => item.id === typeResult.data.id)), 'GET', 'device_type.php');
  const roomForm = new FormData();
  for (const [key, value] of Object.entries({
    name: 'Test No9 room',
    building: 'A5',
    description: 'Integration test'
  })) roomForm.append(key, value);
  roomForm.append('avatar', png, 'room.png');
  const roomPost = async action => fetch(url + 'classroom.php?action=' + action, {
    method: 'POST',
    headers: {
      Cookie: admin
    },
    body: roomForm
  });
  ok((await roomPost('validate')).status === 200, 'No3 confirm classroom');
  const roomResponse = await roomPost('create'),
    room = await roomResponse.json();
  ok(roomResponse.status === 201 && room.data.id > 0, 'No3 create classroom');
  await check('No2 finds No3 classroom', 'q=Test%20No9%20room', 200, admin, body => assert.ok(body.data.items.some(item => item.id === room.data.id)), 'GET', 'classroom.php');
  await post('repeated scalar image fields', {
    code: 'MC8899'
  }, 422, 'image', admin, undefined, png, 'image');
  const rowsBefore = snap(), filesBefore = files();
  const duplicate = new FormData();
  for (const [key, value] of Object.entries({ ...fields, code: 'MC8899' })) duplicate.append(key, value);
  duplicate.append('image', png, 'first.png');
  duplicate.append('image', png, 'second.png');
  const duplicateResponse = await fetch(url + 'device.php?action=create', {
    method: 'POST', headers: { Cookie: admin, 'X-No9-Upload-Check': 'checked' }, body: duplicate,
  });
  const duplicateResult = await duplicateResponse.json();
  ok(duplicateResponse.status === 422 && duplicateResult.errors.image, 'create rejects repeated image despite client-supplied header');
  ok(snap() === rowsBefore && JSON.stringify(files()) === JSON.stringify(filesBefore), 'rejected create leaves database and files unchanged');
  const guestResponse = await fetch(url + 'device.php?action=create', { method: 'POST', body: duplicate });
  ok(guestResponse.status === 401, 'duplicate image still requires authentication');
  if (process.argv.includes('--no8')) {
    await require('./no8-suite.cjs')({ query, url, check, admin, user, api, bin, port, tmp, ready });
  }
  if (process.argv.includes('--no10')) {
    await require('./no10-detail.cjs')({ query, check, admin, user });
    await require('./no10-update.cjs')({ query, url, admin, user, bin, port, ready, ok });
    await require('./no10-image.cjs')({ query, url, admin, api, png, ok });
  }
}
async function waitExit(child) {
  if (child.exitCode === null && child.signalCode === null) await new Promise(resolve => child.once('exit', resolve));
}
main().catch(error => {
  console.error('FAIL after ' + count + ' passes', error);
  process.exitCode = 1;
}).finally(async () => {
  try {
    for (const gateway of gateways) {
      gateway.close();
      gateway.closeAllConnections();
    }
    if (servers[1]) {
      servers[1].kill();
      await waitExit(servers[1]);
    }
    if (owned) run(bin + 'mysqladmin.exe', ['--host=127.0.0.1', '--port=' + port, '-uroot', 'shutdown']);else if (servers[0]) servers[0].kill();
    if (servers[0]) await waitExit(servers[0]);
    const resolved = fs.realpathSync.native(tmp);
    if (path.dirname(resolved) === fs.realpathSync.native(os.tmpdir()) && path.basename(resolved) === path.basename(tmp)) fs.rmSync(resolved, {
      recursive: true,
      force: true,
      maxRetries: 3
    });
  } catch (error) {
    console.error('Cleanup failed', tmp, error);
    process.exitCode = 1;
  }
});
