// Run from the fork root with Playwright on NODE_PATH. No remote services.
const { chromium } = require('playwright')
;(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_BIN ? { executablePath: process.env.CHROMIUM_BIN } : {})
  try {
    const fs=require('node:fs'),assert=require('node:assert/strict')
    const metric=fs.readFileSync('ocn/metrika/ocn_metrika.ocmod/catalog/view/template/analytics/metrika.twig','utf8')
      .replace(/{% for push[\s\S]*?{% endfor %}/,'').replace(/{% else %}[\s\S]*?{% endif %}/,'').replace(/{%.*?%}/g,'').replace('{{ counter_id }}','1').replace('{{ options }}','{}')
    const captcha=fs.readFileSync('ocn/captcha_yandex/ocn_captcha_yandex.ocmod/catalog/view/template/captcha/yandex.twig','utf8').split('{% endif %}').pop().replace('{{ script }}','https://example.invalid/captcha')
    for(const width of [1440,390]){
     const page=await b.newPage({viewport:{width,height:900}})
     await page.route('**/*',r=>r.abort())
     page.on('pageerror',e=>console.log(e.message))
     await page.setContent('<div id="cookie"><button value="?agree=0">Reject</button><button value="?agree=1">Accept</button></div><form><div class="ocn-captcha-yandex" data-invisible="0"></div></form>')
     await page.evaluate(()=>{
      window.demo={resets:0,token:'example'}
      window.smartCaptcha={render(){return 1},subscribe(){},getResponse(){return demo.token},reset(){demo.resets++;demo.token=''}}
      window.fetch=async action=>new Response(JSON.stringify(action==='fail'?{error:true}:{ocn_metrika:[{ecommerce:{[action]:{products:[{id:40}]}}}]}),{headers:{'Content-Type':'application/json'}})
     })
     for(const src of [captcha,metric])await page.addScriptTag({content:src.slice(src.indexOf('>')+1,src.lastIndexOf('</script>'))})
     await page.getByText('Reject').click()
     assert.equal(await page.evaluate(()=>!!window.ocnMetrika),false)
     await page.getByText('Accept').click()
     await page.getByText('Accept').click()
     const actual=await page.evaluate(async()=>{
      for(const action of ['fail','add','remove']){
       const body=new FormData()
       if(action!=='remove') {demo.token=action;body.set('smart-token',action)}
       await fetch(action,{body})
      }
      return demo.resets
     })
     assert.equal(actual,2)
     await page.waitForFunction(()=>window.dataLayer?.length>=2,null,{timeout:2000})
     assert.deepEqual(await page.evaluate(()=>window.dataLayer.map(x=>Object.keys(x.ecommerce)[0])),['add','remove'])
     console.log('OK',width,'consent, 2 resets, 1 add, 1 remove')
     await page.close()
    }
  } finally {
    await b.close()
  }
})().catch(error => { console.error(error); process.exitCode = 1 })
