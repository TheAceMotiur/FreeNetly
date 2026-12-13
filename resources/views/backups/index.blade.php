@extends('layouts.app')

@section('title', 'Backups')

@section('content')
    @include('backups._panel', ['prefix' => 'backups'])
@endsection
