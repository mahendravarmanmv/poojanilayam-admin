<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Authentication - Pooja Nilayam</title>
    @vite('resources/scss/admin.scss')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">
</head>
<body class="bg-primary">
<div class="bg-primary bg-gradient min-vh-100 d-flex align-items-center py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-12 col-sm-9 col-md-7 col-lg-5 col-xl-4">
                <div class="text-center text-white mb-4">
                    <span class="d-inline-flex align-items-center justify-content-center bg-gold text-dark rounded-4 p-3 fs-2 lh-1 shadow"><i class="bi bi-flower1"></i></span>
                    <h1 class="h3 fw-bold mt-3 mb-1">Pooja Nilayam</h1>
                    <p class="text-gold small text-uppercase fw-semibold mb-0">Administration Operations Portal</p>
                </div>

                <div class="card border-0 shadow-lg rounded-4">
                    <div class="card-body p-4 p-md-5">
                        <h2 class="h5 fw-bold mb-1">Sign in</h2>
                        <p class="text-body-secondary small mb-4">Use your administrator account to continue.</p>

                        @if($errors->any())
                            <div class="alert alert-danger border-0 border-start border-4 border-danger py-2 small mb-3" role="alert">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $errors->first() }}
                            </div>
                        @endif

                        <form action="{{ route('admin.login.submit') }}" method="POST">
                            @csrf
                            <div class="mb-3">
                                <label for="adminEmail" class="form-label small fw-semibold">Email Address</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-body-tertiary"><i class="bi bi-envelope"></i></span>
                                    <input type="email" id="adminEmail" name="email" class="form-control" required autofocus autocomplete="username" placeholder="admin@poojanilayam.com">
                                </div>
                            </div>
                            <div class="mb-4">
                                <label for="adminPassword" class="form-label small fw-semibold">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-body-tertiary"><i class="bi bi-lock"></i></span>
                                    <input type="password" id="adminPassword" name="password" class="form-control" required autocomplete="current-password" placeholder="••••••••">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Sign In to Admin <i class="bi bi-arrow-right ms-1"></i></button>
                        </form>
                    </div>
                </div>

                <p class="text-center text-white-50 small mt-4 mb-0"><i class="bi bi-shield-lock me-1"></i>Authorised staff only</p>
            </div>
        </div>
    </div>
</div>
</body>
</html>
