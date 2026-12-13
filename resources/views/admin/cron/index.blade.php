@extends('layouts.whm')

@section('title', 'Cron jobs')

@section('content')
    @include('cron._panel', ['prefix' => 'admin.cron'])
@endsection
