@component('layouts.app', ['title' => 'Login'])
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Sign in</h1>

                    @if (session('status'))
                        <div class="alert alert-success" role="alert">
                            {{ session('status') }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input
                                id="email"
                                type="email"
                                name="email"
                                value="{{ old('email') }}"
                                required
                                autofocus
                                class="form-control @error('email') is-invalid @enderror"
                            >
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input
                                id="password"
                                type="password"
                                name="password"
                                required
                                class="form-control @error('password') is-invalid @enderror"
                            >
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3 form-check">
                            <input id="remember" type="checkbox" name="remember" class="form-check-input">
                            <label for="remember" class="form-check-label">Remember me</label>
                        </div>

                        <div class="d-flex justify-content-between align-items-center">
                            <a href="{{ route('password.request') }}" class="text-decoration-none small">
                                Forgot your password?
                            </a>
                            <button type="submit" class="btn btn-primary">Login</button>
                        </div>
                    </form>

                    @if (config('services.google.client_id'))
                        <hr class="my-3">
                        <a href="{{ route('auth.google.redirect') }}" class="btn btn-outline-secondary w-100">
                            <i class="bi bi-google me-2"></i>Continue with Google
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endcomponent
