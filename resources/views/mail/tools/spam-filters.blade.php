@extends($layout)

@section('title', 'Spam Filters')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'spam-filters'])

    @include('mail._protection', ['prefix' => $prefix])
@endsection
