<?php

namespace VentureDrake\LaravelCrm\Livewire\TeamChat;

use Livewire\Component;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;
use VentureDrake\LaravelCrm\Models\TeamThread;
use VentureDrake\LaravelCrm\Services\TeamChatService;

/** Chat antar pengguna di web: daftar percakapan + isi percakapan (dua panel; satu panel di layar kecil). */
class TeamChatIndex extends Component
{
    use Toast;
    use WithFileUploads;

    public $upload = null;

    public ?string $threadId = null;

    public string $body = '';

    public int $limit = 80;

    public string $search = '';

    // --- percakapan baru ---
    public bool $showNew = false;

    public string $newMode = 'direct'; // direct | group

    public string $userSearch = '';

    public string $groupName = '';

    public array $selected = [];

    public function mount(): void
    {
        if ($t = request()->query('thread')) {
            $this->select((string) $t);
        }
    }

    public function select(?string $id): void
    {
        $this->threadId = $id;
        $this->body = '';
        $this->limit = 80;

        if ($id) {
            $this->markRead();
        }
    }

    protected function thread(): ?TeamThread
    {
        return $this->threadId ? TeamThread::where('external_id', $this->threadId)->first() : null;
    }

    protected function markRead(): void
    {
        if ($t = $this->thread()) {
            try {
                app(TeamChatService::class)->markRead($t, (int) auth()->id());
            } catch (\Throwable $e) {
                $this->threadId = null;
            }
        }
    }

    public function loadOlder(): void
    {
        $this->limit += 80;
    }

    public function addMembers(): void
    {
        if (($t = $this->thread()) && $this->selected) {
            app(TeamChatService::class)->addMembers($t, (int) auth()->id(), array_map('intval', $this->selected));
        }

        $this->showNew = false;
    }

    public function send(): void
    {
        $t = $this->thread();

        if (! $t || trim($this->body) === '') {
            return;
        }

        try {
            app(TeamChatService::class)->send($t, (int) auth()->id(), $this->body);
            $this->body = '';
        } catch (\DomainException $e) {
            $this->warning($e->getMessage());
        }

        $this->dispatch('team-chat-scroll');
    }

    /** Berkas dipilih -> langsung dikirim (teks yang sedang diketik jadi keterangan). */
    public function updatedUpload(): void
    {
        $t = $this->thread();

        if (! $t || ! $this->upload) {
            return;
        }

        try {
            $this->validate(['upload' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,mp3,m4a,wav,mp4']], [
                'upload.max' => 'Ukuran berkas maksimal 10 MB.',
                'upload.mimes' => 'Jenis berkas tidak diizinkan.',
            ]);

            app(TeamChatService::class)->sendAttachment($t, (int) auth()->id(), $this->upload, $this->body ?: null);
            $this->body = '';
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->warning(collect($e->errors())->flatten()->first());
        } catch (\Throwable $e) {
            $this->warning('Gagal mengirim berkas.');
        }

        $this->upload = null;
        $this->dispatch('team-chat-scroll');
    }

    // ------------------------------------------------------------ percakapan baru

    public function openNew(string $mode = 'direct'): void
    {
        $this->newMode = $mode;
        $this->userSearch = '';
        $this->groupName = '';
        $this->selected = [];
        $this->resetValidation();
        $this->showNew = true;
    }

    public function startDirect(int $userId): void
    {
        try {
            $thread = app(TeamChatService::class)->directThread((int) auth()->id(), $userId);
        } catch (\DomainException $e) {
            $this->warning($e->getMessage());

            return;
        }

        $this->showNew = false;
        $this->select($thread->external_id);
    }

    public function createGroup(): void
    {
        $this->validate(['groupName' => ['required', 'string', 'max:80']]);

        try {
            $thread = app(TeamChatService::class)->createGroup((int) auth()->id(), $this->groupName, array_map('intval', $this->selected));
        } catch (\DomainException $e) {
            $this->addError('selected', $e->getMessage());

            return;
        }

        $this->showNew = false;
        $this->select($thread->external_id);
    }

    public function leave(): void
    {
        if ($t = $this->thread()) {
            try {
                app(TeamChatService::class)->leave($t, (int) auth()->id());
            } catch (\Throwable $e) {
                $this->warning('Tidak bisa keluar dari percakapan ini.');

                return;
            }

            $this->threadId = null;
            $this->success('Kamu keluar dari grup.');
        }
    }

    public function render()
    {
        $service = app(TeamChatService::class);
        $me = (int) auth()->id();

        $threads = collect($service->threadsFor($me, $this->search ?: null));
        $current = $threads->firstWhere('id', $this->threadId);

        // percakapan yang dipilih tidak ada lagi / bukan anggota
        if ($this->threadId && ! $current) {
            $this->threadId = null;
        }

        $messages = [];

        if ($current) {
            $thread = $this->thread();
            $messages = $service->messages($thread, $me, null, null, $this->limit);
            $this->markRead();
        }

        return view('laravel-crm::livewire.team-chat.team-chat-index', [
            'threads' => $threads,
            'current' => $current,
            'messages' => $messages,
            'people' => $this->showNew
                ? $service->directory($me)->filter(fn ($u) => $this->userSearch === '' || str_contains(mb_strtolower($u->name), mb_strtolower($this->userSearch)))->values()
                : collect(),
            'meId' => $me,
        ]);
    }
}
