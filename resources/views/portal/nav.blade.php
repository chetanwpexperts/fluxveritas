@php
$user=auth()->user();
$groups=[
'Daily'=>['collapsible'=>false,'links'=>[['dashboard','Overview','▦',true,'dashboard'],['activity.index','Activity','≋',$user->role==='owner','activity.*'],['assistant.index','Business assistant','✧',true,'assistant.*'],['projects.index','Projects & teams','▤',true,'projects.*'],['reports.index','Reports','▥',true,'reports.*']]],
'AI & automation'=>['collapsible'=>false,'links'=>[['control.index','AI control','⏸',$user->role==='owner','control.*'],['workflows.index','Automation','⇄',$user->role==='owner','workflows.*'],['rules.index','Business rules','⚑',$user->role==='owner','rules.*'],['mcp.index','MCP Integrations','⌘',$user->role==='owner','mcp.*'],['agents.index','Agent identities','◎',$user->role==='owner','agents.*'],['ai.execution','AI Summaries','✧',$user->role==='owner','ai.execution']]],
'Connect'=>['collapsible'=>false,'links'=>[['marketplace.index','Marketplace','▧',$user->role==='owner','marketplace.*'],['tools.index','Integrations','◇',$user->role==='owner','tools.*'],['webhooks.index','Webhooks','↳',$user->role==='owner','webhooks.*']]],
'Insights'=>['collapsible'=>true,'links'=>[['executive.index','Executive center','◎',$user->role==='owner','executive.*'],['decisions.index','Decision engine','✧',$user->role==='owner','decisions.*'],['risk.index','Risk intelligence','⚑',$user->role==='owner','risk.*'],['evidence.index','Evidence center','◎',true,'evidence.*'],['memory.index','Business memory','▤',$user->role==='owner','memory.*'],['learning.index','Outcome learning','↻',$user->role==='owner','learning.*'],['goals.index','Business goals','◎',$user->role==='owner','goals.*'],['entities.index','Business entities','◇',$user->role==='owner','entities.*'],['conflicts.index','Conflict detection','⚑',$user->role==='owner','conflicts.*'],['simulation.index','Impact simulator','⇄',$user->role==='owner','simulation.*'],['intelligence.index','Intelligence','◫',\App\Portal\Permissions::allows($user,'analytics.read'),'intelligence.*']]],
'Administration'=>['collapsible'=>false,'links'=>[['billing.index','Plans & usage','▥',$user->role==='owner','billing.*'],['members.index','Members','♙',\App\Portal\Permissions::allows($user,'members.manage'),'members.*'],['ai.index','AI settings','⚙',$user->role==='owner','ai.index'],['account.security','Account security','◈',true,'account.*'],['platform.index','Platform admin','⚙',(bool)$user->is_platform_admin,'platform.*']]]
];
@endphp
<nav aria-label="Workspace navigation">
@foreach($groups as $group=>$config)
@php($visible=collect($config['links'])->filter(fn($link)=>$link[3]))
@if($visible->isNotEmpty())
@if($config['collapsible'])
<details class="nav-details" @if($visible->contains(fn($link)=>request()->routeIs($link[4]))) open @endif><summary class="nav-group">{{ $group }}</summary>
@else
<p class="nav-group">{{ $group }}</p>
@endif
@foreach($visible as [$route,$label,$icon,$allowed,$pattern])
<a class="nav-link" href="{{ route($route) }}" @if(request()->routeIs($pattern)) aria-current="page" @endif><span class="nav-icon" aria-hidden="true">{{ $icon }}</span>{{ $label }}</a>
@endforeach
@if($config['collapsible'])</details>@endif
@endif
@endforeach
</nav>
