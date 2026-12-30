const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

module.exports = async function run({ query, url, admin, api, png, ok }) {
  const dir = path.join(api, 'web/device');
  const code = 'LT04AA';
  const id = Number(query("INSERT INTO devices(code,device_type_id,name,description) VALUES ('LT04AA',2,'fixture','before'); SELECT LAST_INSERT_ID()"));
  const imageRows = () => query('SELECT id,sort_order,file_name FROM device_images WHERE device_id=' + id + ' ORDER BY sort_order,id');
  const listFiles = () => fs.readdirSync(dir).sort().join('\n');
  const snapshot = () => [query('SELECT * FROM devices WHERE id=' + id), imageRows(), listFiles()];
  const bytes = Buffer.from(await png.arrayBuffer());
  const filename = file => path.join(dir,file);
  async function post(action, uploads, status, name = 'fixture') {
    const body = new FormData();
    for (const [key,value] of Object.entries({ code, device_type_id:'2', name, description:'before', available_flag:'1' })) body.append(key,value);
    for (const blob of uploads) body.append('image',blob,'upload.png');
    const res = await fetch(url + 'device.php?action=' + action + '&id=' + id, {method:'POST', headers:{ Cookie:admin }, body});
    const json = await res.json();
    assert.equal(res.status,status,JSON.stringify(json));
    return json.data;
  }
  await post('validate-update',[],422);
  await post('update',[png],200);
  const [imageId,sort,old] = imageRows().split('\t');
  assert.deepEqual(fs.readFileSync(filename(old)),bytes);
  ok(true,'new image restores device without a cover');
  // A second row with the same sort order must stay untouched.
  fs.writeFileSync(filename('secondary-no10.png'),bytes);
  query("INSERT INTO device_images(device_id,sort_order,file_name) VALUES ("+id+","+sort+",'secondary-no10.png')");
  const secondary = imageRows().split(/\r?\n/)[1];
  const initial = snapshot();
  await post('update',[],200);
  assert.deepEqual(snapshot(),initial);
  const preview = await post('validate-update',[png],200,'preview');
  assert.equal(preview.images.length,2);
  assert.deepEqual(snapshot(),initial);
  ok(true,'keep both images and validate replacement without persisting');
  for (const action of ['validate-update','update']) {
    await post(action,[new Blob(['bad'],{type:'image/png'})],422);
    await post(action,[new Blob([bytes,Buffer.alloc(2*1024*1024)],{type:'image/png'})],422);
    await post(action,[png,png],422);
    assert.deepEqual(snapshot(),initial);
    ok(true,action+' rejects fake, oversized and duplicate images');
  }
  query('INSERT INTO transactions(device_id,user_id,classroom_id,start_transaction_plan,end_transaction_plan) VALUES ('+id+',1,1,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY))');
  await post('update',[png],409,'blocked');
  assert.deepEqual(snapshot(),initial);
  query('UPDATE transactions SET returned_date=NOW() WHERE device_id='+id);
  ok(true,'borrow after preview preserves the old cover');
  const backup = dir+'-saved';
  fs.renameSync(dir,backup);
  try {
    fs.writeFileSync(dir,'fixture');
    await post('update',[png],500,'write failure');
  } finally {
    if (fs.existsSync(dir)) fs.unlinkSync(dir);
    fs.renameSync(backup,dir);
  }
  assert.deepEqual(snapshot(),initial);
  ok(true,'file write failure rolls back metadata');
  query("CREATE TRIGGER no10_image_fail BEFORE UPDATE ON device_images FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture'");
  try {
    await post('update',[png],500,'DB failure');
  } finally {
    query('DROP TRIGGER no10_image_fail');
  }
  assert.deepEqual(snapshot(),initial);
  assert.deepEqual(fs.readFileSync(filename(old)),bytes);
  ok(true,'image UPDATE failure rolls back metadata and removes new file');
  const other = Number(query("SELECT id FROM devices WHERE code='MC0017'"));
  query("INSERT INTO device_images(device_id,file_name) VALUES ("+other+",'"+old+"')");
  await post('update',[png],200);
  const [firstRow,secondRow] = imageRows().split(/\r?\n/);
  const [newId,newSort,newName] = firstRow.split('\t');
  assert.deepEqual([newId,newSort,secondRow],[imageId,sort,secondary]);
  assert.notEqual(newName,old);
  assert.deepEqual(fs.readFileSync(filename(newName)),bytes);
  assert.deepEqual(fs.readFileSync(filename(old)),bytes);
  ok(true,'only the representative row changes and shared file remains');
  await post('update',[png],200);
  assert.ok(!fs.existsSync(filename(newName)));
  assert.ok(fs.existsSync(filename(old)));
  assert.deepEqual(fs.readFileSync(filename('secondary-no10.png')),bytes);
  ok(true,'successful commit removes only the superseded unreferenced file');
};
