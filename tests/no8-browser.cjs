const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');
const { pathToFileURL } = require('node:url');

module.exports = async function demo({ api, tmp, url, admin, query, ready }) {
  const root = path.resolve('final-frontend');
  const origin = new URL(url).origin;
  const vite = await import(pathToFileURL(path.join(root, 'node_modules/vite/dist/node/index.js')));
  await vite.build({ root, logLevel:'error', define:{ 'import.meta.env.VITE_API_BASE_URL':JSON.stringify(origin) },
    build:{ outDir:api, emptyOutDir:false } });
  // Allow the ephemeral browser origin only in the isolated API copy.
  const config = path.join(api,'app/common/api.php');
  fs.writeFileSync(config, fs.readFileSync(config,'utf8').replace('http://127.0.0.1:5173',origin));
  const profile = path.join(tmp, 'browser');
  const edge = spawn(path.join(process.env['ProgramFiles(x86)'], 'Microsoft/Edge/Application/msedge.exe'),
    ['--headless=new','--disable-gpu','--no-first-run','--disable-extensions','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],
    { stdio:'ignore', windowsHide:true });
  const exited = new Promise(resolve => edge.once('exit', resolve));
  let ws;
  try {
    const port = await ready(() => fs.readFileSync(path.join(profile,'DevToolsActivePort'),'utf8').split('\n')[0].trim());
    const tabs = await (await fetch('http://127.0.0.1:'+port+'/json/list')).json();
    ws = new WebSocket(tabs.find(t => t.type === 'page').webSocketDebuggerUrl);
    await new Promise((resolve,reject) => { ws.onopen=resolve; ws.onerror=reject; });
    const pending = new Map();
    let seq = 0;
    ws.onmessage = e => {
      const m = JSON.parse(e.data);
      if (!pending.has(m.id)) return;
      const {resolve,reject} = pending.get(m.id);
      pending.delete(m.id);
      if (m.error) reject(Error(m.error.message)); else resolve(m.result);
    };
    function cdp(method, params={}) {
      const id = ++seq;
      return new Promise((resolve,reject) => {
        pending.set(id,{resolve,reject});
        ws.send(JSON.stringify({id,method,params}));
      });
    }
    async function evaluate(expression) {
      const response = await cdp('Runtime.evaluate',{expression,returnByValue:true});
      if (response.exceptionDetails) throw Error(response.exceptionDetails.exception?.description || expression);
      return response.result.value;
    }
    const until = expression => ready(async () => assert.ok(await evaluate(expression),expression));
    const [name,value] = admin.split('=');
    await cdp('Network.setCookie',{name,value,url:origin,path:'/'});
    await cdp('Page.navigate',{url:origin + '/admin'});
    await until("!!document.querySelector('a[href=\"/admin/devices\"]')");
    await evaluate("document.querySelector('a[href=\"/admin/devices\"]').click()");
    await until("document.querySelectorAll('tbody tr').length===10");
    await evaluate(`window.q=s=>document.querySelector(s);window.btn=t=>[...document.querySelectorAll('button')].find(b=>b.textContent.trim()===t);
      window.search=text=>{const input=q('form input');input.value=text;input.dispatchEvent(new Event('input',{bubbles:true}));q('form').requestSubmit()}`);
    await evaluate("search('TV8000')");
    await until("q('tbody')?.innerText.includes('TV8000') && !q('tbody button')");
    await until("q('tbody').innerText.includes('Ảnh không tải được')");
    await evaluate("search('TV8021')");
    await until("q('tbody')?.innerText.includes('TV8021') && !!btn('Xóa')");
    await evaluate("btn('Xóa').click()");
    query("INSERT INTO transactions(device_id,user_id,classroom_id,start_transaction_plan,end_transaction_plan) SELECT id,1,1,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY) FROM devices WHERE code='TV8021'");
    await until("!!btn('Xác nhận xóa')");
    await evaluate("btn('Xác nhận xóa').click()");
    await until("q('[role=alert]')?.innerText.includes('lịch sử mượn') && q('tbody')?.innerText.includes('Đang mượn') && !q('tbody button')");
    console.log('PASS UI missing image fallback and concurrent borrow while confirming delete');
    await evaluate("search('TV8022')");
    await until("q('tbody')?.innerText.includes('TV8022') && !!btn('Xóa')");
    await evaluate("btn('Xóa').click()");
    await until("!!q('[role=alertdialog]')");
    await evaluate("btn('Hủy').click()");
    assert.equal(query("SELECT COUNT(*) FROM devices WHERE code='TV8022'"),'1');
    await cdp('Emulation.setDeviceMetricsOverride',{width:375,height:812,deviceScaleFactor:1,mobile:true});
    await until("document.documentElement.scrollWidth<=375 && btn('Xóa').getBoundingClientRect().right<=375");
    await evaluate("btn('Xóa').click()");
    await until("!!btn('Xác nhận xóa')");
    await evaluate("btn('Xác nhận xóa').click()");
    await until("document.body.innerText.includes('Không tìm thấy thiết bị.') && !q('[role=alertdialog]')");
    assert.equal(query("SELECT COUNT(*) FROM devices WHERE code='TV8022'"),'0');
    await evaluate("q('a[href=\"/admin/devices/create\"]').click()");
    await until("!!document.querySelector('#device-type')");
    if (process.argv.includes('--no10')) {
      await require('./no10-browser.cjs')({ evaluate, until, cdp, origin, query, name, value });
    }
    console.log('PASS UI Admin menu, desktop search, borrowed actions, cancel, 375px, confirm, refresh and No9');
  } finally {
    if (ws) ws.close();
    edge.kill();
    await exited;
  }
};
