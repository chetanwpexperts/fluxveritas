@extends('portal.layout')
@section('title','Project')
@section('content')
<p><a href="{{ route('projects.index') }}">Back to projects</a></p>
<section class="panel"><h1>{{ $project->name }}</h1><p>{{ $project->description }}</p><p>{{ $project->status }}</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="grid">@foreach(['pending','in_progress','completed'] as $state)<div><strong>{{ $counts[$state]??0 }}</strong><p>{{ $state }}</p></div>@endforeach</div>
<p class="muted">Project task totals are operational counts, not individual performance scores.</p></section>
@if($manage)
<section class="panel"><h2>Project settings</h2>
@if($project->status==='active')<form method="post" action="{{ route('projects.update',$project->id) }}">@csrf
<label>Name<input name="name" value="{{ $project->name }}" required></label><label>Description<textarea name="description">{{ $project->description }}</textarea></label>
<label>Team<select name="team_id"><option value="">None</option>@foreach($teams as $team)<option value="{{ $team->id }}" @selected($project->team_id==$team->id)>{{ $team->name }}</option>@endforeach</select></label><button>Save project</button></form>@endif
<form method="post" action="{{ route('projects.archive',$project->id) }}">@csrf<button name="archived" value="{{ $project->status==='active'?1:0 }}">{{ $project->status==='active'?'Archive project':'Restore project' }}</button></form></section>@endif
@if(auth()->user()->role==='owner')
<section class="panel"><h2>Linked integrations</h2><p>Owner-only mapping. Does not grant access to credentials or imported events.</p>
@foreach($connections as $connection)<p>{{ $connection->driver }} — {{ $connection->resource }} {{ in_array($connection->id,$mapped)?'(linked)':'' }}</p>
@if($project->status==='active')<form method="post" action="{{ route('projects.integration',$project->id) }}">@csrf<input type="hidden" name="connection_id" value="{{ $connection->id }}"><button name="add" value="{{ in_array($connection->id,$mapped)?0:1 }}">{{ in_array($connection->id,$mapped)?'Unlink':'Link' }}</button></form>@endif
@endforeach</section>@endif
<section class="panel"><h2>Project members</h2>@foreach($members as $member)<p>{{ $member->name }}{{ $member->is_active?'':' (inactive)' }}</p>
@if($manage&&$project->status==='active')<form method="post" action="{{ route('projects.member',$project->id) }}">@csrf<input type="hidden" name="user_id" value="{{ $member->id }}"><button name="add" value="0">Remove project access</button></form>@endif
@endforeach
@if($manage&&$project->status==='active')<form method="post" action="{{ route('projects.member',$project->id) }}">@csrf<label>Member<select name="user_id">@foreach($candidates as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->name }}</option>@endforeach</select></label><button name="add" value="1">Add project member</button></form>@endif</section>
@if($manage&&$project->status==='active')
<section class="panel"><h2>Create task</h2><form method="post" action="{{ route('projects.task',$project->id) }}">@csrf
<label>Title<input name="title" required maxlength="200"></label><label>Description<textarea name="description" maxlength="4000"></textarea></label>
@php($assignable=$members->filter(fn($m)=>$m->is_active&&$m->role!=='viewer'))@if($assignable->isEmpty())<p class="muted">Add a project member above before creating tasks.</p>@endif<label>Assignee<select name="assigned_to" required>@foreach($assignable as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach</select></label><label>Priority<select name="priority">@foreach(['normal','low','high','urgent'] as $priority)<option>{{ $priority }}</option>@endforeach</select></label><label>Due date<input type="date" name="due_date"></label><button>Create task</button></form></section>
@endif
<section class="panel"><h2>Tasks</h2>@forelse($tasks as $task)<div class="record-divider"><strong>{{ $task->title }}</strong><p>{{ $task->description }}</p><p>{{ $task->status }} · Assignee: {{ $task->assignee_name ?? ('#'.$task->assigned_to) }} · {{ $task->priority }} · Due: {{ $task->due_date??'None' }}</p>
@if($project->status==='active'&&($manage||(auth()->user()->role!=='viewer'&&(int)$task->assigned_to===(int)auth()->id())))
<form method="post" action="{{ route('projects.task.status',[$project->id,$task->id]) }}">@csrf<label>Status<select name="status">@foreach(['pending','in_progress','completed'] as $state)<option @selected($task->status===$state)>{{ $state }}</option>@endforeach</select></label><button>Update status</button></form>@endif
@if($manage&&$project->status==='active')<details><summary>Edit task</summary><form method="post" action="{{ route('projects.task.update',[$project->id,$task->id]) }}">@csrf<label>Title<input name="title" value="{{ $task->title }}" required></label><label>Description<textarea name="description">{{ $task->description }}</textarea></label><label>Assignee<select name="assigned_to">@foreach($members as $member)@if($member->is_active&&$member->role!=='viewer')<option value="{{ $member->id }}" @selected($task->assigned_to==$member->id)>{{ $member->name }}</option>@endif @endforeach</select></label><label>Priority<select name="priority">@foreach(['low','normal','high','urgent'] as $priority)<option @selected($task->priority===$priority)>{{ $priority }}</option>@endforeach</select></label><label>Due date<input type="date" name="due_date" value="{{ $task->due_date }}"></label><button>Save task</button></form></details>@endif
<details><summary>Comments ({{ count($comments[$task->id]??[]) }})</summary>@foreach($comments[$task->id]??[] as $comment)<p><strong>{{ $comment->author??'Former member' }}</strong> · {{ $comment->created_at }}</p><p class="preserve-whitespace">{{ $comment->body }}</p>@endforeach
@if($project->status==='active'&&auth()->user()->role!=='viewer')<form method="post" action="{{ route('projects.task.comment',[$project->id,$task->id]) }}">@csrf<label>Comment<textarea name="body" required maxlength="2000"></textarea></label><button>Add comment</button></form>@endif</details></div>@empty<p>No tasks.</p>@endforelse
<p>@if($tasks->previousPageUrl())<a href="{{ $tasks->previousPageUrl() }}">Previous</a>@endif @if($tasks->nextPageUrl())<a href="{{ $tasks->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
