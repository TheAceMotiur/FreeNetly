@extends('layouts.whm')

@section('title', 'Admin security')

@section('content')
    @include('security._panel', ['prefix' => 'admin.security'])
@endsection
