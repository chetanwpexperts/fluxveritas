<?php

namespace App\Http\Controllers;

use App\Integrations\AiGateway;
use App\Integrations\ProviderCatalog;
use App\Models\IntegrationConnection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AiSettingsController extends Controller
{
    private function organization(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && $user->is_active && $user->role === 'owner' && $user->organization_id, 403);
        return (int) $user->organization_id;
    }

    public function index(Request $request)
    {
        $org = $this->organization($request);
        $connections = IntegrationConnection::where('organization_id', $org)->get()->keyBy('provider');
        return view('settings.ai', ['providers' => ProviderCatalog::AI, 'connections' => $connections]);
    }

    public function save(Request $request)
    {
        $org = $this->organization($request);
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(ProviderCatalog::AI))],
            'model' => ['required', 'string', 'max:160'],
            'credential' => ['required', 'string', 'max:4096'],
        ]);
        IntegrationConnection::updateOrCreate(
            ['organization_id' => $org, 'provider' => $data['provider']],
            ['model' => $data['model'], 'credential' => $data['credential'], 'enabled' => true]
        );
        return back()->with('status', 'Provider saved. Connection not yet verified.');
    }

    public function remove(Request $request, string $provider)
    {
        $org = $this->organization($request);
        IntegrationConnection::where('organization_id', $org)->where('provider', $provider)->delete();
        return back()->with('status', 'Provider disconnected.');
    }

    public function test(Request $request, string $provider, AiGateway $gateway)
    {
        $org = $this->organization($request);
        try {
            $gateway->test($org, $provider);
            return back()->with('status', 'Provider accepted the connection test.');
        } catch (\Exception) {
            return back()->with('status', 'Connection test failed. Check model, credential and provider billing.');
        }
    }
}
