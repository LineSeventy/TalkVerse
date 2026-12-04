<div
    class="row g-3"
    data-total-unread="{{ $this->totalUnreadCount }}"
    x-data="{
        activeId: @entangle('activeConversationId'),
        authUserId: {{ $authUserId }},
        authUsername: @js(auth()->user()->username),
        typingUser: null,
        typingTimeout: null,
        lastWhisperAt: 0,
        subscribedChannelId: null,
        onlineUserIds: [],
        muted: localStorage.getItem('chat_muted') === '1',
        baseTitle: @js(config('app.name', 'Talkverse')),

        init() {
            if (window.Echo) {
                window.Echo.join('presence.online')
                    .here((users) => {
                        this.onlineUserIds = users.map((u) => u.id);
                    })
                    .joining((user) => {
                        if (!this.onlineUserIds.includes(user.id)) {
                            this.onlineUserIds.push(user.id);
                        }
                    })
                    .leaving((user) => {
                        this.onlineUserIds = this.onlineUserIds.filter((id) => id !== user.id);
                    });
            }

            this.$watch('activeId', (newId, oldId) => {
                if (oldId && this.subscribedChannelId === oldId && window.Echo) {
                    window.Echo.leave('conversations.' + oldId);
                    this.subscribedChannelId = null;
                }
                this.typingUser = null;
                if (newId) {
                    this.subscribeConversation(newId);
                    this.$nextTick(() => this.scrollToBottom());
                }
            });

            if (this.activeId) {
                this.subscribeConversation(this.activeId);
                this.$nextTick(() => this.scrollToBottom());
            }

            window.addEventListener('scroll-to-bottom', () => {
                this.$nextTick(() => this.scrollToBottom());
            });

            this.syncTitle();
            if (window.Livewire) {
                Livewire.hook('morph.updated', ({ el }) => {
                    if (el === this.$el || this.$el.contains(el)) {
                        this.syncTitle();
                    }
                });
            }
        },

        syncTitle() {
            const count = Number(this.$el.dataset.totalUnread || 0);
            document.title = count > 0 ? `(${count}) ${this.baseTitle}` : this.baseTitle;
        },

        toggleMute() {
            this.muted = !this.muted;
            localStorage.setItem('chat_muted', this.muted ? '1' : '0');
        },

        playChime() {
            if (this.muted || !document.hidden) return;
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;
                const ctx = new AudioCtx();
                if (ctx.state === 'suspended') {
                    ctx.resume().catch(() => {});
                }
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(880, ctx.currentTime);
                gain.gain.setValueAtTime(0.05, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.18);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.18);
            } catch (_) {}
        },

        destroy() {
            if (this.subscribedChannelId && window.Echo) {
                window.Echo.leave('conversations.' + this.subscribedChannelId);
                this.subscribedChannelId = null;
            }
            if (window.Echo) {
                window.Echo.leave('presence.online');
            }
        },

        isOnline(userId) {
            return this.onlineUserIds.includes(userId);
        },

        subscribeConversation(id) {
            if (!window.Echo || !id) return;
            this.subscribedChannelId = id;

            window.Echo.private('conversations.' + id)
                .listen('.message.sent', (e) => {
                    if (e.sender_id !== this.authUserId) {
                        this.playChime();
                        this.$wire.handleMessageSent();
                    }
                })
                .listen('.message.deleted', () => {
                    this.$wire.$refresh();
                })
                .listen('.messages.read', (e) => {
                    if (e.reader_id !== this.authUserId) {
                        this.$wire.handleMessagesRead();
                    }
                })
                .listenForWhisper('typing', (e) => {
                    if (e.userId === this.authUserId) return;

                    if (e.typing) {
                        this.typingUser = e.username;
                        clearTimeout(this.typingTimeout);
                        this.typingTimeout = setTimeout(() => {
                            this.typingUser = null;
                        }, 2500);
                    } else {
                        this.typingUser = null;
                    }
                });
        },

        sendTypingWhisper() {
            if (!window.Echo || !this.activeId) return;

            const now = Date.now();
            if (now - this.lastWhisperAt > 1000) {
                this.lastWhisperAt = now;
                window.Echo.private('conversations.' + this.activeId)
                    .whisper('typing', {
                        userId: this.authUserId,
                        username: this.authUsername,
                        typing: true,
                    });
            }

            clearTimeout(this.stopTypingTimer);
            this.stopTypingTimer = setTimeout(() => {
                if (window.Echo && this.activeId) {
                    window.Echo.private('conversations.' + this.activeId)
                        .whisper('typing', {
                            userId: this.authUserId,
                            username: this.authUsername,
                            typing: false,
                        });
                }
            }, 2000);
        },

        scrollToBottom() {
            const el = this.$refs.messagesContainer;
            if (el) {
                el.scrollTop = el.scrollHeight;
            }
        }
    }"
