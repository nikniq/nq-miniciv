@extends('errors.layout')
@section('code', '503')
@section('heading', 'Back after a short break')
@section('message', 'Mini Civilisation is being updated. Your empire will be waiting in a minute or two.')
@section('actions')<button class="ghost" onclick="location.reload()">Try again</button>@endsection
