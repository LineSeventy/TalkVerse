@component('layouts.app', ['title' => 'Chat'])
    <div class="card shadow-sm">
        <div class="card-body">
            <h1 class="h4 mb-2">
                <i class="bi bi-chat-left-text me-2"></i>Chat
            </h1>
            <p class="text-muted mb-0">
                Signed in as <strong>{{ '@' . auth()->user()->username }}</strong>.
            </p>
        </div>
    </div>
@endcomponent
