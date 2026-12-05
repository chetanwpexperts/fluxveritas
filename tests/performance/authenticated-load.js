import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend, Counter } from 'k6/metrics';
import exec from 'k6/execution';

const BASE='http://127.0.0.1:8878';
const fixtures=JSON.parse(open('./http-fixture.json'));
const mode=__ENV.LOAD_MODE||'';
const clients=Number(__ENV.LOAD_CLIENTS||0);
if(!['mixed','limits'].includes(mode)||![1,10,25,50].includes(clients))throw Error('Invalid isolated load configuration');
const valid=new Rate('valid_response');
const latency=new Trend('application_latency',true);
const unexpected=new Counter('unexpected_status');
const requests=new Counter('application_requests');
const throttled=new Counter('expected_throttles');
const stage=mode==='mixed';
export const options={
  scenarios:{work:{executor:'per-vu-iterations',vus:mode==='limits'?1:clients,iterations:mode==='limits'?1:3,maxDuration:'15m'}},
  thresholds:stage?{
    valid_response:['rate==1'],unexpected_status:['count==0'],application_latency:['p(95)<2000','p(99)<5000'],checks:['rate==1'],application_requests:['count=='+(clients*18)],
  }:{checks:['rate==1'],expected_throttles:['count==1']},
  summaryTrendStats:['avg','min','med','max','p(95)','p(99)'],
  noCookiesReset:true,
  discardResponseBodies:false,
};
const sessionData=JSON.parse(open('./http-sessions.json'));
function apply(cookies){
  const jar=http.cookieJar();
  for(const [name,values] of Object.entries(cookies)){for(const value of values){jar.set(BASE,name,value,{path:'/'});}}
}
function request(path,account,marker){
  const r=http.get(BASE+path,{redirects:0,tags:{module:path}});
  const body=r.body||'';
  const ok=r.status===200&&body.includes(marker);
  // Require absence of every foreign tenant marker, not merely absence of all foreign tenants.
  const scoped=![0,1,2].some(o=>o!==account.tenant&&(body.includes('Tenant '+o+' goal ')||body.includes('Tenant '+o+' task ')||body.includes('Benchmark tenant '+o)));
  const pass=ok&&scoped;
  if(!pass)console.error('Unexpected response: '+path+' status='+r.status+' tenant='+account.tenant+' marker='+ok+' scoped='+scoped);
  valid.add(pass);unexpected.add(r.status===200?0:1);requests.add(1);latency.add(r.timings.duration,{module:path});
  check(r,{'authenticated scoped response':()=>pass});
}
export default function(){
  const data=sessionData;
  if(mode==='limits'){
    apply(data.sessions[0]);
    const a=fixtures.accounts[0];
    for(let i=0;i<6;i++){
      const r=http.get(BASE+'/executive',{redirects:0});
      const want=i<5?200:429;
      check(r,{'executive limit enforced':x=>x.status===want});
      throttled.add(r.status===429?1:0);
    }
    const risk=http.get(BASE+'/risk',{redirects:0});
    check(risk,{'risk counter independent':r=>r.status===200});
    const foreign=http.get(BASE+'/entities/'+a.foreign_entity,{redirects:0});
    check(foreign,{'foreign entity denied':r=>r.status===404});
    http.cookieJar().clear(BASE);apply(data.viewer);
    check(http.get(BASE+'/executive',{redirects:0}),{'viewer denied':r=>r.status===403});
    return;
  }
  const i=exec.vu.idInTest-1,a=fixtures.accounts[i];
  const iteration=exec.vu.iterationInScenario;
  if(iteration===0)apply(data.sessions[i]);
  // Each stage makes <=3 calls to each restricted route per user.
  request('/dashboard',a,'Benchmark tenant '+a.tenant);
  request('/evidence',a,'Review overdue project tasks');
  request('/decisions',a,'Tenant '+a.tenant+' goal ');
  request('/risk',a,'Adverse anomaly');
  request('/executive',a,'Tenant '+a.tenant+' goal ');
  request('/learning',a,'Reported achieved share');
  sleep(1+iteration*.1);
}
export function handleSummary(data){
  return {stdout:JSON.stringify({mode,clients,metrics:data.metrics},null,2),['load-'+mode+'-'+clients+'.json']:JSON.stringify(data,null,2)};
}
