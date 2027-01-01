@extends('layouts.app')

@php
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Projects', 'url' => route('projects.index')],
        ['label' => $project->key.' - '.$project->name, 'url' => route('projects.show', $project)],
        ['label' => 'Work Items', 'url' => route('projects.work-items.index', $project)],
        ['label' => $workItem->item_key, 'url' => route('projects.work-items.show', [$project, $workItem])],
        ['label' => 'Edit'],
    ];
@endphp

@section('title', 'Edit '.$workItem->item_key.' - '.config('app.name', 'SprintFlow'))
@section('page-title', 'Edit '.$workItem->item_key)
@section('page-subtitle', 'Update details, hierarchy, estimates, and assignment for '.$workItem->title.'.')

@section('page-actions')
    <x-button variant="secondary" size="sm" :href="route('projects.work-items.show', [$project, $workItem])">
        <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
        <span>Back to Details</span>
    </x-button>
@endsection

@section('content')
    @include('work-items.partials.form', [
        'action' => route('projects.work-items.update', [$project, $workItem]),
        'method' => 'PUT',
        'cancelUrl' => route('projects.work-items.show', [$project, $workItem]),
        'submitLabel' => 'Save Changes',
    ])
@endsection
