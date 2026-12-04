<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6 d-flex flex-column gap-4">
        <div class="d-flex justify-content-between align-items-center">
            <h1 class="h4 mb-0">Account Settings</h1>
            <a href="{{ route('chat') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Back to Chat
            </a>
        </div>

        {{-- Profile Information --}}
        <div class="card shadow-sm">
            <div class="card-header bg-body fw-semibold">
                Profile Information
            </div>
            <div class="card-body">
                @if (session('profile_status'))
                    <div class="alert alert-success py-2 small">
                        {{ session('profile_status') }}
                    </div>
                @endif

                <form wire:submit="updateProfile" class="d-flex flex-column gap-3">
                    <div>
                        <label for="username" class="form-label">Username</label>
                        <div class="input-group">
                            <span class="input-group-text">@</span>
                            <input
                                id="username"
                                type="text"
                                class="form-control bg-body-tertiary"
                                value="{{ $username }}"
                                readonly
                                disabled
                            >
                        </div>
                        <div class="form-text">Your username cannot be changed.</div>
                    </div>

                    <div>
                        <label for="name" class="form-label">Name</label>
                        <input
                            id="name"
                            type="text"
                            class="form-control @error('name', 'updateProfileInformation') is-invalid @enderror"
                            wire:model="name"
                            required
                        >
                        @error('name', 'updateProfileInformation')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div>
                        <label for="email" class="form-label">Email</label>
                        <input
                            id="email"
                            type="email"
                            class="form-control @error('email', 'updateProfileInformation') is-invalid @enderror"
                            wire:model="email"
                            required
                        >
                        @error('email', 'updateProfileInformation')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary">
                            Save Profile
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Update Password --}}
        <div class="card shadow-sm">
            <div class="card-header bg-body fw-semibold">
                {{ $hasPassword ? 'Update Password' : 'Set Password' }}
            </div>
            <div class="card-body">
                @if (session('password_status'))
                    <div class="alert alert-success py-2 small">
                        {{ session('password_status') }}
                    </div>
                @endif

                <form wire:submit="updatePassword" class="d-flex flex-column gap-3">
                    @if ($hasPassword)
                        <div>
                            <label for="current_password" class="form-label">Current Password</label>
                            <input
                                id="current_password"
                                type="password"
                                class="form-control @error('current_password', 'updatePassword') is-invalid @enderror"
                                wire:model="current_password"
                                required
                            >
                            @error('current_password', 'updatePassword')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    @endif

                    <div>
                        <label for="password" class="form-label">New Password</label>
                        <input
                            id="password"
                            type="password"
                            class="form-control @error('password', 'updatePassword') is-invalid @enderror"
                            wire:model="password"
                            required
                        >
                        @error('password', 'updatePassword')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div>
                        <label for="password_confirmation" class="form-label">Confirm Password</label>
                        <input
                            id="password_confirmation"
                            type="password"
                            class="form-control"
                            wire:model="password_confirmation"
                            required
                        >
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary">
                            {{ $hasPassword ? 'Update Password' : 'Set Password' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Blocked Users --}}
        <div class="card shadow-sm">
            <div class="card-header bg-body fw-semibold">
                Blocked Users
            </div>
            <div class="card-body">
                @if (session('block_status'))
                    <div class="alert alert-success py-2 small">
                        {{ session('block_status') }}
                    </div>
                @endif

                @if ($blockedUsers->isEmpty())
                    <p class="text-muted small mb-0">You have not blocked any users.</p>
                @else
                    <div class="list-group list-group-flush">
                        @foreach ($blockedUsers as $block)
                            <div class="list-group-item px-0 d-flex justify-content-between align-items-center" wire:key="blocked-{{ $block->blocked_id }}">
                                <div>
                                    <div class="fw-semibold">{{ $block->blocked?->name ?? 'Unknown User' }}</div>
                                    <div class="text-muted small">{{ '@' . ($block->blocked?->username ?? 'unknown') }}</div>
                                </div>
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary btn-sm"
                                    wire:click="unblockUser({{ $block->blocked_id }})"
                                >
                                    Unblock
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
