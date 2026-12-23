<!DOCTYPE html>
<html lang="en">
<head>
    @include('admin.layouts._head')
    <title>Sign in - Pooja Go Admin</title>
</head>
<body class="bg-body">
<main class="container-fluid">
    <div class="row min-vh-100">
        <div class="col-lg-7 pg-peacock text-white d-flex flex-column justify-content-between p-4 p-lg-5">
            <img src="{{ asset('images/logo.webp') }}" width="204" height="68" alt="Pooja Go" class="img-fluid align-self-start">
            <div class="d-none d-lg-block col-xl-9">
                <h1 class="display-5 fw-bold mb-3">Every pooja, priest and order, looked after in one place.</h1>
                <p class="fs-5 text-white-50 mb-0">Bookings, the store, donations and customers of Pooja Go.</p>
            </div>
            <p class="small text-white-50 mb-0 d-none d-lg-block">&copy; {{ now()->year }} Pooja Go</p>
        </div>

        <div class="col-lg-5 d-flex align-items-start align-items-lg-center justify-content-center p-4 p-lg-5">
            <div class="col-12 col-sm-9 col-md-7 col-lg-11 col-xl-9 col-xxl-8">
                <h2 class="h3 mb-1">Sign in to the admin</h2>
                <p class="text-body-secondary mb-4">For the Pooja Go team only.</p>

                @if ($errors->any())
                    <div class="alert alert-danger d-flex gap-2" role="alert"><i class="bi bi-exclamation-triangle-fill"></i><div>{{ $errors->first() }}</div></div>
                @endif

                <form action="{{ route('admin.login.submit') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="adminEmail" class="form-label">Email address</label>
                        <input type="email" id="adminEmail" name="email" value="{{ old('email') }}" class="form-control form-control-lg" required autofocus autocomplete="username">
                    </div>
                    <div class="mb-3">
                        <label for="adminPassword" class="form-label">Password</label>
                        <div class="input-group input-group-lg">
                            <input type="password" id="adminPassword" name="password" class="form-control" required autocomplete="current-password">
                            <button type="button" class="btn btn-outline-secondary" data-show-password="#adminPassword" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
                        </div>
                    </div>
                    <div class="form-check mb-4">
                        <input type="checkbox" class="form-check-input" id="adminRemember" name="remember" value="1">
                        <label class="form-check-label" for="adminRemember">Keep me signed in on this device</label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg w-100">Sign in</button>
                </form>
            </div>
        </div>
    </div>
</main>
</body>
</html>
