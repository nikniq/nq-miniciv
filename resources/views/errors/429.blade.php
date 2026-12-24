@extends('errors.layout')
@section('code', '429')
@section('heading', 'Slow down, ruler')
@section('message', 'Too many orders in a short time. Wait a moment, then try again.')
@section('actions')<button class="ghost" onclick="history.back()">Go back</button>@endsection
