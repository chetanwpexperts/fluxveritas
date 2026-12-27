<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AiSettingsController;
use App\Http\Controllers\PortalAuthController;
use App\Http\Middleware\RequireActiveOrganization;
use App\Models\Organization;

Route::get('/', fn () => view('landing.index'));
Route::view('/privacy','legal.privacy')->name('legal.privacy');
Route::view('/terms','legal.terms')->name('legal.terms');
Route::view('/data-deletion','legal.deletion')->name('legal.deletion');
Route::middleware('guest')->group(function () {
    Route::get('/form-challenge',[\App\Http\Controllers\FormChallengeController::class,'refresh'])->middleware('throttle:60,1,challenge-pages:')->name('form.challenge');
    Route::view('/forgot-password','portal.password-forgot')->middleware('throttle:60,1,challenge-pages:')->name('password.request');
    Route::post('/forgot-password',[\App\Http\Controllers\AccountSecurityController::class,'forgot'])->middleware(['throttle:5,1',\App\Http\Middleware\VerifyFormChallenge::class.':forgot'])->name('password.email');
    Route::get('/reset-password/{token}',[\App\Http\Controllers\AccountSecurityController::class,'resetForm'])->middleware('throttle:60,1,challenge-pages:')->name('password.reset');
    Route::post('/reset-password',[\App\Http\Controllers\AccountSecurityController::class,'reset'])->middleware(['throttle:5,1',\App\Http\Middleware\VerifyFormChallenge::class.':reset'])->name('password.update');
    Route::get('/join',[\App\Http\Controllers\MembershipController::class,'acceptForm'])->middleware('throttle:60,1,challenge-pages:')->name('members.accept.form');
    Route::post('/join',[\App\Http\Controllers\MembershipController::class,'accept'])->middleware(['throttle:5,1',\App\Http\Middleware\VerifyFormChallenge::class.':join'])->name('members.accept');
    Route::view('/login','portal.auth',['register'=>false])->middleware('throttle:60,1,challenge-pages:')->name('login');
    Route::view('/register','portal.auth',['register'=>true])->middleware('throttle:60,1,challenge-pages:')->name('register');
    Route::post('/login',[PortalAuthController::class,'login'])->middleware(['throttle:5,1',\App\Http\Middleware\VerifyFormChallenge::class.':login']);
    Route::get('/two-factor',[\App\Http\Controllers\TwoFactorController::class,'challenge'])->middleware('throttle:60,1,challenge-pages:')->name('two-factor.challenge');
    Route::post('/two-factor',[\App\Http\Controllers\TwoFactorController::class,'answer'])->middleware('throttle:5,1,two-factor:')->name('two-factor.answer');
    Route::post('/register',[PortalAuthController::class,'register'])->middleware(['throttle:5,1',\App\Http\Middleware\VerifyFormChallenge::class.':register']);
});
Route::middleware('throttle:20,1,social:')->group(function(){
    Route::get('/auth/{provider}',[\App\Http\Controllers\SocialLoginController::class,'redirect'])->whereIn('provider',['google','facebook'])->name('social.redirect');
    Route::get('/auth/{provider}/callback',[\App\Http\Controllers\SocialLoginController::class,'callback'])->whereIn('provider',['google','facebook'])->name('social.callback');
});
Route::middleware(['guest','throttle:10,1,social-finish:'])->group(function(){
    Route::get('/auth-finish',[\App\Http\Controllers\SocialLoginController::class,'finishForm'])->name('social.finish');
    Route::post('/auth-finish',[\App\Http\Controllers\SocialLoginController::class,'finish'])->name('social.finish.save');
});
Route::post('/logout',[PortalAuthController::class,'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth',RequireActiveOrganization::class])->group(function(){
    Route::get('/account/security',[\App\Http\Controllers\AccountSecurityController::class,'notice'])->name('account.security');
    Route::get('/email/verify',[\App\Http\Controllers\AccountSecurityController::class,'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}',[\App\Http\Controllers\AccountSecurityController::class,'verify'])->middleware(['signed','throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification',[\App\Http\Controllers\AccountSecurityController::class,'resend'])->middleware('throttle:3,1')->name('verification.send');
    Route::middleware('throttle:10,1,two-factor-setup:')->prefix('account/two-factor')->name('two-factor.')->group(function(){
        Route::post('/start',[\App\Http\Controllers\TwoFactorController::class,'start'])->name('start');
        Route::post('/confirm',[\App\Http\Controllers\TwoFactorController::class,'confirm'])->name('confirm');
        Route::post('/cancel',[\App\Http\Controllers\TwoFactorController::class,'cancel'])->name('cancel');
        Route::post('/recovery',[\App\Http\Controllers\TwoFactorController::class,'recovery'])->name('recovery');
        Route::post('/disable',[\App\Http\Controllers\TwoFactorController::class,'disable'])->name('disable');
        Route::post('/workspace',[\App\Http\Controllers\TwoFactorController::class,'requireForWorkspace'])->name('workspace');
    });
    Route::post('/account/social/{provider}/disconnect',[\App\Http\Controllers\SocialLoginController::class,'disconnect'])->whereIn('provider',['google','facebook'])->middleware('throttle:10,1,social-disconnect:')->name('social.disconnect');
    Route::post('/account/revoke-sessions',[\App\Http\Controllers\AccountSecurityController::class,'revoke'])->middleware('throttle:5,1')->name('account.revoke');
});
Route::middleware(['auth',RequireActiveOrganization::class,\App\Http\Middleware\RequireVerifiedPortalEmail::class,\App\Http\Middleware\RequireTwoFactorWhenEnforced::class])->group(function () {
    Route::middleware('throttle:portal-60')->prefix('projects')->group(function(){
        Route::get('/',[\App\Http\Controllers\ProjectWorkspaceController::class,'index'])->name('projects.index');
        Route::post('/',[\App\Http\Controllers\ProjectWorkspaceController::class,'create'])->name('projects.create');
        Route::post('/teams',[\App\Http\Controllers\ProjectWorkspaceController::class,'team'])->name('projects.team');
        Route::post('/teams/{id}/members',[\App\Http\Controllers\ProjectWorkspaceController::class,'teamMember'])->whereNumber('id')->name('projects.team.member');
        Route::post('/{id}/update',[\App\Http\Controllers\ProjectLifecycleController::class,'update'])->whereNumber('id')->name('projects.update');
        Route::post('/{id}/archive',[\App\Http\Controllers\ProjectLifecycleController::class,'archive'])->whereNumber('id')->name('projects.archive');
        Route::post('/{id}/integrations',[\App\Http\Controllers\ProjectLifecycleController::class,'integration'])->whereNumber('id')->name('projects.integration');
        Route::post('/{id}/tasks/{taskId}/update',[\App\Http\Controllers\ProjectLifecycleController::class,'task'])->whereNumber('id')->whereNumber('taskId')->name('projects.task.update');
        Route::post('/{id}/tasks/{taskId}/comments',[\App\Http\Controllers\ProjectLifecycleController::class,'comment'])->whereNumber('id')->whereNumber('taskId')->name('projects.task.comment');
        Route::get('/{id}',[\App\Http\Controllers\ProjectWorkspaceController::class,'show'])->whereNumber('id')->name('projects.show');
        Route::post('/{id}/members',[\App\Http\Controllers\ProjectWorkspaceController::class,'member'])->whereNumber('id')->name('projects.member');
        Route::post('/{id}/tasks',[\App\Http\Controllers\ProjectWorkspaceController::class,'task'])->whereNumber('id')->name('projects.task');
        Route::post('/{id}/tasks/{taskId}/status',[\App\Http\Controllers\ProjectWorkspaceController::class,'status'])->whereNumber('id')->whereNumber('taskId')->name('projects.task.status');
    });
    Route::middleware([\App\Http\Middleware\RequirePlatformAdmin::class,'throttle:portal-30'])->prefix('platform')->name('platform.')->group(function(){
        Route::get('/',[\App\Http\Controllers\PlatformAdminController::class,'index'])->name('index');
        Route::get('/workspaces/{organization}',[\App\Http\Controllers\PlatformAdminController::class,'show'])->whereNumber('organization')->name('show');
        Route::post('/workspaces/{organization}/plan',[\App\Http\Controllers\PlatformAdminController::class,'plan'])->whereNumber('organization')->name('plan');
        Route::post('/workspaces/{organization}/suspend',[\App\Http\Controllers\PlatformAdminController::class,'suspend'])->whereNumber('organization')->name('suspend');
        Route::post('/workspaces/{organization}/reactivate',[\App\Http\Controllers\PlatformAdminController::class,'reactivate'])->whereNumber('organization')->name('reactivate');
        Route::post('/workspaces/{organization}/offer/approve',[\App\Http\Controllers\PlatformAdminController::class,'approveOffer'])->whereNumber('organization')->name('offer.approve');
        Route::post('/workspaces/{organization}/offer/reject',[\App\Http\Controllers\PlatformAdminController::class,'rejectOffer'])->whereNumber('organization')->name('offer.reject');
        Route::post('/workspaces/{organization}/users/{user}',[\App\Http\Controllers\PlatformAdminController::class,'user'])->whereNumber(['organization','user'])->name('user');
    });
    Route::middleware('throttle:portal-30')->prefix('members')->group(function(){
        Route::get('/',[\App\Http\Controllers\MembershipController::class,'index'])->name('members.index');
        Route::post('/invite',[\App\Http\Controllers\MembershipController::class,'invite'])->name('members.invite');
        Route::post('/invitations/{id}/revoke',[\App\Http\Controllers\MembershipController::class,'revoke'])->whereNumber('id')->name('members.revoke');
        Route::post('/{id}/update',[\App\Http\Controllers\MembershipController::class,'update'])->whereNumber('id')->name('members.update');
    });
    Route::get('/activity',[\App\Http\Controllers\ActivityController::class,'index'])->middleware('throttle:portal-30')->name('activity.index');
    Route::middleware('throttle:portal-20')->prefix('control')->group(function(){
        Route::get('/',[\App\Http\Controllers\AutomationPauseController::class,'index'])->name('control.index');
        Route::post('/pause',[\App\Http\Controllers\AutomationPauseController::class,'pause'])->name('control.pause');
        Route::post('/resume',[\App\Http\Controllers\AutomationPauseController::class,'resume'])->name('control.resume');
        Route::post('/approval-emails',[\App\Http\Controllers\AutomationPauseController::class,'approvalEmails'])->name('control.approval-emails');
    });
    Route::middleware('throttle:portal-10')->prefix('agents')->group(function(){
        Route::get('/',[\App\Http\Controllers\AgentController::class,'index'])->name('agents.index');
        Route::post('/{identity}/{action}',[\App\Http\Controllers\AgentController::class,'lifecycle'])->where(['identity'=>'[0-9a-f]{64}','action'=>'suspend|reinstate|revoke'])->name('agents.lifecycle');
        Route::post('/{identity}/sponsor',[\App\Http\Controllers\AgentController::class,'sponsor'])->where('identity','[0-9a-f]{64}')->name('agents.sponsor');
    });
    Route::middleware('throttle:portal-10')->prefix('mcp')->group(function(){
        Route::get('/execution',[\App\Http\Controllers\McpExecutionController::class,'index'])->name('mcp.execution');
        Route::post('/{id}/permissions',[\App\Http\Controllers\McpExecutionController::class,'permissions'])->whereNumber('id')->name('mcp.permissions');
        Route::post('/{id}/request',[\App\Http\Controllers\McpExecutionController::class,'requestRun'])->whereNumber('id')->name('mcp.request');
        Route::post('/runs/{id}/decide',[\App\Http\Controllers\McpExecutionController::class,'decide'])->whereNumber('id')->name('mcp.decide');
        Route::post('/runs/{id}/clear',[\App\Http\Controllers\McpExecutionController::class,'clear'])->whereNumber('id')->name('mcp.clear');
        Route::get('/',[\App\Http\Controllers\McpController::class,'index'])->name('mcp.index');
        Route::post('/',[\App\Http\Controllers\McpController::class,'save'])->name('mcp.save');
        Route::post('/{id}/discover',[\App\Http\Controllers\McpController::class,'discover'])->whereNumber('id')->name('mcp.discover');
        Route::delete('/{id}',[\App\Http\Controllers\McpController::class,'remove'])->whereNumber('id')->name('mcp.remove');
    });
    Route::middleware('throttle:portal-30')->prefix('workflows')->group(function(){
        Route::get('/',[\App\Http\Controllers\WorkflowController::class,'index'])->name('workflows.index');
        Route::get('/templates',[\App\Http\Controllers\AutomationTemplateController::class,'index'])->name('workflows.templates');
        Route::get('/templates/{key}',[\App\Http\Controllers\AutomationTemplateController::class,'show'])->name('workflows.templates.show');
        Route::post('/templates/{key}',[\App\Http\Controllers\AutomationTemplateController::class,'install'])->name('workflows.templates.install');
        Route::get('/builder',[\App\Http\Controllers\WorkflowBuilderController::class,'index'])->name('workflows.builder');
        Route::get('/{id}/diagram',[\App\Http\Controllers\WorkflowBuilderController::class,'show'])->whereNumber('id')->name('workflows.diagram');
        Route::post('/',[\App\Http\Controllers\WorkflowController::class,'create'])->name('workflows.create');
        Route::post('/runs/{id}/decide',[\App\Http\Controllers\WorkflowController::class,'decide'])->whereNumber('id')->name('workflows.decide');
        Route::post('/{id}/disable',[\App\Http\Controllers\WorkflowController::class,'disable'])->whereNumber('id')->name('workflows.disable');
        Route::post('/items/{id}/complete',[\App\Http\Controllers\WorkflowController::class,'complete'])->whereNumber('id')->name('workflows.complete');
    });
    Route::middleware('throttle:portal-30')->prefix('rules')->group(function(){
        Route::get('/',[\App\Http\Controllers\BusinessRuleController::class,'index'])->name('rules.index');
        Route::post('/',[\App\Http\Controllers\BusinessRuleController::class,'create'])->name('rules.create');
        Route::post('/{id}/evaluate',[\App\Http\Controllers\BusinessRuleController::class,'evaluate'])->whereNumber('id')->name('rules.evaluate');
        Route::post('/{id}/toggle',[\App\Http\Controllers\BusinessRuleController::class,'toggle'])->whereNumber('id')->name('rules.toggle');
        Route::post('/alerts/{id}/ack',[\App\Http\Controllers\BusinessRuleController::class,'acknowledge'])->whereNumber('id')->name('rules.ack');
        Route::delete('/{id}',[\App\Http\Controllers\BusinessRuleController::class,'remove'])->whereNumber('id')->name('rules.remove');
    });
    Route::get('/intelligence', [\App\Http\Controllers\IntelligenceController::class,'index'])->name('intelligence.index');
    Route::middleware('throttle:portal-20')->group(function(){
        Route::get('/assistant',[\App\Http\Controllers\BusinessAssistantController::class,'index'])->name('assistant.index');
        Route::post('/assistant',[\App\Http\Controllers\BusinessAssistantController::class,'ask'])->name('assistant.ask');
    });
    Route::middleware('throttle:portal-30')->group(function(){
        Route::get('/reports',[\App\Http\Controllers\WorkspaceReportController::class,'index'])->name('reports.index');
        Route::get('/reports/export',[\App\Http\Controllers\WorkspaceReportController::class,'export'])->middleware('throttle:10,1,report-export:')->name('reports.export');
        Route::get('/dashboard/preferences',[\App\Http\Controllers\WorkspaceReportController::class,'preferences'])->name('dashboard.preferences');
        Route::post('/dashboard/preferences',[\App\Http\Controllers\WorkspaceReportController::class,'savePreferences'])->name('dashboard.preferences.save');
        Route::post('/dashboard/preferences/reset',[\App\Http\Controllers\WorkspaceReportController::class,'resetPreferences'])->name('dashboard.preferences.reset');
    });
    Route::get('/billing',[\App\Http\Controllers\BillingController::class,'index'])->middleware('throttle:portal-20')->name('billing.index');
    Route::middleware('throttle:portal-20')->prefix('conflicts')->group(function(){
        Route::get('/',[\App\Http\Controllers\ConflictController::class,'index'])->name('conflicts.index');
        Route::get('/{id}',[\App\Http\Controllers\ConflictController::class,'show'])->whereNumber('id')->name('conflicts.show');
        Route::post('/{id}/comparisons',[\App\Http\Controllers\ConflictController::class,'add'])->whereNumber('id')->name('conflicts.add');
        Route::delete('/{id}/comparisons/{pairId}',[\App\Http\Controllers\ConflictController::class,'remove'])->whereNumber('id')->whereNumber('pairId')->name('conflicts.remove');
    });
    Route::middleware('throttle:portal-30')->prefix('entities')->group(function(){
        Route::get('/',[\App\Http\Controllers\EntityMappingController::class,'index'])->name('entities.index');
        Route::post('/',[\App\Http\Controllers\EntityMappingController::class,'create'])->name('entities.create');
        Route::get('/{id}',[\App\Http\Controllers\EntityMappingController::class,'show'])->whereNumber('id')->name('entities.show');
        Route::post('/{id}/links',[\App\Http\Controllers\EntityMappingController::class,'link'])->whereNumber('id')->name('entities.link');
        Route::delete('/{id}/links/{linkId}',[\App\Http\Controllers\EntityMappingController::class,'unlink'])->whereNumber('id')->whereNumber('linkId')->name('entities.unlink');
    });
    Route::middleware('throttle:portal-20')->prefix('simulation')->group(function(){
        Route::get('/',[\App\Modules\Simulation\Presentation\ImpactSimulatorController::class,'index'])->name('simulation.index');
        Route::get('/{id}',[\App\Modules\Simulation\Presentation\ImpactSimulatorController::class,'show'])->whereNumber('id')->name('simulation.show');
        Route::post('/{id}',[\App\Modules\Simulation\Presentation\ImpactSimulatorController::class,'compare'])->whereNumber('id')->name('simulation.compare');
    });
    Route::middleware('throttle:portal-20')->prefix('goals')->group(function(){
        Route::get('/',[\App\Http\Controllers\BusinessGoalController::class,'index'])->name('goals.index');
        Route::post('/',[\App\Http\Controllers\BusinessGoalController::class,'create'])->name('goals.create');
        Route::get('/{id}',[\App\Http\Controllers\BusinessGoalController::class,'show'])->whereNumber('id')->name('goals.show');
        Route::post('/{id}/observe',[\App\Http\Controllers\BusinessGoalController::class,'observe'])->whereNumber('id')->name('goals.observe');
        Route::post('/{id}/archive',[\App\Http\Controllers\BusinessGoalController::class,'archive'])->whereNumber('id')->name('goals.archive');
    });
    Route::middleware('throttle:portal-20')->prefix('memory')->group(function(){
        Route::get('/',[\App\Http\Controllers\BusinessMemoryController::class,'index'])->name('memory.index');
        Route::post('/',[\App\Http\Controllers\BusinessMemoryController::class,'create'])->name('memory.create');
        Route::get('/{id}',[\App\Http\Controllers\BusinessMemoryController::class,'show'])->whereNumber('id')->name('memory.show');
        Route::post('/{id}/review',[\App\Http\Controllers\BusinessMemoryController::class,'review'])->whereNumber('id')->name('memory.review');
    });
    Route::get('/executive',[\App\Http\Controllers\ExecutiveCenterController::class,'index'])->middleware('throttle:5,1,executive:')->name('executive.index');
    Route::get('/risk',[\App\Http\Controllers\BusinessRiskController::class,'index'])->middleware('throttle:5,1,risk:')->name('risk.index');
    Route::get('/learning',[\App\Http\Controllers\OutcomeLearningController::class,'index'])->middleware('throttle:10,1,learning:')->name('learning.index');
    Route::get('/decisions',[\App\Http\Controllers\DecisionEngineController::class,'index'])->middleware('throttle:10,1,decisions:')->name('decisions.index');
    Route::get('/evidence',[\App\Http\Controllers\EvidenceController::class,'index'])->middleware('throttle:portal-20')->name('evidence.index');
    Route::get('/dashboard',[\App\Http\Controllers\DashboardController::class,'index'])->name('dashboard');
    Route::post('/dashboard/getting-started/dismiss',[\App\Http\Controllers\DashboardController::class,'dismissGettingStarted'])->middleware('throttle:portal-10')->name('dashboard.getting-started.dismiss');
    Route::middleware('throttle:portal-10')->prefix('integrations/webhooks')->group(function () {
        Route::get('/', [\App\Http\Controllers\WebhookSourceController::class,'index'])->name('webhooks.index');
        Route::post('/', [\App\Http\Controllers\WebhookSourceController::class,'create'])->name('webhooks.create');
        Route::post('/quick/{provider}', [\App\Http\Controllers\WebhookSourceController::class,'quick'])->whereIn('provider',['shopify','razorpay','whatsapp','sheets'])->name('webhooks.quick');
        Route::post('/{id}/rotate', [\App\Http\Controllers\WebhookSourceController::class,'rotate'])->whereNumber('id')->name('webhooks.rotate');
        Route::delete('/{id}', [\App\Http\Controllers\WebhookSourceController::class,'remove'])->whereNumber('id')->name('webhooks.remove');
    });
    Route::middleware('throttle:portal-20')->group(function(){
        Route::get('/mapping',[\App\Http\Controllers\MappingPreviewController::class,'index'])->name('mapping.index');
        Route::post('/mapping',[\App\Http\Controllers\MappingPreviewController::class,'preview'])->name('mapping.preview');
    });
    Route::get('/marketplace',[\App\Http\Controllers\MarketplaceController::class,'index'])->middleware('throttle:portal-60')->name('marketplace.index');
    Route::middleware('throttle:portal-10')->prefix('integrations')->group(function () {
        Route::get('/', [\App\Http\Controllers\ToolConnectionController::class,'index'])->name('tools.index');
        Route::get('/setup/{driver}',[\App\Http\Controllers\ConnectorSetupController::class,'setup'])->name('tools.setup');
        Route::get('/{id}',[\App\Http\Controllers\ConnectorSetupController::class,'show'])->whereNumber('id')->name('tools.detail');
        Route::post('/rest', [\App\Http\Controllers\RestConnectionController::class,'save'])->name('tools.rest.save');
        Route::post('/', [\App\Http\Controllers\ToolConnectionController::class,'save'])->name('tools.save');
        Route::post('/{id}/sync', [\App\Http\Controllers\ToolConnectionController::class,'sync'])->whereNumber('id')->name('tools.sync');
        Route::post('/{id}/schedule', [\App\Http\Controllers\ToolConnectionController::class,'schedule'])->whereNumber('id')->name('tools.schedule');
        Route::delete('/{id}', [\App\Http\Controllers\ToolConnectionController::class,'remove'])->whereNumber('id')->name('tools.remove');
    });
    Route::middleware('throttle:portal-20')->prefix('ai')->group(function(){
        Route::get('/',[\App\Http\Controllers\AiExecutionController::class,'index'])->name('ai.execution');
        Route::post('/generate',[\App\Http\Controllers\AiExecutionController::class,'generate'])->name('ai.generate');
        Route::post('/limit',[\App\Http\Controllers\AiExecutionController::class,'limit'])->name('ai.limit');
        Route::delete('/runs/{id}',[\App\Http\Controllers\AiExecutionController::class,'remove'])->whereNumber('id')->name('ai.run.remove');
    });
    Route::middleware('throttle:portal-20')->prefix('settings/ai')->group(function () {
        Route::get('/', [AiSettingsController::class, 'index'])->name('ai.index');
        Route::post('/', [AiSettingsController::class, 'save'])->name('ai.save');
        Route::post('/{provider}/test', [AiSettingsController::class, 'test'])->name('ai.test');
        Route::delete('/{provider}', [AiSettingsController::class, 'remove'])->name('ai.remove');
    });
});