>
    {{-- Left Pane: Search, Requests, Accepted Conversations --}}
    <div class="col-12 col-md-4 col-lg-4 flex-column gap-3 {{ $activeConversationId ? 'd-none d-md-flex' : 'd-flex' }}">
        @error('rateLimit')
            <div class="alert alert-warning alert-dismissible fade show mb-0 py-2 small" role="alert">
                {{ $message }}
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @enderror

        {{-- Search by @username --}}
        <div class="card shadow-sm">
            <div class="card-header bg-body fw-semibold">
                <i class="bi bi-search me-1"></i>Find People
            </div>
            <div class="card-body">
                <div class="input-group input-group-sm">
                    <span class="input-group-text">@</span>
                    <input
                        type="text"
                        class="form-control"
                        placeholder="Search username..."
                        wire:model.live.debounce.300ms="search"
                    >
                </div>

                @if ($this->searchResults->isNotEmpty())
                    <ul class="list-group list-group-flush mt-2">
                        @foreach ($this->searchResults as $result)
                            @php
                                $target = $result->user;
                                $conv = $result->conversation;
                            @endphp
                            <li
                                wire:key="search-{{ $target->id }}"
                                class="list-group-item px-0 d-flex justify-content-between align-items-center"
                            >
                                <div>
                                    <div class="fw-medium">{{ '@' . $target->username }}</div>
                                    <small class="text-muted">{{ $target->name }}</small>
                                </div>

                                @if (! $conv)
                                    <button
                                        type="button"
                                        class="btn btn-primary btn-sm"
                                        wire:click="requestChat({{ $target->id }})"
                                    >
                                        Request Chat
                                    </button>
                                @elseif ($conv->isPending())
                                    <span class="badge text-bg-secondary">Pending</span>
                                @elseif ($conv->isRejected())
                                    <button
                                        type="button"
                                        class="btn btn-outline-primary btn-sm"
                                        wire:click="requestChat({{ $target->id }})"
                                    >
                                        Request Again
                                    </button>
                                @elseif ($conv->isAccepted())
                                    <button
                                        type="button"
                                        class="btn btn-success btn-sm"
                                        wire:click="selectConversation({{ $conv->id }})"
                                    >
                                        Open Chat
                                    </button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @elseif (trim($search) !== '')
                    <p class="text-muted small mb-0 mt-2">No matching users found.</p>
                @endif
            </div>
        </div>

        {{-- Incoming Requests --}}
        @if ($this->incomingRequests->isNotEmpty())
            <div class="card shadow-sm border-primary">
                <div class="card-header bg-primary text-white fw-semibold">
                    <i class="bi bi-inbox me-1"></i>Incoming Requests
                </div>
                <ul class="list-group list-group-flush">
                    @foreach ($this->incomingRequests as $conv)
                        @php $other = $conv->otherUser($authUserId); @endphp
                        <li
                            wire:key="incoming-{{ $conv->id }}"
                            class="list-group-item d-flex justify-content-between align-items-center"
                        >
                            <span class="fw-medium">{{ '@' . $other?->username }}</span>
                            <div class="btn-group btn-group-sm">
                                <button
                                    type="button"
                                    class="btn btn-success"
                                    wire:click="acceptRequest({{ $conv->id }})"
                                >
                                    Accept
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-outline-danger"
                                    wire:click="rejectRequest({{ $conv->id }})"
                                >
                                    Reject
                                </button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Outgoing Pending Requests --}}
        @if ($this->outgoingRequests->isNotEmpty())
            <div class="card shadow-sm">
                <div class="card-header bg-body fw-semibold">
                    <i class="bi bi-send me-1"></i>Outgoing Requests
                </div>
                <ul class="list-group list-group-flush">
                    @foreach ($this->outgoingRequests as $conv)
                        @php $other = $conv->otherUser($authUserId); @endphp
                        <li
                            wire:key="outgoing-{{ $conv->id }}"
                            class="list-group-item d-flex justify-content-between align-items-center"
                        >
                            <span>{{ '@' . $other?->username }}</span>
                            <span class="badge text-bg-warning">Pending</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Accepted Conversations --}}
        <div class="card shadow-sm">
            <div class="card-header bg-body fw-semibold">
                <i class="bi bi-chat-dots me-1"></i>Conversations
            </div>
            <div class="list-group list-group-flush">
                @forelse ($this->acceptedConversations as $conv)
                    @php $other = $conv->otherUser($authUserId); @endphp
                    <button
                        type="button"
                        wire:key="accepted-{{ $conv->id }}"
                        wire:click="selectConversation({{ $conv->id }})"
                        class="list-group-item list-group-item-action d-flex justify-content-between align-items-center {{ $activeConversationId === $conv->id ? 'active' : '' }}"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <span
                                class="rounded-circle d-inline-block"
                                style="width: 8px; height: 8px;"
                                :class="isOnline({{ $other?->id ?? 0 }}) ? 'bg-success' : 'bg-secondary'"
                                :title="isOnline({{ $other?->id ?? 0 }}) ? 'Online' : 'Offline'"
                            ></span>
                            <span class="fw-medium">{{ '@' . $other?->username }}</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            @if (($conv->unread_count ?? 0) > 0)
                                <span class="badge bg-primary rounded-pill">{{ $conv->unread_count }}</span>
                            @endif
                            @if ($conv->last_message_at)
                                <small class="{{ $activeConversationId === $conv->id ? 'text-white-50' : 'text-muted' }}">
                                    {{ $conv->last_message_at->diffForHumans(short: true) }}
                                </small>
                            @endif
                        </div>
                    </button>
                @empty
                    <div class="list-group-item text-muted small">
                        No accepted conversations yet.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Right Pane: Active Conversation --}}
    <div class="col-12 col-md-8 col-lg-8 {{ $activeConversationId ? 'd-block' : 'd-none d-md-block' }}">
        <div class="card shadow-sm h-100 d-flex flex-column" style="min-height: 540px;">
            @if ($this->activeConversation)
                @php
                    $peer = $this->activeConversation->otherUser($authUserId);
                    $latestReadOwnMessageId = $this->messages
                        ->where('sender_id', $authUserId)
                        ->whereNotNull('read_at')
                        ->last()?->id;
                @endphp
                <div class="card-header bg-body d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-outline-secondary btn-sm d-md-none"
                            wire:click="$set('activeConversationId', null)"
                        >
                            &larr; Back
                        </button>
                        <div class="fw-semibold">
                            <i class="bi bi-person-circle me-1"></i>{{ '@' . $peer?->username }}
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2 small">
                        <span
                            class="rounded-circle d-inline-block"
                            style="width: 8px; height: 8px;"
                            :class="isOnline({{ $peer?->id ?? 0 }}) ? 'bg-success' : 'bg-secondary'"
                        ></span>
                        <span
                            :class="isOnline({{ $peer?->id ?? 0 }}) ? 'text-success fw-medium' : 'text-muted'"
                            x-text="isOnline({{ $peer?->id ?? 0 }}) ? 'Online' : 'Offline'"
                        ></span>
                        <button
                            type="button"
                            class="btn btn-outline-secondary btn-sm py-0 px-2"
                            @click="toggleMute()"
                            :title="muted ? 'Unmute alerts' : 'Mute alerts'"
                            :aria-label="muted ? 'Unmute alerts' : 'Mute alerts'"
                        >
                            <i class="bi" :class="muted ? 'bi-bell-slash-fill' : 'bi-bell-fill'"></i>
                        </button>
                        @if ($peer)
                            <button
                                type="button"
                                class="btn btn-outline-danger btn-sm py-0 px-2"
                                wire:click="blockUser({{ $peer->id }})"
                                title="Block user"
                                aria-label="Block user"
                            >
                                <i class="bi bi-slash-circle"></i>
                            </button>
                        @endif
                    </div>
                </div>

                <div
                    x-ref="messagesContainer"
                    class="card-body flex-grow-1 overflow-auto d-flex flex-column gap-2"
                    style="max-height: 420px;"
                >
                    @if ($this->hasOlderMessages)
                        <div class="text-center mb-2">
                            <button
                                type="button"
                                class="btn btn-outline-secondary btn-sm"
                                wire:click="loadOlderMessages"
                            >
                                Load older messages
                            </button>
                        </div>
                    @endif
                    @php $lastDate = null; @endphp
                    @forelse ($this->messages as $message)
                        @php
                            $isMine = $message->sender_id === $authUserId;
                            $msgDate = $message->created_at?->toDateString();
                            $dateLabel = match (true) {
                                $message->created_at?->isToday() => 'Today',
                                $message->created_at?->isYesterday() => 'Yesterday',
                                default => $message->created_at?->format('M j, Y'),
                            };
                        @endphp
                        @if ($msgDate && $msgDate !== $lastDate)
                            @php $lastDate = $msgDate; @endphp
                            <div class="text-center my-2">
                                <span class="badge bg-body-secondary text-body-secondary fw-normal px-3 py-1">
                                    {{ $dateLabel }}
                                </span>
                            </div>
                        @endif
                        <div
                            wire:key="msg-{{ $message->id }}"
                            class="d-flex flex-column {{ $isMine ? 'align-items-end' : 'align-items-start' }}"
                        >
                            <div
                                class="px-3 py-2 rounded-3 {{ $isMine ? 'bg-primary text-white' : 'bg-body-tertiary border' }}"
                                style="max-width: 75%;"
                            >
                                <div class="small fw-semibold mb-1">
                                    {{ '@' . $message->sender->username }}
                                </div>
                                <div>{{ $message->body }}</div>
                            </div>
                            <small class="text-muted mt-1 d-flex align-items-center gap-2" style="font-size: 0.75rem;">
                                <span>{{ $message->created_at?->format('H:i') }}</span>
                                @if ($isMine && $message->id === $latestReadOwnMessageId)
                                    <span class="text-primary fw-medium">Seen</span>
                                @endif
                                @if ($isMine)
                                    <button
                                        type="button"
                                        class="btn btn-link btn-sm p-0 text-muted text-decoration-none"
                                        wire:click="deleteMessage({{ $message->id }})"
                                        title="Delete message"
                                        aria-label="Delete message"
                                    >
                                        <i class="bi bi-trash"></i>
                                    </button>
                                @endif
                            </small>
                        </div>
                    @empty
                        <div class="text-center text-muted my-auto">
                            No messages yet. Say hello!
                        </div>
                    @endforelse
                </div>

                <div class="px-3 pb-1" style="min-height: 22px;">
                    <small class="text-muted fst-italic" x-show="typingUser" x-text="'@' + typingUser + ' is typing...'"></small>
                </div>

                <div class="card-footer bg-body">
                    <form wire:submit="sendMessage" class="d-flex gap-2">
                        <input
                            type="text"
                            class="form-control"
                            placeholder="Type a message..."
                            wire:model="messageBody"
                            x-on:input="sendTypingWhisper()"
                            autocomplete="off"
                        >
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-send"></i>
                        </button>
                    </form>
                    @error('messageBody')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </div>
            @else
                <div class="card-body d-flex flex-column justify-content-center align-items-center text-muted">
                    <i class="bi bi-chat-left-text display-4 mb-3"></i>
                    <p class="mb-0">Select an accepted conversation or search for a username to start chatting.</p>
                </div>
            @endif
        </div>
    </div>
</div>
