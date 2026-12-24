@extends('errors.layout')
@section('code', '500')
@section('heading', 'Something broke in the capital')
@section('message', 'An unexpected error stopped this page. It has been logged; your saved games are safe.')
@section('actions')<button class="ghost" onclick="location.reload()">Try again</button>@endsection
