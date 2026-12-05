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

Artisan::command('portal:production-check', function (\App\Portal\ProductionChecks $checks) {
    $failures=$checks->failures();
    foreach($failures as $failure){$this->error($failure);}
    if($failures){return 1;}
    $this->info('Production configuration preflight passed.');
    return 0;
})->purpose('Check deployment configuration without displaying secrets');
