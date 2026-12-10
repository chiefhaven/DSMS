@extends('layouts.backend')

@section('title', 'Dashboard')

@section('content')
    <div class="content content-full">
        <div class="row g-4 items-push">
            <div class="col-12">
                @include('dashboard_partials.quotes')
            </div>
        </div>
    </div>
@endsection
