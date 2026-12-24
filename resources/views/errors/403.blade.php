@extends('errors.layout')
@section('code', '403')
@section('heading', 'Your envoys were turned away')
@section('message', 'You do not have access to this page. If it is someone else\'s game, only they can play it.')
@section('actions')<button class="ghost" onclick="history.back()">Go back</button>@endsection
