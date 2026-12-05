@extends('portal.layout')
@section('title','Compare business scenarios')
@section('content')
<p><a href="{{ route('simulation.index') }}">All simulations</a> · <a href="{{ route('goals.show',$base['goal']->id) }}">View business goal</a></p>
<section class="panel hero"><p class="eyebrow">Conditional scenario analysis</p><h1>{{ $base['goal']->title }}</h1><p>{{ $base['metric']['label'] }} · Target {{ $base['goal']->direction==='at_most'?'≤':'≥' }} {{ $base['goal']->target }}</p><p>{{ $base['metric']['method'] }}</p><p>Current observed value: <strong>{{ $base['measurement']['observed_value']??'Unknown' }}</strong> · Coverage: {{ str_replace('_',' ',$base['measurement']['coverage']) }} · {{ $base['measurement']['captured_at']->toIso8601String() }}</p><p class="muted">A new observation is measured for every comparison; no goal history is modified. Unknown baselines remain unknown in every case.</p></section>
<form class="panel" method="post" action="{{ route('simulation.compare',$base['goal']->id) }}">@csrf<h2>Decision alternatives</h2>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<label>Currency<select name="currency">@foreach(['USD','EUR','GBP','INR'] as $unit)<option value="{{ $unit }}" @selected($currency===$unit)>{{ $unit }}</option>@endforeach</select></label>
<p>Enter assumed net improvement in the goal metric. Positive means movement toward the target direction; negative means deterioration. Enter low, expected and high assumptions in ascending order. These are not statistical confidence intervals. Monetary values are integer cents or paise (100 = 1 currency unit), over the same user-chosen decision horizon for both alternatives.</p>
@foreach(range(0,max(1,count($inputs)-1)) as $i)
<fieldset><legend>Alternative {{ $i+1 }}</legend>
<label>Name<input name="scenarios[{{ $i }}][name]" required maxlength="80" value="{{ $inputs[$i]['name']??('Option '.($i+1)) }}"></label>
@foreach(['low'=>'Low improvement','expected'=>'Expected improvement','high'=>'High improvement','cost_minor'=>'Assumed cost (minor units)','benefit_minor'=>'Assumed gross benefit (minor units)','hours'=>'Assumed effort (hours)'] as $key=>$label)
<label>{{ $label }}<input type="number" name="scenarios[{{ $i }}][{{ $key }}]" required value="{{ $inputs[$i][$key]??0 }}" min="{{ in_array($key,['low','expected','high'],true)?-1000000:0 }}" max="{{ in_array($key,['low','expected','high'],true)?1000000:($key==='hours'?100000:1000000000) }}"></label>
@endforeach
</fieldset>
@endforeach
<button>Compare alternatives</button></form>
@if($results!==null)
<section class="panel"><h2>Conditional results</h2><p>Formula: observed count plus or minus assumed improvement depending on target direction; counts cannot fall below zero. Gap is remaining distance to target. Net financial impact = assumed gross benefit minus assumed cost.</p>
@foreach($results as $result)
<article class="panel"><h3>{{ $result['name'] }}</h3><table><thead><tr><th>Case</th><th>Projected count</th><th>Remaining gap</th></tr></thead><tbody>
@foreach($result['cases'] as $key=>$case)<tr><td>{{ ucfirst($key) }}</td><td>{{ $case['projected']??'Unknown' }} @if($case['clamped']) (floored at zero) @endif</td><td>{{ $case['gap']??'Unknown' }}</td></tr>@endforeach
</tbody></table><p>Assumed cost: {{ $currency }} {{ number_format($result['cost_minor']/100,2) }} · Gross benefit: {{ $currency }} {{ number_format($result['benefit_minor']/100,2) }}</p><p><strong>Conditional net benefit: {{ $currency }} {{ number_format($result['net_minor']/100,2) }}</strong> · Effort: {{ $result['hours'] }} hours</p></article>
@endforeach
<p class="muted">Even a zero projected gap is not a verified outcome. Source coverage, feasibility, time horizon, interactions and future events remain uncertain. No scenario is automatically recommended or executed. Results are not saved.</p></section>
@endif
@endsection
