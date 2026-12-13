@extends('layouts.whm')

@section('title', 'Services')

@section('content')
    @include('services._panel', ['prefix' => 'admin.services'])
@endsection
