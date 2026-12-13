@extends('layouts.whm')

@section('title', 'E-mail')

@section('content')
    @include('mail._panel', ['prefix' => 'admin.mail'])
@endsection
