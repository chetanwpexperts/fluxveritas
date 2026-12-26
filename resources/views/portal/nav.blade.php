@php
$user=auth()->user();
$groups=[
'Workspace'=>[['dashboard','Overview','▦',true,'dashboard'],['activity.index','Activity','≋',$user->role==='owner','activity.*'],['executive.index','Executive center','◎',$user->role==='owner','executive.*'],['assistant.index','Business assistant','✧',true,'assistant.*'],['decisions.index','Decision engine','✧',$user->role==='owner','decisions.*'],['risk.index','Risk intelligence','⚑',$user->role==='owner','risk.*'],['evidence.index','Evidence center','◎',true,'evidence.*'],['memory.index','Business memory','▤',$user->role==='owner','memory.*'],['learning.index','Outcome learning','↻',$user->role==='owner','learning.*'],['goals.index','Business goals','◎',$user->role==='owner','goals.*'],['entities.index','Business entities','◇',$user->role==='owner','entities.*'],['conflicts.index','Conflict detection','⚑',$user->role==='owner','conflicts.*'],['simulation.index','Impact simulator','⇄',$user->role==='owner','simulation.*'],['reports.index','Reports','▥',true,'reports.*'],['projects.index','Projects & teams','▤',true,'projects.*'],['intelligence.index','Intelligence','◫',\App\Portal\Permissions::allows($user,'analytics.read'),'intelligence.*']],
'Engines'=>[['marketplace.index','Marketplace','▧',$user->role==='owner','marketplace.*'],['tools.index','Integrations','◇',$user->role==='owner','tools.*'],['webhooks.index','Webhooks','↳',$user->role==='owner','webhooks.*'],['rules.index','Business rules','⚑',$user->role==='owner','rules.*'],['workflows.index','Automation','⇄',$user->role==='owner','workflows.*'],['ai.execution','AI Summaries','✧',$user->role==='owner','ai.execution'],['mcp.index','MCP Integrations','⌘',$user->role==='owner','mcp.*'],['agents.index','Agent identities','◎',$user->role==='owner','agents.*'],['control.index','AI control','⏸',$user->role==='owner','control.*']],
'Administration'=>[['billing.index','Plans & usage','▥',$user->role==='owner','billing.*'],['members.index','Members','♙',\App\Portal\Permissions::allows($user,'members.manage'),'members.*'],['ai.index','AI settings','⚙',$user->role==='owner','ai.index'],['account.security','Account security','◈',true,'account.*']]
];
@endphp
<nav aria-label="Workspace navigation">
@foreach($groups as $group=>$links)
@if(collect($links)->contains(fn($link)=>$link[3]))
<p class="nav-group">{{ $group }}</p>
@foreach($links as [$route,$label,$icon,$allowed,$pattern])
@if($allowed)<a class="nav-link" href="{{ route($route) }}" @if(request()->routeIs($pattern)) aria-current="page" @endif><span class="nav-icon" aria-hidden="true">{{ $icon }}</span>{{ $label }}</a>@endif
@endforeach
@endif
@endforeach
</nav>
