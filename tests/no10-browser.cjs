const assert = require('node:assert/strict');

module.exports = async function demo({ evaluate, until, cdp, origin, query, name, value }) {
  const idFor = code => Number(query("SELECT id FROM devices WHERE code='" + code + "'"));
  const pathFor = id => '/admin/devices/' + id + '/edit';
  const idle = idFor('MC12AB');
  const unavailable = idFor('MC00ZZ');
  // The preceding No8 demo ends on the live No9 form.
  await until("!q('#device-type').disabled && q('#device-type').options.length>1");
  await evaluate("q('#device-type').value='1';q('#device-type').dispatchEvent(new Event('change',{bubbles:true}))");
  await until("/^MC[0-9]{4}$/.test(q('#device-code').value)");
  await evaluate("q('form').requestSubmit()");
  await until("!!q('.form-error') && !q('fieldset').disabled");
  await cdp('Page.navigate',{url:origin + '/admin/devices'});
  await until("!!document.querySelector('tbody')");
  await evaluate(`window.q=s=>document.querySelector(s);const input=q('form input');
    input.value='MC12AB';input.dispatchEvent(new Event('input',{bubbles:true}));q('form').requestSubmit()`);
  await until("q('tbody a')?.pathname===" + JSON.stringify(pathFor(idle)));
  await evaluate("q('tbody a').click()");
  await until("q('#device-code')?.value==='MC12AB' && q('figure img')?.naturalWidth>0");
  assert.deepEqual(await evaluate("[q('#device-name').value,q('#device-description').value,q('#device-type').value,q('fieldset input[type=checkbox]').checked]"),
    ['Máy chiếu','Dòng 1\nDòng 2','1',true]);
  await until("!!q('form button[type=submit]') && !!q('form input[type=file]') && !q('fieldset').disabled");
  // Deliver an obsolete response after switching IDs on the same Vue instance.
  await evaluate(`window.go=p=>{history.pushState({},'',p);dispatchEvent(new PopStateEvent('popstate'))};
    window.originalFetch=window.fetch;window.fetch=async (...args)=>{
      const response=await originalFetch(...args);
      if(new URL(args[0],location.href).searchParams.get('id')==='${unavailable}') {
        await new Promise(resolve=>window.releaseDetail=resolve);
      }
      return response;
    };go('${pathFor(unavailable)}')`);
  await until("!!window.releaseDetail && !q('#device-code') && document.body.innerText.includes('Đang tải thông tin')");
  await evaluate("go('" + pathFor(idle) + "')");
  await until("q('#device-code')?.value==='MC12AB'");
  await evaluate("releaseDetail();window.fetch=originalFetch");
  await new Promise(resolve => setTimeout(resolve,100));
  assert.equal(await evaluate("q('#device-code').value"),'MC12AB');
  for (const [id, text] of [[idFor('TV8000'),'đang được mượn'],[2147483647,'Không tìm thấy thiết bị']]) {
    await cdp('Page.navigate',{url:origin + pathFor(id)});
    await until("document.querySelector('[role=alert]')?.textContent.includes(" + JSON.stringify(text) + ")");
    await until("!!document.querySelector('a[href=\"/admin/devices\"]') && !document.querySelector('form')");
  }
  await cdp('Page.navigate',{url:origin + pathFor(unavailable)});
  await until("document.querySelector('#device-code')?.value==='MC00ZZ' && !document.querySelector('fieldset input[type=checkbox]').checked");
  await evaluate("document.querySelector('a[href=\"/admin/devices\"]').click()");
  await until("!!document.querySelector('tbody')");
  await require('./no10-edit-flow.cjs')({ evaluate, until, cdp, origin, query, id: idFor('MC7777') });
  for (const status of [403,401]) {
    await cdp('Network.setCookie',{name,value,url:origin,path:'/'});
    await cdp('Page.navigate',{url:origin+'/admin/devices'});
    await until("!!document.querySelector('tbody a')");
    await evaluate(`const original=window.fetch;window.fetch=(url,opts)=>new URL(url,location.href).searchParams.has('id')
      ? Promise.resolve(new Response(JSON.stringify({success:false,code:${status},message:'session changed'}),{status:${status},headers:{'Content-Type':'application/json'}}))
      : original(url,opts);document.querySelector('tbody a').click()`);
    await until("location.pathname==='/login'" + (status===403 ? " && location.search.includes('forbidden')" : ""));
  }
  console.log('PASS UI No9 suggestion and validation; No10 prefill, original image, direct URLs, stale response, navigation and errors');
};
