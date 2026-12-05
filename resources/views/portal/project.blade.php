@extends('portal.layout')
@section('title','Project')
@section('content')
<p><a href="{{ route('projects.index') }}">Back to projects</a></p>
<section class="panel"><h1>{{ $project->name }}</h1><p>{{ $project->description }}</p><p>{{ $project->status }}</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="grid">@foreach(['pending','in_progress','completed'] as $state)<div><strong>{{ $counts[$state]??0 }}</strong><p>{{ $state }}</p></div>@endforeach</div>
<p class="muted">Project task totals are operational counts, not individual performance scores.</p></section>
<section class="panel"><h2>Project members</h2>@foreach($members as $member)<p>{{ $member->name }}{{ $member->is_active?'':' (inactive)' }}</p>
@if($manage)<form method="post" action="{{ route('projects.member',$project->id) }}">@csrf<input type="hidden" name="user_id" value="{{ $member->id }}"><button name="add" value="0">Remove project access</button></form>@endif
@endforeach
@if($manage)<form method="post" action="{{ route('projects.member',$project->id) }}">@csrf<label>Member<select name="user_id">@foreach($candidates as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->name }}</option>@endforeach</select></label><button name="add" value="1">Add project member</button></form>@endif</section>
@if($manage&&$project->status==='active')
<section class="panel"><h2>Create task</h2><form method="post" action="{{ route('projects.task',$project->id) }}">@csrf
<label>Title<input name="title" required maxlength="200"></label><label>Description<textarea name="description" maxlength="4000"></textarea></label>
<label>Assignee<select name="assigned_to">@foreach($members as $member)@if($member->is_active)<option value="{{ $member->id }}">{{ $member->name }}</option>@endif @endforeach</select></label><button>Create task</button></form></section>
@endif
<section class="panel"><h2>Tasks</h2>@forelse($tasks as $task)<div style="border-top:1px solid #ddd;padding:12px 0"><strong>{{ $task->title }}</strong><p>{{ $task->description }}</p><p>{{ $task->status }} · Assignee #{{ $task->assigned_to }}</p>
@if($project->status==='active'&&($manage||(auth()->user()->role!=='viewer'&&(int)$task->assigned_to===(int)auth()->id())))
<form method="post" action="{{ route('projects.task.status',[$project->id,$task->id]) }}">@csrf<label>Status<select name="status">@foreach(['pending','in_progress','completed'] as $state)<option @selected($task->status===$state)>{{ $state }}</option>@endforeach</select></label><button>Update status</button></form>@endif</div>@empty<p>No tasks.</p>@endforelse
<p>@if($tasks->previousPageUrl())<a href="{{ $tasks->previousPageUrl() }}">Previous</a>@endif @if($tasks->nextPageUrl())<a href="{{ $tasks->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
