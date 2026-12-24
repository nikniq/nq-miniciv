@extends('errors.layout')
@section('code', '404')
@section('heading', 'Lost in the fog of war')
@section('message', 'This land is unexplored, or the game you were looking for no longer exists.')
@section('actions')<button class="ghost" onclick="history.back()">Go back</button>@endsection
