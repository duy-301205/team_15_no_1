const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');

module.exports = async function run({ query, url, admin, user, bin, port, ready, ok }) {
  const id = Number(query("SELECT id FROM devices WHERE code='MC12AB'"));
  const original = { code:'MC12AB', device_type_id:'1', name:'Máy chiếu', description:'Dòng 1\nDòng 2', available_flag:'1' };
  const revised = { code:'LT10XY', device_type_id:'2', name:'Máy mới', description:'Mô tả mới', available_flag:'0' };
  const device = () => query('SELECT * FROM devices WHERE id=' + id);
  const images = () => query('SELECT * FROM device_images WHERE device_id=' + id + ' ORDER BY id');
  const history = () => query('SELECT * FROM transactions WHERE device_id=' + id + ' ORDER BY id');
  const before = device(), photos = images();
  async function post(action, fields, status, target=id, cookie=admin) {
    const body = new FormData();
    for (const [key,value] of Object.entries(fields)) body.append(key,value);
    const response = await fetch(url + 'device.php?action=' + action + '&id=' + target,
      { method:'POST', headers:{ Cookie:cookie }, body });
    const result = await response.json();
    assert.equal(response.status,status,JSON.stringify(result));
    assert.equal(result.code,status);
    return result;
  }
  for (const action of ['validate-update','update']) {
    await post(action,original,401,id,'');
    await post(action,original,403,id,user);
    await post(action,original,404,2147483647);
    await post(action,original,422,'abc');
    for (const [field,value] of Object.entries({ code:'MC0001', available_flag:'2', device_type_id:'999999', name:'', description:'a'.repeat(1001) })) {
      assert.ok((await post(action,{...original,[field]:value},422)).errors[field]);
    }
    assert.ok((await post(action,{...original,code:'LT1234'},422)).errors.code);
    assert.ok((await post(action,{...original,image:new Blob(['test'])},422)).errors.image);
    ok(device()===before && images()===photos,action+' permissions and invalid input preserve device and images');
  }
  const empty = Number(query("SELECT id FROM devices WHERE code='MC0017'"));
  for (const action of ['validate-update','update']) assert.ok((await post(action,original,422,empty)).errors.image);
  ok(true,'device without images rejected');
  await post('validate-update',original,200);
  assert.equal((await post('update',original,200)).data.id,id);
  ok(device()===before && images()===photos,'unchanged code and no-op update');

  const preview = await post('validate-update',revised,200);
  ok(preview.data.code===revised.code && preview.data.images.length>0 && device()===before,'preview new type and code without writing');
  const loan = 'INSERT INTO transactions(device_id,user_id,classroom_id,start_transaction_plan,end_transaction_plan) VALUES (' +
    id + ',1,1,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY))';
  // Hold the borrow transaction open until the HTTP update is waiting on its row lock.
  const writer = spawn(bin+'mysql.exe',['--host=127.0.0.1','--port='+port,'-uroot','-BN','--unbuffered','final_course'],{windowsHide:true});
  const exited = new Promise(resolve=>writer.once('exit',resolve));
  try {
    writer.stdin.write('START TRANSACTION; SELECT id FROM devices WHERE id='+id+' FOR UPDATE; '+loan+"; SELECT GET_LOCK('no10_borrow_ready',0);\n");
    await ready(()=>assert.notEqual(query("SELECT IS_USED_LOCK('no10_borrow_ready')"),'NULL'));
    const update = post('update',revised,409);
    try {
      await ready(()=>assert.ok(Number(query('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS'))>0));
    } finally {
      writer.stdin.end('COMMIT;\n');
      await update;
    }
  } finally {
    writer.kill();
    await exited;
  }
  await post('validate-update',revised,409);
  ok(device()===before && images()===photos,'borrow after preview blocks waiting update and subsequent validation');
  query('UPDATE transactions SET returned_date=NOW() WHERE device_id='+id);
  const returned = history();
  query("CREATE TRIGGER no10_fail AFTER UPDATE ON devices FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture rollback'");
  try {
    await post('update',revised,500);
    ok(device()===before && history()===returned && images()===photos,'database error rolls back changes');
  } finally {
    query('DROP TRIGGER no10_fail');
  }
  await post('update',revised,200);
  ok(query('SELECT code,device_type_id,name,description,available_flag FROM devices WHERE id='+id)===
    [revised.code,2,revised.name,revised.description,0].join('\t') && history()===returned && images()===photos,
    'update type, code, name, description and availability preserves images and returned loan');
};
