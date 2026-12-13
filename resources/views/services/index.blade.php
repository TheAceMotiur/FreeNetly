@extends('layouts.app')

@section('title', 'Services')

@section('content')
    @include('services._panel', ['prefix' => 'services'])
@endsection
