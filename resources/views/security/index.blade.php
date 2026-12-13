@extends('layouts.app')

@section('title', 'Security')

@section('content')
    @include('security._panel', ['prefix' => 'security'])
@endsection
