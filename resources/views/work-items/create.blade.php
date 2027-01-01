@extends('layouts.app')

@php
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Projects', 'url' => route('projects.index')],
        ['label' => $project->key.' - '.$project->name, 'url' => route('projects.show', $project)],
        ['label' => 'Work Items', 'url' => route('projects.work-items.index', $project)],
        ['label' => 'New Work Item'],
    ];
@endphp

@section('title', 'New Work Item - '.$project->key.' - '.config('app.name', 'SprintFlow'))
@section('page-title', 'New Work Item')
@section('page-subtitle', 'Create an Epic, Story, Task, or Bug in '.$project->name.' ('.$project->key.').')

@section('page-actions')
    <x-button variant="secondary" size="sm" :href="route('projects.work-items.index', $project)">
        <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
        <span>Back to Work Items</span>
    </x-button>
@endsection

@section('content')
    @include('work-items.partials.form', [
        'action' => route('projects.work-items.store', $project),
        'method' => 'POST',
        'cancelUrl' => route('projects.work-items.index', $project),
        'submitLabel' => 'Create Work Item',
    ])
@endsection
