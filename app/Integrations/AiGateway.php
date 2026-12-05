<?php

namespace App\Integrations;

use App\Models\IntegrationConnection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class AiGateway
{
    // Internal only: callers must authorize the organization and approve the data.
    // No platform credential, provider fallback, arbitrary URL or automatic retry.
    public function test(int $organizationId, string $provider): void
    {
        $connection = IntegrationConnection::query()
            ->where('organization_id', $organizationId)
            ->where('provider', $provider)->where('enabled', true)->first();
        $definition = ProviderCatalog::AI[$provider] ?? null;
        if (!$connection || !$definition) {
            throw new RuntimeException('AI provider is not enabled.');
        }
        $request = Http::acceptJson()->asJson()->connectTimeout(5)->timeout(20)
            ->withOptions(['allow_redirects' => false]);
        $payload = [
            'model' => $connection->model,
            'messages' => [['role' => 'user', 'content' => 'Reply with OK.']],
            'max_tokens' => 16,
        ];
        if ($definition['format'] === 'anthropic') {
            $request = $request->withHeaders([
                'x-api-key' => $connection->credential,
                'anthropic-version' => '2023-06-01',
            ]);
        } else {
            $request = $request->withToken($connection->credential);
        }
        $response = $request->post($definition['url'], $payload);
        if (!$response->successful()) {
            throw new RuntimeException('Provider rejected connection test.');
        }
    }
}
