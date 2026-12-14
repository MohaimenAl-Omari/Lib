<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', __('University Library')) · LibraLoan</title>
    @if(app()->isLocale('ar'))
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.rtl.min.css" rel="stylesheet" integrity="sha384-fFMX5LqaHoT6olm8r/JTe3Dg4+vFEFXrVlhIo8IGs96iA+JhgKLLYwY4y2fHeyMY" crossorigin="anonymous">
    @else
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    @endif
    <link rel="stylesheet" href="{{ asset('library.css') }}">
    <script src="{{ asset('library.js') }}" defer></script>
</head>
<body>
<a class="visually-hidden-focusable skip-link" href="#main">{{ __('Skip to content') }}</a>
<header class="site-header">
    <nav class="container library-nav" aria-label="{{ __('Main navigation') }}">
        <a class="wordmark" href="{{ url('/') }}"><span class="brand-mark" aria-hidden="true">LL</span> LibraLoan</a>
        @auth
            <div class="nav-links">
                <a href="{{ route('catalog') }}" @if(request()->routeIs('catalog')) aria-current="page" @endif>{{ __('Catalog') }}</a>
                @foreach (['loans' => 'My loans', 'holds' => 'My holds', 'reading' => 'Reading list'] as $name => $label)
                    @continue(auth()->user()->role === 'admin')
                    <a href="{{ route($name) }}" @if(request()->routeIs($name)) aria-current="page" @endif>{{ __($label) }}</a>
                @endforeach
                @if(in_array(auth()->user()->role, ['librarian', 'admin'], true))
                    <a href="{{ route('desk') }}" @if(request()->routeIs('desk')) aria-current="page" @endif>{{ __('Library desk') }}</a>
                    <a href="{{ route('admin.demand') }}" @if(request()->routeIs('admin.demand')) aria-current="page" @endif>{{ __('Demand') }}</a>
                @endif
                @if(auth()->user()->role === 'admin')
                    <a href="{{ route('admin.accounts') }}" @if(request()->routeIs('admin.accounts*')) aria-current="page" @endif>{{ __('User accounts') }}</a>
                    <a href="{{ route('admin.audit') }}" @if(request()->routeIs('admin.audit')) aria-current="page" @endif>{{ __('Audit') }}</a>
                @endif
            </div>
        @endauth
        <div class="nav-tools">
        @auth
            <form action="{{ route('logout') }}" method="post" class="d-flex align-items-center gap-2">
                @csrf
                <span class="role">{{ __(ucfirst(auth()->user()->role)) }}</span>
                <button class="btn btn-sm btn-outline-secondary">{{ __('Sign out') }}</button>
            </form>
        @endauth
        <form method="post" action="{{ route('locale.update', app()->isLocale('ar') ? 'en' : 'ar') }}">
            @csrf
            @if(app()->isLocale('ar'))
                <button class="btn btn-sm btn-outline-secondary" lang="en" dir="ltr">English</button>
            @else
                <button class="btn btn-sm btn-outline-secondary" lang="ar" dir="rtl">العربية</button>
            @endif
        </form>
        </div>
    </nav>
</header>
<main id="main" class="container main-content" tabindex="-1">
    @if(session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
<footer class="container library-footer"><span>LibraLoan</span><span>{{ __('Jordan University of Science and Technology · Main Library') }}</span></footer>
</body>
</html>
