@extends('portal.layout')
@section('title','Projects and teams')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a></p>
<section class="panel"><h1>Projects and teams</h1><p>Project access is explicit. Team membership does not automatically grant project access.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@forelse($projects as $project)<p><a href="{{ route('projects.show',$project->id) }}">{{ $project->name }}</a> · {{ $project->status }}</p>@empty<p>No accessible projects.</p>@endforelse
<p>@if($projects->previousPageUrl())<a href="{{ $projects->previousPageUrl() }}">Previous</a>@endif @if($projects->nextPageUrl())<a href="{{ $projects->nextPageUrl() }}">Next</a>@endif</p></section>
@if($manage)
<section class="panel"><h2>Create project</h2><form method="post" action="{{ route('projects.create') }}">@csrf
<label>Name<input name="name" required maxlength="150"></label><label>Description<textarea name="description" maxlength="4000"></textarea></label>
<label>Team (optional)<select name="team_id"><option value="">None</option>@foreach($teams as $team)<option value="{{ $team->id }}">{{ $team->name }}</option>@endforeach</select></label><button>Create project</button></form></section>
<section class="panel"><h2>Teams</h2><form method="post" action="{{ route('projects.team') }}">@csrf
<label>Team name<input name="name" required maxlength="120"></label><label>Department (optional)<input name="department" maxlength="120"></label><button>Create team</button></form>
@foreach($teams as $team)<h3>{{ $team->name }} — {{ $team->department }}</h3>
@foreach($teamMembers[$team->id]??[] as $member)<p>{{ $member->name }}</p><form method="post" action="{{ route('projects.team.member',$team->id) }}">@csrf<input type="hidden" name="user_id" value="{{ $member->id }}"><button name="add" value="0">Remove member</button></form>@endforeach
<form method="post" action="{{ route('projects.team.member',$team->id) }}">@csrf<label>Add member<select name="user_id">@foreach($members as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach</select></label><button name="add" value="1">Add to team</button></form>
@endforeach</section>
@endif
@endsection
