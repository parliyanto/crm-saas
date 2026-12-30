@php
    use App\Enums\MessageStatus;
    use Filament\Facades\Filament;

    $local = fn ($time) => $time->timezone(config('crm.timezone'));
    $today = now(config('crm.timezone'));
    $day = fn (string $date): string => match ($date) {
        $today->toDateString() => 'Hari ini',
        $today->copy()->subDay()->toDateString() => 'Kemarin',
        default => \Illuminate\Support\Carbon::parse($date)->translatedFormat('j F Y'),
    };
    $short = fn ($time): string => $local($time)->isSameDay($today) ? $local($time)->format('H.i') : $local($time)->translatedFormat('j M');
@endphp

<x-filament-panels::page>
    <style>
        .ch { --line: var(--gray-200); --card: #fff; --bg: var(--gray-50); --text: var(--gray-950); --muted: var(--gray-600); --mine: var(--primary-100); --late: var(--danger-600); color: var(--text); min-width: 0; font-size: .875rem; }
        .dark .ch { --line: var(--gray-700); --card: var(--gray-900); --bg: var(--gray-950); --text: #fff; --muted: var(--gray-400); --mine: var(--primary-900); --late: var(--danger-400); }
        .ch-note { padding: .75rem 1rem; margin-bottom: 1rem; border: 1px solid var(--line); border-left: 3px solid var(--warning-500); border-radius: .5rem; background: var(--card); }
        .ch a { text-decoration: underline; text-underline-offset: 3px; }
        .ch-box { display: grid; grid-template-columns: minmax(16rem, 21rem) minmax(0, 1fr); height: max(26rem, calc(100dvh - 16.5rem)); background: var(--card); border: 1px solid var(--line); border-radius: .75rem; overflow: hidden; }
        .ch-side { display: flex; flex-direction: column; min-height: 0; border-right: 1px solid var(--line); }
        .ch-filter { display: grid; gap: .625rem; padding: .75rem; border-bottom: 1px solid var(--line); }
        .ch-check { display: flex; align-items: center; gap: .5rem; color: var(--muted); }
        .ch-list { flex: 1; overflow-y: auto; }
        .ch-item { display: block; width: 100%; padding: .75rem; text-align: left; border-bottom: 1px solid var(--line); cursor: pointer; }
        .ch-item:hover, .ch-item[aria-current=true] { background: var(--bg); }
        .ch-item[aria-current=true] { box-shadow: inset 3px 0 0 var(--primary-600); }
        .ch-item:focus-visible { outline: 2px solid var(--primary-500); outline-offset: -2px; }
        .ch-row { display: flex; justify-content: space-between; align-items: baseline; gap: .75rem; }
        .ch-name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ch-small { font-size: .8125rem; color: var(--muted); }
        .ch-row .ch-small { flex: none; font-variant-numeric: tabular-nums; }
        .ch-preview { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ch-wait { color: var(--late); font-weight: 600; }
        .ch-main { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
        .ch-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .625rem 1rem; padding: .75rem 1rem; border-bottom: 1px solid var(--line); }
        .ch-head h2 { margin: 0; font-size: 1rem; font-weight: 600; overflow-wrap: anywhere; }
        .ch-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
        .ch-back { display: none; }
        .ch-thread { flex: 1; overflow-y: auto; padding: 1rem; background: var(--bg); }
        .ch-day { margin: 1rem 0 .75rem; text-align: center; font-size: .8125rem; color: var(--muted); }
        .ch-day:first-child { margin-top: 0; }
        .ch-msg { width: fit-content; max-width: min(34rem, 85%); margin-bottom: .5rem; padding: .5rem .75rem; background: var(--card); border: 1px solid var(--line); border-radius: .75rem; }
        .ch-mine { margin-left: auto; background: var(--mine); border-color: transparent; }
        .ch-text { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.5; }
        .ch-msg img, .ch-msg video { display: block; max-width: 100%; max-height: 20rem; border-radius: .375rem; margin-bottom: .25rem; }
        .ch-msg audio { max-width: 100%; }
        .ch-meta { margin-top: .125rem; font-size: .75rem; color: var(--muted); text-align: right; }
        .ch-mine .ch-meta { color: inherit; opacity: .75; }
        .ch-error { font-size: .8125rem; color: var(--late); }
        .ch-write { padding: .75rem 1rem; border-top: 1px solid var(--line); }
        .ch-compose { display: flex; gap: .625rem; align-items: flex-end; }
        .ch-compose > .fi-input-wrp { flex: 1; min-width: 0; }
        .ch-compose textarea { display: block; width: 100%; min-height: 2.75rem; max-height: 10rem; padding: .625rem .75rem; border: 0; background: transparent; color: inherit; font-size: 1rem; line-height: 1.5; resize: none; outline: none; field-sizing: content; }
        .ch-attach { flex: none; margin-bottom: .375rem; }
        .ch-files { display: flex; flex-wrap: wrap; gap: .5rem; margin: 0 0 .625rem; padding: 0; list-style: none; }
        .ch-files li { display: flex; align-items: center; gap: .5rem; max-width: 100%; padding: .25rem .25rem .25rem .625rem; border: 1px solid var(--line); border-radius: .5rem; background: var(--bg); }
        .ch-files img { width: 2.25rem; height: 2.25rem; margin-left: -.375rem; border-radius: .25rem; object-fit: cover; }
        .ch-files span { overflow: hidden; max-width: 14rem; text-overflow: ellipsis; white-space: nowrap; }
        .ch-quick { max-height: min(17rem, 40dvh); margin-bottom: .625rem; overflow-y: auto; border: 1px solid var(--line); border-radius: .5rem; }
        .ch-quick [role=option] { padding: .5rem .75rem; cursor: pointer; }
        .ch-quick [role=option][aria-selected=true] { background: var(--bg); box-shadow: inset 3px 0 0 var(--primary-600); }
        .ch-quick strong { font-weight: 600; }
        .ch-quick p { margin: 0; padding: .5rem .75rem; }
        .ch-quick .ch-preview { display: block; }
        .ch-closed { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .ch-empty { margin: auto; padding: 2rem 1.25rem; max-width: 26rem; text-align: center; color: var(--muted); }
        .ch-empty strong { display: block; margin-bottom: .25rem; color: var(--text); font-weight: 600; }
        @media (max-width: 60rem) {
            .ch-box { grid-template-columns: minmax(0, 1fr); }
            .ch-side { border-right: 0; }
            .ch-has-chat .ch-side, .ch-box:not(.ch-has-chat) .ch-main { display: none; }
            .ch-back { display: inline-flex; }
        }
    </style>

    <div class="ch" wire:poll.10s>
        @if (! $connection)
            <div class="ch-note">
                Nomor WhatsApp perusahaan belum terhubung, jadi pesan baru belum masuk ke sini.
                @if ($settingsUrl) <a href="{{ $settingsUrl }}">Hubungkan sekarang</a> @else Minta admin menghubungkannya di Pengaturan. @endif
            </div>
        @elseif ($connection->token_error)
            <div class="ch-note" role="alert">
                {{ $connection->token_error }} Pesan masuk tetap diterima, tetapi balasan belum bisa dikirim.
                @if ($settingsUrl) <a href="{{ $settingsUrl }}">Buka pengaturan</a> @endif
            </div>
        @elseif ($connection->isDemo())
            <div class="ch-note">Ini nomor contoh. Tidak ada pesan yang benar-benar terkirim ke pelanggan.</div>
        @endif

        <div @class(['ch-box', 'ch-has-chat' => $selected])>
            <aside class="ch-side" aria-label="Daftar chat">
                <div class="ch-filter">
                    <x-filament::input.wrapper>
                        <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Cari nama atau nomor" aria-label="Cari chat" />
                    </x-filament::input.wrapper>
                    <label class="ch-check"><x-filament::input.checkbox wire:model.live="waiting" /> Hanya yang menunggu balasan</label>
                </div>
                <div class="ch-list">
                    @forelse ($chats as $item)
                        <button type="button" class="ch-item" wire:key="chat-{{ $item->id }}" wire:click="open({{ $item->id }})" aria-current="{{ $selected?->id === $item->id ? 'true' : 'false' }}">
                            <span class="ch-row">
                                <span class="ch-name">{{ $item->name() }}</span>
                                @if ($item->last_message_at) <span class="ch-small">{{ $short($item->last_message_at) }}</span> @endif
                            </span>
                            <span class="ch-row">
                                <span class="ch-preview">{{ $item->preview ?? 'Belum ada pesan' }}</span>
                            </span>
                            <span class="ch-row">
                                <span class="ch-small ch-preview">{{ $item->contact?->owner?->name ?? 'Belum ada yang menangani' }}</span>
                                @if ($item->awaiting_since) <span class="ch-small ch-wait">Belum dibalas</span> @endif
                            </span>
                        </button>
                    @empty
                        <div class="ch-empty">
                            @if ($search !== '' || $waiting) Tidak ada chat yang cocok. @else <strong>Belum ada chat</strong> Pesan dari pelanggan akan muncul di sini. @endif
                        </div>
                    @endforelse
                </div>
            </aside>

            <section class="ch-main" aria-label="Isi chat">
                @if ($selected)
                    <header class="ch-head">
                        <div>
                            <h2>{{ $selected->name() }}</h2>
                            <div class="ch-small">
                                {{ $selected->phone() ?? 'Nomor disembunyikan pelanggan' }} ·
                                {{ $selected->contact?->owner?->name ?? 'Belum ada yang menangani' }}
                                @if ($contactUrl) · <a href="{{ $contactUrl }}">Buka kontak</a> @endif
                            </div>
                            @if ($optOut) <div class="ch-small">Tidak mau dikirimi broadcast. {{ $optOut->explanation() }}</div> @endif
                            @foreach ($tickets as ['ticket' => $ticket, 'url' => $url])
                                <div class="ch-small">
                                    Tiket <a href="{{ $url }}">{{ $ticket->code() }} {{ $ticket->subject }}</a> · {{ $ticket->status->getLabel() }}@if ($ticket->isOverdue()), <span class="ch-wait">terlambat</span>@endif
                                </div>
                            @endforeach
                        </div>
                        <div class="ch-actions">
                            <span class="ch-back"><x-filament::button color="gray" size="sm" wire:click="open(null)">Kembali</x-filament::button></span>
                            @foreach ([$this->claimAction, $this->assignAction, $this->doneAction, $this->dealAction, $this->ticketAction, $this->demoAction] as $action)
                                @if ($action->isVisible()) {{ $action->size('sm') }} @endif
                            @endforeach
                        </div>
                    </header>

                    <div
                        class="ch-thread"
                        wire:key="thread-{{ $selected->id }}"
                        tabindex="0"
                        x-data="{ stick: true, bottom() { this.$el.scrollTop = this.$el.scrollHeight } }"
                        x-init="bottom(); new MutationObserver(() => stick && bottom()).observe($el, { childList: true, subtree: true }); new ResizeObserver(() => stick && bottom()).observe($el)"
                        x-on:scroll="stick = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 80"
                        x-on:load.capture="stick && bottom()"
                        x-on:chat-sent.window="stick = true; bottom()"
                    >
                        @if ($hasOlder)
                            <div class="ch-day"><x-filament::link tag="button" wire:click="showOlder">Tampilkan pesan sebelumnya</x-filament::link></div>
                        @endif

                        @forelse ($days as $date => $messages)
                            <div class="ch-day" wire:key="day-{{ $date }}">{{ $day($date) }}</div>
                            @foreach ($messages as $message)
                                <div @class(['ch-msg', 'ch-mine' => ! $message->isIncoming()]) wire:key="message-{{ $message->id }}">
                                    @if ($message->media_path)
                                        @php($url = Filament::getCurrentPanel()->route('chat.media', ['tenant' => Filament::getTenant(), 'message' => $message->id]))
                                        @switch($message->inlineKind())
                                            @case('image') <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="Foto dari {{ $message->isIncoming() ? $selected->name() : ($message->user?->name ?? 'tim') }}" loading="lazy"></a> @break
                                            @case('video') <video src="{{ $url }}" controls preload="metadata"></video> @break
                                            @case('audio') <audio src="{{ $url }}" controls preload="metadata"></audio> @break
                                            @default <a href="{{ $url }}">Unduh {{ $message->media_name ?? 'berkas' }}</a>
                                        @endswitch
                                    @elseif ($message->media_id && ! $message->error)
                                        <div class="ch-small">Mengambil berkas dari WhatsApp…</div>
                                    @endif

                                    @if (filled($message->body))
                                        <div class="ch-text">{{ $message->body }}</div>
                                    @elseif ($message->type === 'unsupported')
                                        <div class="ch-small">Pelanggan mengirim jenis pesan yang tidak bisa ditampilkan. Minta dikirim ulang sebagai teks atau foto.</div>
                                    @endif

                                    @if ($message->error) <div class="ch-error">{{ $message->error }}</div> @endif

                                    <div class="ch-meta">
                                        @unless ($message->isIncoming()) {{ $message->broadcastRecipient ? "Broadcast {$message->broadcastRecipient->broadcast->name}" : ($message->user?->name ?? 'Mantan anggota') }} · @endunless
                                        {{ $local($message->sent_at)->format('H.i') }}
                                        @unless ($message->isIncoming()) · {{ $message->status->getLabel() }} @endunless
                                    </div>
                                </div>
                            @endforeach
                        @empty
                            <div class="ch-empty">Belum ada pesan. Mulai dengan mengirim template.</div>
                        @endforelse
                    </div>

                    <footer class="ch-write">
                        @if (! $connection)
                            <span class="ch-small">Hubungkan WhatsApp untuk membalas.</span>
                        @elseif ($selected->isWindowOpen())
                            <form
                                wire:submit="send"
                                wire:key="compose-{{ $selected->id }}"
                                x-data="{
                                    replies: null,
                                    quick: false,
                                    active: 0,
                                    async loadReplies() {
                                        this.replies ??= await this.$wire.quickReplies();
                                    },
                                    // Mengetik / di awal pesan membuka dan menyaring daftar balasan cepat.
                                    typed(text) {
                                        this.quick = text.startsWith('/');
                                        this.active = 0;
                                        this.quick && this.loadReplies();
                                    },
                                    get found() {
                                        const text = this.$wire.draft ?? '';
                                        const words = text.startsWith('/') ? text.slice(1).toLowerCase().split(/\s+/) : [];
                                        return (this.replies ?? []).filter((reply) => words.every((word) => (reply.title + ' ' + reply.body).toLowerCase().includes(word)));
                                    },
                                    toggleQuick() {
                                        this.quick = ! this.quick;
                                        this.active = 0;
                                        this.loadReplies();
                                        this.$refs.draft.focus();
                                    },
                                    move(event, step) {
                                        if (! this.quick || ! this.found.length) return;
                                        event.preventDefault();
                                        this.active = (this.active + step + this.found.length) % this.found.length;
                                        this.$nextTick(() => this.$refs.quick.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }));
                                    },
                                    pick(reply) {
                                        const box = this.$refs.draft;
                                        const isSearch = box.value.startsWith('/');
                                        const before = isSearch ? '' : box.value.slice(0, box.selectionStart);
                                        const after = isSearch ? '' : box.value.slice(box.selectionEnd);
                                        this.$wire.draft = before + reply.body + after;
                                        this.quick = false;
                                        this.$nextTick(() => { box.focus(); box.setSelectionRange(before.length + reply.body.length, before.length + reply.body.length) });
                                    },
                                    enter(event) {
                                        if (event.shiftKey || event.isComposing) return;
                                        // Kata kunci yang salah ketik tidak boleh ikut terkirim ke pelanggan.
                                        if (this.quick && this.replies?.length !== 0) {
                                            event.preventDefault();
                                            this.found.length && this.pick(this.found[this.active]);
                                        } else if (! matchMedia('(pointer: coarse)').matches) {
                                            event.preventDefault();
                                            this.uploading || this.$refs.draft.form.requestSubmit();
                                        }
                                    },
                                    uploading: 0,
                                    percent: 0,
                                    // Pratinjau dibuat di browser, karena pengelola unduhan seperti IDM mencegat berkas sementara dari server.
                                    previews: {},
                                    async add(list) {
                                        const files = [...list];
                                        this.uploading += files.length;
                                        for (const file of files) {
                                            await this.upload(await this.shrink(file));
                                            this.uploading--;
                                        }
                                        this.$refs.draft.focus();
                                    },
                                    upload(file) {
                                        this.percent = 0;
                                        if (file.size > {{ max(\App\Support\WhatsApp\Attachment::MAX_MEGABYTES) }} * 1024 * 1024) {
                                            return this.warn(file.name + ' terlalu besar. Paling besar {{ max(\App\Support\WhatsApp\Attachment::MAX_MEGABYTES) }} MB.');
                                        }
                                        return new Promise((done) => this.$wire.$upload('files', file, (name) => { if (['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) this.previews[name] = URL.createObjectURL(file); done() }, () => done(this.warn(file.name + ' gagal diunggah. Periksa koneksi, lalu coba lagi.')), (event) => this.percent = event.detail.progress));
                                    },
                                    warn(text) {
                                        new FilamentNotification().title('Berkas tidak bisa dipakai').body(text.replace(/[&<>]/g, ' ')).danger().send();
                                    },
                                    // Foto dari HP sekarang sering lebih dari 5 MB, batas dari WhatsApp.
                                    async shrink(file) {
                                        if (! ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size < {{ \App\Support\WhatsApp\Attachment::MAX_MEGABYTES['image'] }} * 1024 * 1024) return file;
                                        try {
                                            const image = await createImageBitmap(file);
                                            const scale = Math.min(1, 2560 / Math.max(image.width, image.height));
                                            const canvas = document.createElement('canvas');
                                            canvas.width = Math.round(image.width * scale);
                                            canvas.height = Math.round(image.height * scale);
                                            const context = canvas.getContext('2d');
                                            context.fillStyle = '#fff';
                                            context.fillRect(0, 0, canvas.width, canvas.height);
                                            context.drawImage(image, 0, 0, canvas.width, canvas.height);
                                            const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.85));
                                            return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
                                        } catch {
                                            return file;
                                        }
                                    },
                                }"
                                x-on:paste="if ($event.clipboardData.files.length) { $event.preventDefault(); add($event.clipboardData.files) }"
                            >
                                @if ($files)
                                    <ul class="ch-files" aria-label="Berkas yang akan dikirim">
                                        @foreach ($files as $file)
                                            <li wire:key="file-{{ $file->getFilename() }}">
                                                <template x-if="previews['{{ $file->getFilename() }}']"><img x-bind:src="previews['{{ $file->getFilename() }}']" alt=""></template>
                                                <span>{{ $file->getClientOriginalName() }}</span>
                                                <x-filament::icon-button type="button" icon="heroicon-m-x-mark" color="gray" size="sm" label="Batalkan {{ $file->getClientOriginalName() }}" wire:click="removeFile('{{ $file->getFilename() }}')" wire:target="send,removeFile" wire:loading.attr="disabled" />
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                <div class="ch-quick" x-ref="quick" x-show="quick" x-cloak wire:ignore>
                                    <div id="quick-replies" role="listbox" aria-label="Balasan cepat">
                                        <template x-for="(reply, index) in found" x-bind:key="reply.title">
                                            <div role="option" x-bind:id="'quick-' + index" x-bind:aria-selected="index === active" x-on:mousemove="active = index" x-on:mousedown.prevent x-on:click="pick(reply)">
                                                <strong x-text="reply.title"></strong>
                                                <span class="ch-small ch-preview" x-text="reply.body"></span>
                                            </div>
                                        </template>
                                    </div>
                                    <p class="ch-small" x-show="replies === null">Memuat…</p>
                                    <p class="ch-small" x-show="replies?.length && ! found.length">Tidak ada yang cocok. Tekan Esc kalau ini memang pesannya.</p>
                                    <p class="ch-small">
                                        <span x-show="replies?.length === 0">Belum ada balasan cepat. @unless ($quickRepliesUrl) Minta manajer atau admin membuatnya. @endunless</span>
                                        <span x-show="replies?.length">Lebih cepat: ketik / lalu kata kuncinya.</span>
                                        @if ($quickRepliesUrl) <a href="{{ $quickRepliesUrl }}">Atur balasan cepat</a> @endif
                                    </p>
                                </div>
                                <div class="ch-small" role="status" x-show="uploading" x-cloak x-text="`Mengunggah berkas… ${percent}%`" wire:ignore></div>
                                <div class="ch-compose">
                                <input type="file" multiple hidden x-ref="picker" accept="{{ '.'.implode(',.', \App\Support\WhatsApp\Attachment::EXTENSIONS) }}" x-on:change="add($el.files); $el.value = ''" wire:ignore>
                                <x-filament::icon-button type="button" class="ch-attach" icon="heroicon-o-paper-clip" color="gray" size="lg" label="Lampirkan foto atau dokumen" x-on:click="$refs.picker.click()" x-bind:disabled="uploading > 0" />
                                <x-filament::icon-button type="button" class="ch-attach" icon="heroicon-o-bolt" color="gray" size="lg" label="Balasan cepat" x-on:click="toggleQuick()" x-bind:aria-expanded="quick" />
                                <x-filament::input.wrapper :valid="! $errors->has('draft')">
                                    <textarea
                                        wire:model="draft"
                                        x-ref="draft"
                                        rows="1"
                                        maxlength="{{ \App\Support\WhatsApp\Messenger::MAX_LENGTH }}"
                                        placeholder="{{ $files ? 'Tambahkan keterangan' : 'Tulis balasan' }}"
                                        aria-label="{{ $files ? 'Keterangan berkas' : 'Tulis balasan' }}"
                                        aria-controls="quick-replies"
                                        x-bind:aria-activedescendant="quick && found.length ? 'quick-' + active : null"
                                        x-on:focus="loadReplies()"
                                        x-on:input="typed($el.value)"
                                        x-on:keydown.enter="enter($event)"
                                        x-on:keydown.down="move($event, 1)"
                                        x-on:keydown.up="move($event, -1)"
                                        x-on:keydown.escape="quick = false"
                                        wire:loading.attr="readonly"
                                        wire:target="send"
                                    ></textarea>
                                </x-filament::input.wrapper>
                                <x-filament::button type="submit" wire:target="send" x-bind:disabled="uploading > 0">Kirim</x-filament::button>
                                </div>
                            </form>
                            @error('draft') <div class="ch-error" role="alert">{{ $message }}</div> @enderror
                        @else
                            <div class="ch-closed">
                                <span class="ch-small">Pelanggan belum mengirim pesan dalam 24 jam terakhir. Aturan WhatsApp: hanya template yang bisa dikirim.</span>
                                {{ $this->templateAction->size('sm') }}
                            </div>
                        @endif
                    </footer>
                @else
                    <div class="ch-empty"><strong>Pilih chat</strong> Isi percakapannya akan tampil di sini.</div>
                @endif
            </section>
        </div>
    </div>
</x-filament-panels::page>
