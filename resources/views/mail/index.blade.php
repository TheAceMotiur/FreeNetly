@extends('layouts.app')

@section('title', 'E-mail')

@section('content')
    @include('mail._panel', ['prefix' => 'mail'])
@endsection
