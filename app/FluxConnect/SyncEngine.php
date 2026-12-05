<?php
namespace App\FluxConnect;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use Illuminate\Support\Facades\DB;
final class SyncEngine {
    public function __construct(private Registry $registry) {}
    public function sync(int $organizationId,int $connectionId): int {
        $connection=ToolConnection::where('organization_id',$organizationId)->findOrFail($connectionId);
        $events=$this->registry->resolve($connection->driver)->fetch($connection);
        return DB::transaction(function() use ($connection,$organizationId,$events) {
            $current=ToolConnection::where('organization_id',$organizationId)->lockForUpdate()->findOrFail($connection->id);
            if ($current->getRawOriginal('credential') !== $connection->getRawOriginal('credential') || $current->getRawOriginal('settings') !== $connection->getRawOriginal('settings')) {
                throw new \RuntimeException('Connection changed during sync.');
            }
            foreach ($events as $event) {
                IntegrationEvent::updateOrCreate(
                    ['tool_connection_id'=>$current->id,'external_id'=>$event['external_id']],
                    ['kind'=>$event['kind'],'occurred_at'=>$event['occurred_at'],'metadata'=>$event['metadata']]
                );
            }
            $current->update(['last_synced_at'=>now()]);
            return count($events);
        });
    }
}
