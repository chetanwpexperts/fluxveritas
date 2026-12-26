{{ $total }} {{ $total === 1 ? "request is" : "requests are" }} waiting for your approval in {!! $workspace !!}.

@foreach($items as $item)
- {!! $item->summary !!}@if($item->risk) ({{ ucfirst($item->risk) }} risk)@endif

@endforeach
@if($total > count($items))
...and {{ $total - count($items) }} more.

@endif
Nothing runs until an owner approves it.

Automations: {{ route('workflows.index') }}
AI tool requests: {{ route('mcp.execution') }}
Everything that happened: {{ route('activity.index') }}

You get this because you are an owner of {!! $workspace !!}. Owners can turn these emails off on the AI control page: {{ route('control.index') }}
