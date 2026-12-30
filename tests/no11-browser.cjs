const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');
const { pathToFileURL } = require('node:url');

module.exports = async function demo({ api, tmp, url, admin, user, ready }) {
  const root = path.resolve(__dirname,'../final-frontend');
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
    const files = path.join(api,'web/borrow');
    fs.mkdirSync(files,{recursive:true});
    const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jx1sAAAAASUVORK5CYII=','base64');
    for (const file of ['open-first.jpg','open-last.jpg','a.png','b.png','c.png']) fs.writeFileSync(path.join(files,file),pixel);
    async function session(cookie) {
      const [name,value] = cookie.split('=');
      await cdp('Network.setCookie',{name,value,url:origin,path:'/'});
    }
    const route='/admin/transactions/history';
    const navigate = pathname => cdp('Page.navigate',{url:origin+pathname});
    await navigate(route);
    await until("location.pathname==='/login'");
    await session(user);
    await navigate(route);
    await until("location.pathname==='/login' && location.search.includes('forbidden')");
    await session(admin);
    await navigate('/admin');
    await until("!!document.querySelector('a[href=\""+route+"\"]')");
    await evaluate("document.querySelector('a[href=\""+route+"\"]').click()");
    await until("document.querySelectorAll('tbody tr').length===10");
    await evaluate(`window.q=s=>document.querySelector(s); window.rows=()=>[...document.querySelectorAll('tbody tr')];
      window.findButton=t=>[...document.querySelectorAll('button')].find(b=>b.textContent.trim()===t);
      window.search=(device,borrower)=>{const inputs=document.querySelectorAll('form input');
        for(const [i,text] of [device,borrower].entries()){ inputs[i].value=text; inputs[i].dispatchEvent(new Event('input',{bubbles:true})) }
        q('form').requestSubmit()}`);
    await until("rows()[0].innerText.includes('Đang mượn') && rows()[1].innerText.includes('Đã trả') && rows()[1].innerText.includes('ghi chú trả')");
    await until("rows()[0].querySelectorAll('img').length===2 && rows()[0].querySelector('img').naturalWidth>0");
    await until("rows()[1].innerText.includes('không tải được') && rows()[1].querySelector('img[src$=\"c.png\"]')!==null");
    await evaluate("rows()[0].querySelector('.photos button').click()");
    await until("q('dialog').open && q('dialog img').src.endsWith('/web/borrow/open-first.jpg')");
    await evaluate("findButton('Đóng').click()");
    await until("!q('dialog').open");
    await evaluate("findButton('Sau').click()");
    await until("q('nav').innerText.includes('Trang 2/2') && rows().length===2 && rows()[0].cells[0].textContent==='11'");
    await evaluate("q('nav select').value='20';q('nav select').dispatchEvent(new Event('change',{bubbles:true}))");
    await until("rows().length===12 && q('nav').innerText.includes('Trang 1/1')");
    await evaluate("search('LT','pending@')");
    await until("rows().length===1 && rows()[0].innerText.includes('LT0001')");
    await evaluate("search('LT','teacher')");
    await until("document.body.innerText.includes('Không tìm thấy lượt mượn.')");
    await evaluate(`window.originalFetch=fetch;window.fetch=async (url,opts)=>{
      const res=await originalFetch(url,opts);
      if(new URL(url,location.href).searchParams.get('device')==='LT')await new Promise(r=>window.release=r);
      return res};search('LT','')`);
    await until("!!window.release && !!q('[role=status]')");
    await evaluate("search('MC','teacher')");
    await until("rows().length===11 && rows()[0].innerText.includes('MC0001')");
    await evaluate("release();window.fetch=originalFetch");
    await new Promise(resolve=>setTimeout(resolve,100));
    assert.equal(await evaluate("rows().length"),11);
    await evaluate("window.fetch=()=>Promise.reject(Error('offline'));search('LT','')");
    await until("!!q('[role=alert]') && !!findButton('Thử lại')");
    await evaluate("window.fetch=originalFetch;findButton('Thử lại').click()");
    await until("rows().length===1 && rows()[0].innerText.includes('LT0001')");
    await cdp('Emulation.setDeviceMetricsOverride',{width:375,height:812,deviceScaleFactor:1,mobile:true});
    await until("document.documentElement.scrollWidth<=375 && rows()[0].getBoundingClientRect().right<=375");
    console.log('PASS Edge: guest/user guards, Admin Home, both states, grouped photos, popup, missing image, combined filters, empty, pagination, stale response, retry and 375px');
  } finally {
    if (ws) ws.close();
    edge.kill();
    await exited;
  }
};
