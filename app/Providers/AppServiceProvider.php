<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Modules\Evidence\Contracts\ObservationProvenance::class, \App\Modules\Evidence\Application\DescribeEvidence::class);
        $this->app->bind(\App\Modules\Evidence\Contracts\EvidenceProvenance::class, \App\Modules\Evidence\Infrastructure\DatabaseEvidenceProvenance::class);
        $this->app->bind(\App\Modules\Claims\Contracts\ClaimGraph::class, \App\Modules\Claims\Infrastructure\DatabaseClaimGraph::class);
        $this->app->bind(\App\Modules\Reliability\Contracts\ClaimReliability::class, \App\Modules\Reliability\Infrastructure\DatabaseClaimReliability::class);
        $this->app->bind(\App\Modules\Adjudication\Contracts\ContradictionAdjudication::class, \App\Modules\Adjudication\Infrastructure\DatabaseContradictionAdjudication::class);
        $this->app->bind(\App\Modules\Temporal\Contracts\HistoricalTruth::class, \App\Modules\Temporal\Infrastructure\DatabaseHistoricalTruth::class);
        $this->app->bind(\App\Modules\Explanation\Contracts\ClaimExplanation::class, \App\Modules\Explanation\Infrastructure\CompositeClaimExplanation::class);
        $this->app->bind(\App\Modules\Governance\Contracts\AccessAudit::class, \App\Modules\Governance\Infrastructure\DatabaseAccessAudit::class);
        $this->app->bind(\App\Modules\Identity\Contracts\AgentRegistry::class, \App\Modules\Identity\Infrastructure\DatabaseAgentRegistry::class);
        $this->app->bind(\App\Modules\Governance\Contracts\AgentActionLedger::class, \App\Modules\Governance\Infrastructure\DatabaseAgentActionLedger::class);
        $this->app->bind(\App\Modules\Governance\Contracts\PermissionGuard::class, \App\Modules\Governance\Infrastructure\DatabasePermissionGuard::class);
        $this->app->bind(\App\Modules\Events\Contracts\EventConsumer::class, \App\Modules\Events\Infrastructure\EventReceiptConsumer::class);
        $this->app->bind(\App\Modules\Events\Contracts\BusinessEventRecorder::class, \App\Modules\Events\Infrastructure\DatabaseBusinessEventRecorder::class);
        $this->app->bind(\App\Modules\Goals\Contracts\GoalMeasurementReader::class, \App\Modules\Goals\Infrastructure\DatabaseGoalMeasurementReader::class);
        $this->app->bind(\App\Modules\Simulation\Contracts\ScenarioComparison::class, \App\Modules\Simulation\Application\CompareScenarios::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Workspace pages: each area (first URL segment) has its own counters, and viewing a
        // page never uses up the budget for saving changes. Before this, every page shared one
        // counter per user, so ordinary browsing could block an unrelated page with 429.
        foreach ([10, 20, 30, 60] as $max) {
            \Illuminate\Support\Facades\RateLimiter::for('portal-'.$max, function (\Illuminate\Http\Request $request) use ($max) {
                $who = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
                $area = (string) ($request->segment(1) ?? 'home');
                return $request->isMethodSafe()
                    ? \Illuminate\Cache\RateLimiting\Limit::perMinute(max(60, $max * 3))->by('read:'.$area.':'.$who)
                    : \Illuminate\Cache\RateLimiting\Limit::perMinute($max)->by('write:'.$area.':'.$who);
            });
        }
    }
}
