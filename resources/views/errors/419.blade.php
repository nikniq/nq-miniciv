@extends('errors.layout')
@section('code', '419')
@section('heading', 'Your orders went stale')
@section('message', 'The page sat open too long and your session expired. Reload it and try again; your game is safe.')
@section('actions')<button class="ghost" onclick="location.reload()">Reload</button>@endsection
