@extends('layouts.whm')

@section('title', 'Backups')

@section('content')
    @include('backups._panel', ['prefix' => 'admin.backups'])
@endsection
