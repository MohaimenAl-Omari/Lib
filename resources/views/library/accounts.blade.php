@extends('library.layout')
@section('title', __('User accounts'))
@section('content')
<div class="page-heading"><h1>{{ __('User accounts') }}</h1></div>
<section class="panel">
    <form method="get" action="{{ route('admin.accounts') }}" class="inline-form mb-3">
        <label>{{ __('Name or email') }}<input class="form-control" type="search" name="q" value="{{ request('q') }}" maxlength="120"></label>
        <label>{{ __('Role') }}<select class="form-select" name="role">
            <option value="">{{ __('All roles') }}</option>
            @foreach(\App\Models\User::ROLES as $role)
                <option value="{{ $role }}" @selected(request('role') === $role)>{{ __(ucfirst($role)) }}</option>
            @endforeach
        </select></label>
        <button class="btn btn-outline-secondary">{{ __('Search') }}</button>
        <a class="btn btn-primary" href="{{ route('admin.accounts.create') }}">{{ __('Add account') }}</a>
    </form>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Email') }}</th><th scope="col">{{ __('Role') }}</th><th scope="col">{{ __('Account status') }}</th><th scope="col">{{ __('Action') }}</th></tr></thead>
            <tbody>
            @forelse($users as $user)
                <tr><th scope="row">{{ $user->name }}</th><td><bdi>{{ $user->email }}</bdi></td><td>{{ __(ucfirst($user->role)) }}</td><td>{{ $user->isActive() ? __('Active') : __('Disabled') }}</td><td><a href="{{ route('admin.accounts.edit', $user) }}">{{ __('Edit account') }}</a></td></tr>
            @empty
                <tr><td colspan="5">{{ __('No matching accounts.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $users->links('pagination::bootstrap-5') }}
</section>
@endsection
