@extends('layouts.app')

@php
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Projects', 'url' => route('projects.index')],
        ['label' => $project->key, 'url' => route('projects.show', $project)],
        ['label' => 'Edit'],
    ];
@endphp

@section('title', 'Edit '.$project->key.' - '.config('app.name', 'SprintFlow'))
@section('page-title', 'Edit '.$project->name)
@section('page-subtitle', 'Update project details for '.$project->key.'.')

@section('page-actions')
    <x-button variant="secondary" size="sm" :href="route('projects.show', $project)">
        <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
        <span>Back to Project</span>
    </x-button>
@endsection

@section('content')
    @include('projects.partials.form', [
        'mode' => 'edit',
        'action' => route('projects.update', $project),
        'cancelUrl' => route('projects.show', $project),
        'submitLabel' => 'Save Changes',
    ])
@endsection
