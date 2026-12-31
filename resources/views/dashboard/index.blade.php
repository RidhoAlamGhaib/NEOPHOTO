@extends('layouts.dashboard')

@section('content')
    @livewire('dashboard.⚡index', ['generationTypes' => $generationTypes, 'marketingInsights' => $insights])
@endsection
