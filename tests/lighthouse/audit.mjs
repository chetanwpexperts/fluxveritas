import lighthouse from 'lighthouse';
import { chromium } from 'playwright';
import { mkdir, writeFile, appendFile } from 'node:fs/promises';
import net from 'node:net';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const BASE='http://127.0.0.1:8877';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.APP_ENV!=='testing'||!process.env.RELEASE_TEST_PASSWORD)throw Error('Disposable CI environment required');
const output=new URL('./reports/',import.meta.url);
await mkdir(output,{recursive:true});
const results=[],failures=[];
function requireCheck(ok,message){if(!ok)throw Error(message);}
async function freePort(){
  const server=net.createServer();
  await new Promise((resolve,reject)=>{server.once('error',reject);server.listen(0,'127.0.0.1',resolve);});
  const port=server.address().port;
  await new Promise(resolve=>server.close(resolve));
  return port;
}
const cases=[{name:'landing',path:'/',marker:'Connect your tools.'},{name:'login',path:'/login',marker:'Sign in'},{name:'dashboard',path:'/dashboard',marker:'Synthetic Release Workspace',auth:true}];
for(const device of ['mobile','desktop']){
  for(const item of cases){
    const port=await freePort();
    const profile=await mkdtemp(join(tmpdir(),'outraqhq-lh-'));
    const context=await chromium.launchPersistentContext(profile,{headless:true,viewport:device==='mobile'?{width:390,height:844}:{width:1440,height:900},args:['--remote-debugging-port='+port,'--remote-debugging-address=127.0.0.1']});
    try{
      const page=context.pages()[0]||await context.newPage();
      const cspViolations=[];
      await page.addInitScript(()=>{window.__auditCsp=[];document.addEventListener('securitypolicyviolation',e=>window.__auditCsp.push(e.violatedDirective));});
      if(item.auth){
        await page.goto(BASE+'/login');
        await page.getByLabel('Email',{exact:true}).fill('owner@release.example');
        await page.getByLabel('Password',{exact:true}).fill(process.env.RELEASE_TEST_PASSWORD);
        await page.getByRole('button',{name:'Use accessible question'}).click();
  await page.locator('[data-challenge-question]').waitFor({state:'visible'});
  const question=await page.locator('[data-challenge-question]').innerText();
  const operands=question.match(/What is (\d+) \+ (\d+)\?/);
  if(!operands)throw Error('Missing security question');
  await page.locator('[name="challenge_answer"]').fill(String(Number(operands[1])+Number(operands[2])));
  await page.waitForTimeout(3000);
  await page.getByRole('button',{name:'Sign in',exact:true}).click();
        await page.waitForURL(BASE+'/dashboard');
      }
      const response=await page.goto(BASE+item.path);
      requireCheck(response.status()===200&&page.url()===BASE+item.path,'Unexpected page or redirect: '+item.name);
      requireCheck((await page.locator('main').innerText()).includes(item.marker),'Wrong page content: '+item.name);
      requireCheck(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'Horizontal overflow: '+item.name+' '+device);
      cspViolations.push(...await page.evaluate(()=>window.__auditCsp||[]));
      requireCheck(cspViolations.length===0,'CSP violations: '+item.name+' '+cspViolations.join(','));
      // Persistent context is shared with Lighthouse via CDP. Preserve the synthetic login session.
      const flags={port,hostname:'127.0.0.1',logLevel:'error',output:'json',disableStorageReset:true,onlyCategories:['performance','accessibility','best-practices','seo']};
        const config={extends:'lighthouse:default',settings:device==='desktop'?{formFactor:'desktop',screenEmulation:{mobile:false,width:1350,height:940,deviceScaleFactor:1,disabled:false},throttling:{rttMs:40,throughputKbps:10240,cpuSlowdownMultiplier:1}}:{}};
        const run=await lighthouse(BASE+item.path,flags,config);
        requireCheck(run&&run.lhr&&!run.lhr.runtimeError,'Lighthouse runtime failure: '+item.name);
        const lhr=run.lhr;
        requireCheck((lhr.finalDisplayedUrl||lhr.finalUrl)===BASE+item.path,'Lighthouse audited a redirect: '+item.name);
        const status=lhr.audits['http-status-code'];
        requireCheck(status&&status.score===1,'Lighthouse HTTP status audit failed');
        if(item.auth){requireCheck((await page.goto(BASE+item.path)).status()===200&&page.url()===BASE+item.path,'Authenticated session lost');}
        const scores=Object.fromEntries(Object.entries(lhr.categories).map(([k,v])=>[k,Math.round(v.score*100)]));
        const metrics=Object.fromEntries(['first-contentful-paint','largest-contentful-paint','total-blocking-time','cumulative-layout-shift','speed-index'].map(k=>[k,lhr.audits[k]?.numericValue??null]));
        const gate={performance:80,accessibility:90,'best-practices':85};
        const misses=Object.entries(gate).filter(([k,v])=>scores[k]<v).map(([k,v])=>k+' '+scores[k]+' < '+v);
        // SEO score is reported, not gated, because staging intentionally noindexes.
        const row={page:item.name,device,scores,metrics,failures:misses};
        results.push(row);failures.push(...misses.map(m=>item.name+' '+device+': '+m));
        // Persist selected audit metadata only, not raw report details, cookies or headers.
        const publicAudits=Object.fromEntries(Object.entries(lhr.audits).map(([k,v])=>[k,{id:v.id,title:v.title,score:v.score,scoreDisplayMode:v.scoreDisplayMode,displayValue:v.displayValue,numericValue:v.numericValue}]));
        await writeFile(new URL(item.name+'-'+device+'.json',output),JSON.stringify({page:item.name,device,scores,metrics,audits:publicAudits},null,2));
        console.log(JSON.stringify(row));
    }finally{await context.close();await rm(profile,{recursive:true,force:true});}
  }
}
const lines=['## Lighthouse frontend quality (synthetic CI, laboratory measurements)','','| Page | Device | Performance | Accessibility | Best practices | SEO | LCP ms | CLS | TBT ms |','|---|---|---:|---:|---:|---:|---:|---:|---:|'];
for(const x of results){const s=x.scores,m=x.metrics;lines.push('| '+[x.page,x.device,s.performance,s.accessibility,s['best-practices'],s.seo,Math.round(m['largest-contentful-paint']),m['cumulative-layout-shift'].toFixed(3),Math.round(m['total-blocking-time'])].join(' | ')+' |');}
lines.push('','SEO is reported without a score gate: private staging is intentionally not indexable. INP and real-user Core Web Vitals are not measured by these navigation audits.');
await writeFile(new URL('summary.json',output),JSON.stringify({results,failures},null,2));
if(process.env.GITHUB_STEP_SUMMARY)await appendFile(process.env.GITHUB_STEP_SUMMARY,lines.join('\n')+'\n');
requireCheck(results.length===6,'Incomplete audit matrix');
if(failures.length)throw Error(failures.join('; '));
