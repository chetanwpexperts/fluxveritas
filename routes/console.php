<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('fluxconnect:tick', function (\App\FluxConnect\ScheduleEngine $engine, \App\FluxConnect\SyncDispatcher $dispatcher) {
    $this->info('Recovered: '.$engine->recover().'; due connections processed: '.$engine->dispatchDue($dispatcher));
})->purpose('Recover stale sync runs and dispatch opt-in schedules');
\Illuminate\Support\Facades\Schedule::command('fluxconnect:tick')->everyMinute()->withoutOverlapping(5);

Artisan::command('fluxintelligence:rules', function (\App\FluxIntelligence\RuleEngine $engine) {
    $this->info('New alerts: '.$engine->tick());
})->purpose('Evaluate due organization business rules');
\Illuminate\Support\Facades\Schedule::command('fluxintelligence:rules')->everyMinute()->withoutOverlapping(5);

Artisan::command('fluxautomation:tick', function (\App\FluxAutomation\WorkflowEngine $engine) {
    $this->info('Completed workflow runs: '.$engine->tick());
})->purpose('Execute approved internal workflows');
\Illuminate\Support\Facades\Schedule::command('fluxautomation:tick')->everyMinute()->withoutOverlapping(5);

Artisan::command('outraq:approvals:notify', function (\App\Portal\ApprovalNotices $notices) {
    $this->info('Approval emails sent: '.$notices->dispatchDue());
})->purpose('Email workspace owners a summary of requests waiting for approval');
\Illuminate\Support\Facades\Schedule::command('outraq:approvals:notify')->everyMinute()->withoutOverlapping(5);

Artisan::command('portal:production-check', function (\App\Portal\ProductionChecks $checks) {
    $failures=$checks->failures();
    foreach($failures as $failure){$this->error($failure);}
    if($failures){return 1;}
    $this->info('Production configuration preflight passed.');
    return 0;
})->purpose('Check deployment configuration without displaying secrets');

Artisan::command('portal:prune-sync-history {organization : Organization ID} {--apply : Delete eligible terminal runs}', function (\App\Portal\SyncHistoryRetention $retention) {
    $org=filter_var($this->argument('organization'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($org===false||!\App\Models\Organization::whereKey($org)->exists()){$this->error('Invalid organization.');return 1;}
    $count=$retention->run($org,(bool)$this->option('apply'));
    $this->info(($this->option('apply')?'Deleted: ':'Dry run eligible: ').$count.' (maximum 500 per invocation)');
    return 0;
})->purpose('Preview or prune old terminal sync history for one organization');

Artisan::command('portal:assign-plan {organization} {plan} {--apply}', function () {
    $org=filter_var($this->argument('organization'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $plan=$this->argument('plan');
    if($org===false||!\App\Models\Organization::whereKey($org)->exists()||!isset(\App\Portal\PlanCatalog::PLANS[$plan])){$this->error('Invalid organization or plan.');return 1;}
    if(!$this->option('apply')){$this->info('Preview: organization '.$org.' would receive '.$plan.'. No changes made.');return 0;}
    \App\Portal\PlanCatalog::assign($org,$plan);
    $this->info('Plan assigned. No payment collected.');return 0;
})->purpose('Preview or assign workspace pilot access as deployment operator');

Artisan::command('outraq:events:tick', function (\App\Modules\Events\Infrastructure\EventDeliveryProcessor $processor) {
    $result=$processor->tick(max(1,min(100,(int)config('business_events.batch_size',50))));
    $this->info(json_encode($result,JSON_THROW_ON_ERROR));
    return $result['failed']>0?1:0;
})->purpose('Process bounded local business event deliveries');
\Illuminate\Support\Facades\Schedule::command('outraq:events:tick')->everyMinute()->withoutOverlapping(5);

Artisan::command('outraq:events:prune {organization} {--apply}', function (\App\Modules\Events\Infrastructure\EventRetention $retention) {
    $org=filter_var($this->argument('organization'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($org===false||!\App\Models\Organization::whereKey($org)->exists()){$this->error('Invalid organization.');return 1;}
    $apply=(bool)$this->option('apply');
    $this->info(($apply?'Deleted: ':'Dry run eligible: ').$retention->prune($org,$apply).' (maximum 500)');
    return 0;
})->purpose('Preview or prune completed business events for one organization');

Artisan::command('outraq:platform-admin {email} {--revoke : Remove platform admin} {--apply : Make the change}', function (\App\Portal\PlatformAdmin $admin) {
    $user=\App\Models\User::where('email',(string)$this->argument('email'))->first();
    if(!$user){$this->error('No account with that email.');return 1;}
    $grant=!$this->option('revoke');
    if($grant&&(!$user->is_active||$user->email_verified_at===null)){$this->error('The account must be active and its email verified.');return 1;}
    if(!$this->option('apply')){$this->info('Preview: '.$user->email.' would '.($grant?'become':'stop being').' a platform admin. Add --apply to make the change.');return 0;}
    $changed=$admin->setAdmin($user,$grant);
    $this->info($changed?($grant?'Platform admin granted.':'Platform admin revoked.'):'No change needed.');return 0;
})->purpose('Grant or revoke platform admin for one account (server only)');

Artisan::command('outraq:launch-offer:expire', function () {
    $this->info('Workspaces moved back to Free: '.\App\Portal\LaunchOffer::expire());
})->purpose('Move workspaces whose launch offer has ended back to the Free plan');
\Illuminate\Support\Facades\Schedule::command('outraq:launch-offer:expire')->hourly()->withoutOverlapping(30);

Artisan::command('outraq:email:learn-servers {--min=3 : Temporary domains a server must serve before it is blocked} {--limit=0 : Check only this many domains (0 = all)}', function () {
    $min=max(2,(int)$this->option('min'));$limit=max(0,(int)$this->option('limit'));
    $domains=\App\Portal\EmailPolicy::listedDomains();
    if($limit>0){shuffle($domains);$domains=array_slice($domains,0,$limit);}
    $hosts=[];$ips=[];$done=0;$total=count($domains);
    foreach($domains as $domain){
        foreach(\App\Portal\EmailPolicy::mailHosts($domain) as $host){
            if($host===$domain||\App\Portal\EmailPolicy::sharedProvider($host)){continue;}
            $hosts[$host][$domain]=true;
            foreach(\App\Portal\EmailPolicy::hostIps($host) as $ip){$ips[$ip][$domain]=true;}
        }
        if(++$done%500===0){$this->line("Checked $done of $total domains");}
    }
    $rows=[];
    foreach(['host'=>$hosts,'ip'=>$ips] as $kind=>$map){
        foreach($map as $value=>$set){if(count($set)>=$min){$rows[]=['kind'=>$kind,'value'=>(string)$value,'domains'=>count($set),'updated_at'=>now()];}}
    }
    \Illuminate\Support\Facades\DB::transaction(function()use($rows){
        \Illuminate\Support\Facades\DB::table('disposable_mail_servers')->delete();
        foreach(array_chunk($rows,500) as $chunk){\Illuminate\Support\Facades\DB::table('disposable_mail_servers')->insert($chunk);}
    });
    $this->info('Checked '.$total.' domains. Blocked mail servers: '.count(array_filter($rows,fn($r)=>$r['kind']==='host')).' names, '.count(array_filter($rows,fn($r)=>$r['kind']==='ip')).' addresses.');
})->purpose('Learn which mail servers temporary email services use (needs DNS; takes several minutes)');
\Illuminate\Support\Facades\Schedule::command('outraq:email:learn-servers')->weeklyOn(0,'03:30')->withoutOverlapping(180)->runInBackground();
