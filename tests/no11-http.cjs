// Windows XAMPP, Node 22+. Start a disposable local MariaDB and a private PHP server.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn, execFileSync } = require('node:child_process');
const { once } = require('node:events');
const { setTimeout: delay } = require('node:timers/promises');

const root = path.resolve(__dirname, '..');
const xampp = process.env.XAMPP_HOME || 'C:/xampp';
const mysql = path.join(xampp, 'mysql');
const php = path.join(xampp, 'php/php.exe');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'no11-http-'));
const datadir = path.join(tmp, 'data');
const api = path.join(tmp, 'api');
const children = [];
const opts = { windowsHide:true, encoding:'utf8' };
let count = 0;

async function freePort() {
  const server = net.createServer();
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  const port = server.address().port;
  await new Promise(resolve => server.close(resolve));
  return port;
}
async function ready(operation) {
  for (let i=0; ; i++) {
    try { return await operation(); } catch (e) {
      if (i === 59) throw e;
      await delay(150);
    }
  }
}
function start(exe,args) {
  const child = spawn(exe,args,{windowsHide:true,stdio:'ignore'});
  children.push(child);
}
async function main() {
  const port = await freePort();
  const sql = input => execFileSync(path.join(mysql,'bin/mysql.exe'),
    ['--host=127.0.0.1','--port='+port,'-uroot','--default-character-set=utf8mb4','-BN'],
    {...opts,input,stdio:['pipe','pipe','pipe']}).trim();
  execFileSync(path.join(mysql,'bin/mysql_install_db.exe'),['--datadir='+datadir,'--port='+port],opts);
  start(path.join(mysql,'bin/mysqld.exe'),['--no-defaults','--basedir='+mysql,'--datadir='+datadir,'--port='+port,'--bind-address=127.0.0.1']);
  const actual = await ready(() => sql('SELECT @@datadir'));
  assert.equal(fs.realpathSync.native(actual.replaceAll('\\\\','\\')),fs.realpathSync.native(datadir));
  for (const file of ['schema.sql','seed.sql']) sql(fs.readFileSync(path.join(root,'database',file),'utf8'));
  const query = statement => sql('USE final_course; '+statement);
  fs.cpSync(path.join(root,'final-api/app'),path.join(api,'app'),{recursive:true});
  const config = path.join(api,'app/common/db.php');
  const source = fs.readFileSync(config,'utf8');
  assert.ok(source.includes("'port' => 3306"));
  fs.writeFileSync(config,source.replace("'port' => 3306","'port' => "+port));
  const webPort = await freePort();
  start(php,['-d','session.save_path='+tmp,'-S','127.0.0.1:'+webPort,'-t',api]);
  const base = 'http://127.0.0.1:'+webPort+'/app/controller/';
  const endpoint = base+'borrow_history.php';
  await ready(async () => assert.equal((await fetch(endpoint)).status,401));
  async function login(login,password) {
    const res = await fetch(base+'auth.php?action=login',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({login,password})});
    assert.equal(res.status,200);
    return res.headers.get('set-cookie').split(';')[0];
  }
  const admin = await login('admin','Admin123');
  const user = await login('teacher@example.com','User1234');
  async function check(label,params,status,verify=()=>{},cookie=admin) {
    const res = await fetch(endpoint+'?'+params,{headers:{Cookie:cookie}});
    const json = await res.json();
    assert.equal(res.status,status,label);
    assert.equal(json.code,status);
    verify(json.data);
    console.log('PASS',++count,label);
  }
  await check('guest','',401,undefined,'');
  await check('user','',403,undefined,user);
  await check('empty','',200,d=>assert.deepEqual(d,{items:[],page:1,per_page:10,total:0}));
  query("INSERT INTO devices(code,name,device_type_id,description) VALUES ('MC0001','Máy chiếu',1,'demo'),('LT0001','Laptop',2,'demo')");
  const fixture = Array.from({length:12},(_,i) => {
    const owner = i===11 ? 2 : 1;
    return '('+[owner,owner,owner,"'2026-01-01 09:00:00'","'2026-01-01 11:00:00'","'ghi chú mượn'",
      i===11?'NULL':"'2026-01-01 10:30:00'",i===11?'NULL':"'ghi chú trả'"].join(',')+')';
  });
  query('INSERT INTO transactions(device_id,user_id,classroom_id,start_transaction_plan,end_transaction_plan,borrow_note,returned_date,return_note) VALUES '+fixture.join(','));
  query("INSERT INTO transaction_images(transaction_id,type,file_name) VALUES (11,1,'a.png'),(11,1,'b.png'),(11,2,'c.png')");
  await check('descending default page and total','',200,d=>{
    assert.deepEqual(d.items.map(t=>t.id),[12,11,10,9,8,7,6,5,4,3]);
    assert.equal(d.total,12);
  });
  await check('open loan joins','device=LT0',200,d=>{
    assert.equal(d.total,1);
    const t = d.items[0];
    assert.deepEqual([t.id,t.device_code,t.device_name,t.borrower_name,t.borrower_email,t.classroom_name,t.building,t.returned_date,t.return_note],
      [12,'LT0001','Laptop','Trần Quốc Huy','pending@example.com','Phòng học 2','T3',null,null]);
  });
  await check('returned loan and multiple images','device='+encodeURIComponent('chiếu')+'&per_page=20',200,d=>{
    assert.equal(d.total,11);
    assert.deepEqual(d.items.map(t=>t.id),Array.from({length:11},(_,i)=>11-i));
    const t=d.items[0];
    assert.deepEqual([t.start_transaction_plan,t.end_transaction_plan,t.returned_date,t.borrow_note,t.return_note],
      ['2026-01-01 09:00:00','2026-01-01 11:00:00','2026-01-01 10:30:00','ghi chú mượn','ghi chú trả']);
  });
  await check('borrower partial name','borrower='+encodeURIComponent('Quốc'),200,d=>assert.deepEqual(d.items.map(t=>t.id),[12]));
  await check('email plus device','borrower=acher%40&device=MC0',200,d=>assert.equal(d.total,11));
  await check('filters intersect','device=Laptop&borrower=teacher',200,d=>assert.equal(d.total,0));
  await check('second page','page=2',200,d=>assert.deepEqual(d.items.map(t=>t.id),[2,1]));
  await check('page beyond end','page=3',200,d=>assert.deepEqual(d,{items:[],total:12,page:3,per_page:10}));
  await check('invalid page','page=0',422);
  await check('invalid page size','per_page=5',422);
  await check('invalid filter','borrower[]=bad',422);
  query("INSERT INTO device_images(device_id,file_name) VALUES (1,'cover-only.jpg')");
  query("INSERT INTO transaction_images(transaction_id,type,file_name,sort_order) VALUES " +
    "(12,1,'open-last.jpg',4),(12,1,'open-first.jpg',1),(11,2,'return-first.jpg',0)," +
    "(10,1,'another-loan.jpg',2),(2,2,'page2.jpg',1),(2,2,'page2-second.jpg',2)");
  const names = images => images.map(image => image.file_name);
  await check('open loan has ordered borrow images only','device=LT',200,d=>{
    assert.deepEqual(names(d.items[0].borrow_images),['open-first.jpg','open-last.jpg']);
    assert.deepEqual(d.items[0].return_images,[]);
  });
  await check('returned loan separates phases and orders ties by id','device=MC',200,d=>{
    const t=d.items[0];
    assert.equal(t.id,11);
    assert.deepEqual(t.borrow_images,[
      {id:1,file_name:'a.png',sort_order:1},{id:2,file_name:'b.png',sort_order:1}
    ]);
    assert.deepEqual(names(t.return_images),['return-first.jpg','c.png']);
  });
  await check('same device, different loan images','device=MC',200,d=>{
    const t=d.items.find(row=>row.id===10);
    assert.deepEqual(names(t.borrow_images),['another-loan.jpg']);
    assert.deepEqual(t.return_images,[]);
  });
  await check('no transaction photos despite device cover','device=MC',200,d=>{
    const t=d.items.find(row=>row.id===9);
    assert.deepEqual([t.borrow_images,t.return_images],[[],[]]);
  });
  await check('page with multiple photos retains count and boundaries','page=2',200,d=>{
    assert.equal(d.total,12);
    assert.deepEqual(d.items.map(t=>t.id),[2,1]);
    assert.deepEqual(names(d.items[0].return_images),['page2.jpg','page2-second.jpg']);
    assert.deepEqual(d.items[1].return_images,[]);
  });
  if (process.argv.includes('--browser')) {
    await require('./no11-browser.cjs')({ api, tmp, url:base, admin, user, ready });
  }
}
main().catch(e=>{console.error(e);process.exitCode=1;}).finally(async()=>{
  for (const child of children.reverse()) {
    if (child.exitCode===null && child.signalCode===null) {
      const stopped=once(child,'exit');
      child.kill();
      await stopped;
    }
  }
  if (path.dirname(fs.realpathSync.native(tmp))===fs.realpathSync.native(os.tmpdir())) {
    fs.rmSync(tmp,{recursive:true,force:true,maxRetries:3});
  }
});
