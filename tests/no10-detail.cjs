const assert = require('node:assert/strict');

module.exports = async function testDetail({ query, check, admin, user }) {
  const id = Number(query("INSERT INTO devices(code,name,description,device_type_id,available_flag) VALUES ('LT10AA','Laptop No10','Máy thử',2,0); SELECT LAST_INSERT_ID()"));
  const detail = 'id=' + id;
  await check('No10 guest', detail, 401, '');
  await check('No10 user', detail, 403, user);
  for (const value of ['0', '-1', 'abc', '', '1.5']) {
    await check('No10 invalid id ' + value, 'id=' + value, 422);
  }
  await check('No10 array id', 'id[]=1', 422);
  await check('No10 missing device', 'id=2147483647', 404);
  await check('No10 idle unavailable device without images', detail, 200, admin, ({ data }) => {
    assert.deepEqual(data, {
      id, code:'LT10AA', name:'Laptop No10', description:'Máy thử', device_type_id:2,
      type_code:'LT', type_name:'Laptop', available_flag:false, borrowed:false, images:[],
    });
  });
  query("INSERT INTO device_images(device_id,file_name,sort_order) VALUES (" + id + ",'last.png',2),(" + id + ",'first.jpg',1),(" + id + ",'tie.gif',1)");
  query('INSERT INTO transactions(device_id,user_id,classroom_id,start_transaction_plan,end_transaction_plan) VALUES (' + id + ',1,1,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY))');
  await check('No10 active loan', detail, 409);
  query('UPDATE transactions SET returned_date=NOW() WHERE device_id=' + id);
  await check('No10 returned device with ordered images', detail, 200, admin, ({ data }) => {
    assert.equal(data.borrowed, false);
    assert.deepEqual(data.images.map(i => [i.file_name,i.sort_order]), [['first.jpg',1],['tie.gif',1],['last.png',2]]);
    assert.ok(data.images.every(i => Number.isInteger(i.id)) && data.images[0].id < data.images[1].id);
  });
};
