<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class TicketEvidence
{
    private array $written = [];

    public static function rules(): array
    {
        $limits = PortalOptions::uploads();

        return [
            'files' => ['sometimes', 'array', 'max:'.$limits['max_files']],
            'files.*' => ['required', 'file', 'max:'.$limits['max_kb'], function ($attribute, $file, $fail) {
                $extension = strtolower($file->getClientOriginalExtension());
                if (! in_array($file->getMimeType(), PortalOptions::UPLOAD_TYPES[$extension] ?? [], true)) {
                    $fail(__('portal.upload_type'));
                }
            }],
        ];
    }

    public static function disk()
    {
        return Storage::build(['driver' => 'local', 'root' => config('portal.uploads_root'), 'throw' => true]);
    }

    public function transaction(callable $action): mixed
    {
        try {
            return DB::transaction($action);
        } catch (\Throwable $error) {
            if ($this->written) {
                self::disk()->delete($this->written);
            }
            throw $error;
        }
    }

    public function save(Ticket $ticket, User $user, array $files, string $visibility, ?int $comment = null): void
    {
        foreach ($files as $file) {
            $this->store($ticket, $user, $file, $visibility, $comment);
        }
    }

    private function store(Ticket $ticket, User $user, UploadedFile $file, string $visibility, ?int $comment): void
    {
        $name = (string) Str::uuid();
        $directory = 'tickets/'.$ticket->id;
        $this->written[] = $directory.'/'.$name;
        $original = preg_replace('/[^\pL\pN ._()-]/u', '_', $file->getClientOriginalName());
        $path = self::disk()->putFileAs($directory, $file, $name);
        if (! $path) {
            throw new RuntimeException('Unable to save attachment.');
        }

        DB::table('ticket_attachments')->insert([
            'ticket_id' => $ticket->id, 'comment_id' => $comment, 'uploader_id' => $user->id,
            'visibility' => $visibility, 'original_name' => Str::limit($original ?: 'attachment', 180, ''),
            'path' => $path, 'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'created_at' => now(),
        ]);
    }
}
