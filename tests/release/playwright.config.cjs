const { defineConfig } = require('@playwright/test');
module.exports=defineConfig({
  testDir:'.',testMatch:'*.spec.cjs',workers:1,fullyParallel:false,retries:0,
  timeout:60000,expect:{timeout:10000},
  reporter:[['list'],['html',{outputFolder:'report',open:'never'}],['junit',{outputFile:'results.xml'}]],
  outputDir:'artifacts',
  use:{baseURL:'http://127.0.0.1:8877',browserName:'chromium',screenshot:'only-on-failure',trace:'retain-on-failure'},
});
