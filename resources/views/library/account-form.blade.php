@extends('library.layout')
@php($editing = isset($user))
@section('title', $editing ? __('Edit account') : __('Add account'))
@section('content')
<a class="back-link" href="{{ route('admin.accounts') }}">{{ __('User accounts') }}</a>
<div class="page-heading"><h1>{{ $editing ? __('Edit account') : __('Add account') }}</h1></div>
<section class="panel">
    <form method="post" action="{{ $editing ? route('admin.accounts.update', $user) : route('admin.accounts.store') }}" class="stacked-form">
        @csrf
        @if($editing) @method('PUT') @endif
        <label>{{ __('Name') }}<input class="form-control" name="name" value="{{ old('name', $user->name ?? '') }}" required maxlength="180"></label>
        <label>{{ __('Email') }}<input class="form-control" name="email" type="email" value="{{ old('email', $user->email ?? '') }}" required maxlength="255" dir="ltr"></label>
        <label>{{ __('Role') }}<select class="form-select" name="role" required>
            @foreach(\App\Models\User::ROLES as $role)
                <option value="{{ $role }}" @selected(old('role', $user->role ?? 'student') === $role)>{{ __(ucfirst($role)) }}</option>
            @endforeach
        </select></label>
        <label>{{ __('Account status') }}<select class="form-select" name="active" required>
            <option value="1" @selected((string) old('active', $editing && !$user->isActive() ? '0' : '1') === '1')>{{ __('Active') }}</option>
            <option value="0" @selected((string) old('active', $editing && !$user->isActive() ? '0' : '1') === '0')>{{ __('Disabled') }}</option>
        </select></label>
        <label>{{ __('LibraLoan password') }}<input class="form-control" name="password" type="password" minlength="8" autocomplete="new-password" @required(!$editing)></label>
        @if($editing)<p class="mb-0">{{ __('Leave the password blank to keep the current password.') }}</p>@endif
        <label>{{ __('Confirm password') }}<input class="form-control" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" @required(!$editing)></label>
        <button class="btn btn-primary">{{ __('Save account') }}</button>
    </form>
</section>
@endsection
