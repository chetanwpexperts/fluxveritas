<?php

namespace App\Services;

// Legacy placeholder reports are deliberately disabled until real, authorized
// organization data and explicit tenant AI consent are integrated.
class AiOrchestrator
{
    public function generateExecutiveSummary(int $organizationId, string $period = 'daily'): array
    {
        return ['error' => true, 'summary' => 'Executive summaries are not enabled.', 'period' => $period];
    }

    public function parseIntent(string $userInput): array
    {
        return ['intent_type' => 'disabled', 'tasks' => []];
    }

    public function analyzeTeamHealth(int $teamId): array
    {
        return ['status' => 'unavailable', 'recommendations' => []];
    }
}
