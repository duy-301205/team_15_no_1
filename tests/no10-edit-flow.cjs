const assert = require('node:assert/strict');

module.exports = async function demo({ evaluate, until, cdp, origin, query, id }) {
  const cover = () => query('SELECT file_name FROM device_images WHERE device_id='+id+' ORDER BY sort_order,id LIMIT 1');
  const initialImage = cover();
  const edit = async () => {
    await cdp('Page.navigate',{url:origin+'/admin/devices/'+id+'/edit'});
    await until("document.querySelector('#device-code')?.value==='MC7777'");
    await evaluate(`window.q=s=>document.querySelector(s);window.submit=()=>q('form').requestSubmit();
      window.setName=text=>{q('#device-name').value=text;q('#device-name').dispatchEvent(new Event('input',{bubbles:true}))};
      window.writes=0;const original=fetch;window.fetch=(u,...rest)=>{
        if(new URL(u,location.href).searchParams.get('action')==='update')writes++;
        return original(u,...rest)
      }`);
  };
  await edit();
  await evaluate("setName('');submit()");
  await until("!!q('.form-error')");
  await evaluate("setName('Demo No10');if(q('fieldset input[type=checkbox]').checked)q('fieldset input[type=checkbox]').click();submit()");
  await until("q('dl')?.innerText.includes('Đang hỏng')");
  await evaluate("submit();submit()");
  await until("document.body.innerText.includes('Hoàn tất')");
  assert.equal(await evaluate('writes'),1);
  assert.equal(cover(),initialImage);
  await evaluate("q('a[href=\"/admin/devices\"]').click()");
  await until("!!q('form.filters')");
  await evaluate("const input=q('.filters input');input.value='MC7777';input.dispatchEvent(new Event('input',{bubbles:true}));q('form').requestSubmit()");
  await until("q('tbody')?.innerText.includes('Demo No10') && q('tbody').innerText.includes('Đang hỏng')");

  await edit();
  await evaluate(`const bytes=Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jx1sAAAAASUVORK5CYII='), c=>c.charCodeAt(0));
    const transfer=new DataTransfer();transfer.items.add(new File([bytes],'demo.png',{type:'image/png'}));
    q('#replacement').files=transfer.files;q('#replacement').dispatchEvent(new Event('change'));setName('Đổi ảnh');submit()`);
  await until("!!q('dl') && q('figure img').src.startsWith('blob:')");
  await evaluate("window.previewUrl=q('figure img').src;q('footer button[type=button]').click()");
  await until("q('#device-name')?.value==='Đổi ảnh' && q('figure img').src===previewUrl && q('figcaption').textContent==='demo.png'");
  await evaluate("submit()");
  await until("!!q('dl')");
  await evaluate("submit()");
  await until("document.body.innerText.includes('Hoàn tất')");
  assert.notEqual(cover(),initialImage);
  await edit();
  await until("q('figure img')?.naturalWidth>0 && q('#device-name').value==='Đổi ảnh'");
  await evaluate("setName('Không được lưu');submit()");
  await until("!!q('dl')");
  query('INSERT INTO transactions(device_id,user_id,classroom_id,start_transaction_plan,end_transaction_plan) VALUES ('+id+',1,1,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY))');
  await evaluate("submit()");
  await until("q('[role=alert]')?.textContent.includes('đang được mượn') && !q('form')");
  assert.equal(query('SELECT name FROM devices WHERE id='+id),'Đổi ảnh');
  console.log('PASS UI No10 validation, keep cover, double submit, No8 unavailable, replace cover, edit again, concurrent borrow 409');
};
