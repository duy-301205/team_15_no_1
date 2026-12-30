const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');

module.exports = async function runNo8({ query, url, check, admin, user, api, bin, port, tmp, ready }) {
  const rows = Array.from({ length: 23 }, (_, i) =>
    "('TV" + (8000 + i) + "',5,'Fixture " + i + "','isolate No8'," + (i % 2) + ')');
  query('INSERT INTO devices(code,device_type_id,name,description,available_flag) VALUES ' + rows.join(','));
  const id = Number(query("SELECT id FROM devices WHERE code='TV8000'"));
  const loan = (device, returned) => 'INSERT INTO transactions(device_id,user_id,classroom_id,start_transaction_plan,end_transaction_plan,returned_date) VALUES (' +
    device + ',1,1,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY),' + returned + ')';
  query(loan(id, 'NOW()'));
  query(loan(id, 'NULL'));
  query(loan(id + 1, 'NOW()'));
  query("INSERT INTO device_images(device_id,file_name,sort_order) VALUES (" + id + ",'secondary.png',2),(" + id + ",'selected.png',1),(" + id + ",'tie.png',1)");
  await check('No8 list guest', '', 401, '');
  await check('No8 list user', '', 403, user);
  const lookup = (label, params, verify) => check(label, params, 200, admin, body => verify(body.data));
  await lookup('code & representative image', 'q=V8000', d => {
    assert.equal(d.total, 1);
    assert.equal(d.items.length, 1);
    assert.equal(d.items[0].image, 'selected.png');
  });
  await lookup('partial name', 'q=xture%2022', d => assert.equal(d.items[0].code, 'TV8022'));
  await lookup('empty', 'q=absent-no8', d => assert.equal(d.total, 0));
  await lookup('description, default pagination', 'q=isolate', d => {
    assert.deepEqual([d.total,d.items.length,d.page,d.per_page], [23,10,1,10]);
    assert.deepEqual(d.items.map(x => x.code), Array.from({length:10}, (_,i) => 'TV' + (8022-i)));
  });
  await lookup('type, page two of twenty', 'device_type_id=5&page=2&per_page=20', d =>
    assert.deepEqual(d.items.map(x => x.code), ['TV8002','TV8001','TV8000']));
  await lookup('unavailable', 'available_flag=0&q=isolate', d => assert.equal(d.total, 12));
  await lookup('idle including returned', 'borrowed=0&q=isolate&per_page=20&page=2', d => {
    assert.equal(d.total, 22);
    assert.ok(d.items.some(x => x.code === 'TV8001' && x.has_history && !x.borrowed));
  });
  await lookup('all four filters', 'q=isolate&available_flag=0&borrowed=1&device_type_id=5', d =>
    assert.deepEqual(d.items.map(x => x.code), ['TV8000']));
  for (const param of ['available_flag=2','borrowed[]=0','per_page=5','device_type_id=abc','page=0']) {
    await check('invalid ' + param, param, 422);
  }
  const remove = (label, target, status, cookie = admin) =>
    check(label, 'id=' + target, status, cookie, undefined, 'DELETE');
  await remove('delete guest', id, 401, '');
  await remove('delete user', id, 403, user);
  await remove('delete borrowed', id, 409);
  await remove('delete returned', id + 1, 409);
  const dir = path.join(api, 'web/device');
  for (const file of ['unique.png','shared.png']) fs.writeFileSync(path.join(dir,file), file);
  query("INSERT INTO device_images(device_id,file_name) VALUES (" + (id+2) + ",'unique.png'),(" + (id+2) + ",'shared.png'),(" + (id+3) + ",'shared.png')");
  query("CREATE TRIGGER no8_fail BEFORE DELETE ON devices FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture'");
  await remove('rollback', id + 2, 500);
  query('DROP TRIGGER no8_fail');
  assert.equal(query('SELECT COUNT(*) FROM device_images WHERE device_id=' + (id+2)), '2');
  assert.equal(fs.readFileSync(path.join(dir,'unique.png'),'utf8'), 'unique.png');
  await remove('delete unused', id + 2, 200);
  assert.equal(query('SELECT COUNT(*) FROM device_images WHERE device_id=' + (id+2)), '0');
  assert.ok(!fs.existsSync(path.join(dir,'unique.png')) && fs.existsSync(path.join(dir,'shared.png')));
  await remove('already deleted', id + 2, 404);

  // The borrow connection holds the same parent row lock that No17 needs.
  const target = id + 3;
  const writer = spawn(bin + 'mysql.exe', ['--host=127.0.0.1','--port='+port,'-uroot','-BN','--unbuffered','final_course'], { windowsHide:true });
  const exited = new Promise(resolve => writer.once('exit', resolve));
  try {
    writer.stdin.write('START TRANSACTION; SELECT id FROM devices WHERE id=' + target + ' FOR UPDATE; ' +
      loan(target, 'NULL') + "; SELECT GET_LOCK('no8_ready',0);\n");
    await ready(() => assert.notEqual(query("SELECT IS_USED_LOCK('no8_ready')"), 'NULL'));
    const deletion = remove('delete during borrow commit', target, 409);
    try {
      await ready(() => assert.ok(Number(query('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS')) > 0));
    } finally {
      writer.stdin.end('COMMIT;\n');
      await deletion;
    }
  } finally {
    writer.kill();
    await exited;
  }
  if (process.argv.includes('--browser')) {
    await require('./no8-browser.cjs')({ api, tmp, url, admin, query, ready });
  }
};
