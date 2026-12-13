@extends('layouts.app')

@section('title', 'Cron jobs')

@section('content')
    @include('cron._panel', ['prefix' => 'cron'])
@endsection
