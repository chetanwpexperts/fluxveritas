<section aria-label="Business command center" id="command-center">
<div class="command-heading"><div><h2>Business command center</h2><p class="muted">Live database snapshot · <time>{{ $command['generated_at'] }}</time></p></div><a class="btn secondary" href="{{ route('dashboard') }}">Refresh snapshot</a></div>
@if(in_array('projects',$display['sections'],true))
<div class="grid metric-grid">
@foreach([['Active projects',$command['active_projects'],'Accessible active projects'],['Overdue tasks',$command['overdue_tasks'],'Open tasks before today (UTC)'],['Due within 7 days',$command['due_tasks'],'Today through next 7 days (UTC)']] as [$label,$value,$detail])
<section class="panel metric"><div class="metric-label">{{ $label }}</div><div class="metric-number">{{ number_format($value) }}</div><small>{{ $detail }}</small></section>
@endforeach
</div>
@endif
@if($command['operations']!==null && in_array('operations',$display['sections'],true))
@php($ops=$command['operations'])
<div class="grid metric-grid">
@foreach([['Polling connections','connections'],['Unverified connections','unverified'],['Webhook sources','webhooks'],['Latest sync failures','failed_syncs'],['Pending approvals','approvals'],['Queued workflows','queued']] as [$label,$key])
<section class="panel metric"><div class="metric-label">{{ $label }}</div><div class="metric-number">{{ number_format($ops[$key]) }}</div></section>
@endforeach
</div>
@endif
@if($command['activity']!==null && in_array('activity',$display['sections'],true))
@php($peak=max(1,max(array_column($command['activity']['trend'],'total'))))
<section class="panel"><div class="command-heading"><div><h2>Observed activity</h2><p class="muted">{{ number_format($command['activity']['total']) }} events · Last {{ $command['activity']['period'] }} UTC calendar days</p></div><a href="{{ route('intelligence.index') }}">Explore events</a></div>
<div class="activity-chart" style="grid-template-columns:repeat(7,minmax(0,1fr))" aria-label="Daily event totals">
@foreach($command['activity']['trend'] as $point)
<div class="activity-column"><span>{{ number_format($point['total']) }}</span><div class="activity-track"><div class="activity-bar" style="height:{{ round(100*$point['total']/$peak,2) }}%"></div></div><small>{{ substr($point['day'],5) }}</small></div>
@endforeach
</div>
@forelse($command['activity']['sources'] as $source)<p>{{ $source->source_type }}: <strong>{{ number_format($source->total) }}</strong></p>@empty<p>No observed events in this period. Connect a tool to begin collecting activity.</p>@endforelse
</section>
@endif
@if(in_array('attention',$display['sections'],true))
<h2 class="section-title">Needs attention</h2>
<div class="grid command-attention">
<section class="panel"><h3>Overdue project tasks</h3>
@forelse($command['overdue_items'] as $item)<p><a href="{{ route('projects.show',$item->project_id) }}">{{ $item->title }}</a><br><small>Due {{ $item->due_date }}</small></p>@empty<p class="muted">No overdue tasks in accessible active projects.</p>@endforelse
<a href="{{ route('projects.index') }}">Open projects</a></section>
@if($command['operations']!==null)
@php($ops=$command['operations'])
<section class="panel"><h3>Latest failed synchronizations</h3>
@forelse($ops['failed_connections'] as $item)<p><a href="{{ route('tools.detail',$item->id) }}">{{ $item->driver }} — {{ $item->resource }}</a><br><small>{{ $item->created_at }}</small></p>@empty<p class="muted">No connections with a failed latest run.</p>@endforelse
<a href="{{ route('tools.index') }}">Manage integrations</a></section>
<section class="panel"><h3>Unacknowledged alerts ({{ $ops['open_alerts'] }})</h3>
@forelse($ops['alerts'] as $item)<p>{{ $item->name }}<br><small>Observed count: {{ $item->observed_count }} · {{ $item->created_at }}</small></p>@empty<p class="muted">No unacknowledged alerts.</p>@endforelse
<a href="{{ route('rules.index') }}">Review alerts</a></section>
<section class="panel"><h3>Pending workflow decisions</h3>
@forelse($ops['pending'] as $item)<p>{{ $item->name }}<br><small>Run #{{ $item->id }} · {{ $item->created_at }}</small></p>@empty<p class="muted">No pending approvals.</p>@endforelse
<a href="{{ route('workflows.index') }}">Review workflows</a></section>
@endif
</div>
<p class="muted">Each attention list shows up to 8 items. Refresh to read current stored records. Imported activity depends on working connectors and scheduled workers; this is not a streaming feed.</p>
@endif
</section>
