const {test,expect}=require('@playwright/test');
const fixture=require('./fixture.json');
const password=process.env.RELEASE_TEST_PASSWORD;
async function login(page,email){
  await page.goto('/login');
  await page.getByLabel('Email',{exact:true}).fill(email);
  await page.getByLabel('Password',{exact:true}).fill(password);
  await page.getByRole('button',{name:'Use accessible question'}).click();
  await page.locator('[data-challenge-question]').waitFor({state:'visible'});
  const question=await page.locator('[data-challenge-question]').innerText();
  const operands=question.match(/What is (\d+) \+ (\d+)\?/);
  if(!operands)throw Error('Missing security question');
  await page.locator('[name="challenge_answer"]').fill(String(Number(operands[1])+Number(operands[2])));
  await page.waitForTimeout(3000);
  await page.getByRole('button',{name:'Sign in',exact:true}).click();
  await expect(page).toHaveURL(/\/dashboard$/);
}
async function visit(page,path){
  const response=await page.goto(path);
  expect(response.status(),path).toBe(200);
}
test('owner intelligence journey with actual computed results',async({page})=>{
  await login(page,'owner@release.example');
  await visit(page,'/evidence');
  const overdue=page.locator('section.panel').filter({has:page.getByRole('heading',{name:'Review overdue project tasks',exact:true})});
  await expect(overdue.locator('.metric-number')).toHaveText('10');
  await visit(page,'/goals/'+fixture.goal);
  await expect(page.getByRole('heading',{name:'Synthetic backlog target'})).toBeVisible();
  await visit(page,'/entities/'+fixture.entity);
  await expect(page.getByRole('heading',{name:'Synthetic entity'})).toBeVisible();
  await visit(page,'/conflicts/'+fixture.entity);
  await expect(page.getByRole('heading',{name:'Same asserted event ID has different kinds'})).toBeVisible();
  await expect(page.getByRole('heading',{name:'Same asserted event ID has different timestamps'})).toBeVisible();
  await visit(page,'/simulation/'+fixture.goal);
  await page.locator('[name="scenarios[0][low]"]').fill('2');
  await page.locator('[name="scenarios[0][expected]"]').fill('5');
  await page.locator('[name="scenarios[0][high]"]').fill('8');
  await page.locator('[name="scenarios[0][cost_minor]"]').fill('10000');
  await page.locator('[name="scenarios[0][benefit_minor]"]').fill('25000');
  await page.getByRole('button',{name:'Compare alternatives'}).click();
  const option=page.locator('article').filter({has:page.getByRole('heading',{name:'Option 1',exact:true})});
  await expect(option.getByRole('row').filter({hasText:'Expected'})).toHaveText(/Expected\s*5\s*0/);
  await expect(option).toContainText('USD 150.00');
  await visit(page,'/decisions');
  await expect(page.getByText('Historical context:',{exact:true}).first()).toBeVisible();
  await visit(page,'/learning');
  await expect(page.getByText('Reported achieved share among known outcomes: 60%')).toBeVisible();
  await visit(page,'/risk');
  await expect(page.getByText('Adverse anomaly — review',{exact:true})).toBeVisible();
  await expect(page.getByText(/Learned median: 2.00.*Adverse score: 8.00/)).toBeVisible();
  await visit(page,'/executive');
  await expect(page.getByRole('heading',{name:'Executive command center'})).toBeVisible();
  await expect(page.locator('.metric').filter({has:page.getByRole('link',{name:'Adverse goal anomalies',exact:true})}).locator('.metric-number')).toHaveText('1');
  await expect(page.getByText('Synthetic decision 5',{exact:true})).toBeVisible();
  await expect(page.locator('main')).not.toContainText('Foreign confidential');
  await page.screenshot({path:'artifacts/executive-desktop.png',fullPage:true});
  await page.setViewportSize({width:390,height:844});
  await expect(page.getByText('Workspace navigation',{exact:true})).toBeVisible();
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1)).toBeTruthy();
  await page.screenshot({path:'artifacts/executive-mobile.png',fullPage:true});
});
test('viewer and foreign organization cannot access private records',async({page})=>{
  await login(page,'viewer@release.example');
  for(const path of ['/executive','/risk','/decisions','/learning','/goals/'+fixture.goal]){
    expect((await page.goto(path)).status(),path).toBe(403);
  }
  await page.context().clearCookies();
  await login(page,'foreign@release.example');
  for(const path of ['/projects/'+fixture.project,'/goals/'+fixture.goal,'/entities/'+fixture.entity,'/conflicts/'+fixture.entity]){
    expect((await page.goto(path)).status(),path).toBe(404);
  }
  await visit(page,'/executive');
  await expect(page.locator('main')).not.toContainText('Synthetic backlog target');
});
test('browser form creation, CSRF and logout',async({page})=>{
  await login(page,'owner@release.example');
  await visit(page,'/projects');
  const form=page.locator('form').filter({has:page.getByRole('button',{name:'Create project',exact:true})});
  await form.getByLabel('Name',{exact:true}).fill('Browser-created validation project');
  await form.getByRole('button',{name:'Create project',exact:true}).click();
  await visit(page,'/projects');
  await expect(page.getByRole('link',{name:'Browser-created validation project',exact:true})).toBeVisible();
  const csrf=await page.request.post('/projects',{form:{name:'Must not persist'},maxRedirects:0});
  expect(csrf.status()).toBe(419);
  await page.getByRole('button',{name:'Sign out',exact:true}).click();
  await expect(page).toHaveURL(/\/login$/);
  await page.goto('/executive');
  await expect(page).toHaveURL(/\/login$/);
});
