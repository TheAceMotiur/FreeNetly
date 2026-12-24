@extends($layout)

@section('title', 'Spam Filters')

@section('content')

    @include('mail._protection', ['prefix' => $prefix])
@endsection
