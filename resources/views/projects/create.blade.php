@extends('layouts.app')

@php
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Projects', 'url' => route('projects.index')],
        ['label' => 'New Project'],
    ];
@endphp

@section('title', 'New Project - '.config('app.name', 'SprintFlow'))
@section('page-title', 'New Project')
@section('page-subtitle', 'Create a Draft project with ownership, scope, and planning details.')

@section('page-actions')
    <x-button variant="secondary" size="sm" :href="route('projects.index')">
        <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
        <span>Back to Projects</span>
    </x-button>
@endsection

@section('content')
    @include('projects.partials.form', [
        'mode' => 'create',
        'action' => route('projects.store'),
        'cancelUrl' => route('projects.index'),
        'submitLabel' => 'Create Project',
    ])
@endsection
