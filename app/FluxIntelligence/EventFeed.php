<?php
namespace App\FluxIntelligence;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
final class EventFeed {
    public function query(int $organizationId): Builder {
        $poll=DB::table('integration_events as e')->join('tool_connections as c','c.id','=','e.tool_connection_id')
            ->where('c.organization_id',$organizationId)
            ->selectRaw("e.id as event_id, c.driver as source_type, c.resource as source_name, e.kind, e.occurred_at, 'poll' as channel");
        $webhook=DB::table('webhook_events as e')->join('webhook_sources as s','s.id','=','e.webhook_source_id')
            ->where('s.organization_id',$organizationId)
            ->selectRaw("e.id as event_id, 'webhook' as source_type, s.name as source_name, e.kind, e.occurred_at, 'webhook' as channel");
        return DB::query()->fromSub($poll->unionAll($webhook),'events');
    }
    public function period(int $organizationId,int $days): Builder {
        if(!in_array($days,[7,30,90],true)){throw new \InvalidArgumentException('Invalid period.');}
        return $this->query($organizationId)->where('occurred_at','>=',now()->utc()->startOfDay()->subDays($days-1))
            ->where('occurred_at','<=',now()->utc());
    }
    public function summary(int $organizationId,int $days): array {
        $base=$this->period($organizationId,$days);
        return [
            'total'=>(clone $base)->count(),
            'sources'=>(clone $base)->select('source_type')->selectRaw('count(*) as total')->groupBy('source_type')->orderBy('source_type')->get(),
            'kinds'=>(clone $base)->select('kind')->selectRaw('count(*) as total')->groupBy('kind')->orderByDesc('total')->orderBy('kind')->limit(20)->get(),
        ];
    }
}
