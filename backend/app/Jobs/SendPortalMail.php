<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Models\User;
use App\Services\ProjectAccess;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendPortalMail implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public array $backoff = [60, 300, 900];

    public function __construct(
        public int $recipient,
        public string $event,
        public ?int $ticketId = null,
        public ?string $actionPath = null,
    ) {
        $this->onQueue('emails');
    }

    public function handle(): void
    {
        $user = User::find($this->recipient);
        if (! $user || ($this->event !== 'invited' && ! $user->is_active)
            || ($this->event === 'invited' && $user->is_active)) {
            return;
        }

        $ticket = $this->ticketId ? Ticket::find($this->ticketId) : null;
        if ($this->ticketId && (! $ticket || ! ProjectAccess::canView($user, $ticket->project_id))) {
            return;
        }
        if ($this->event === 'internal_note' && ! $user->isInternal()) {
            return;
        }

        $locale = $user->preferred_locale;
        $title = trans('portal.events.'.$this->event, [], $locale);
        $subject = $ticket ? $title.' · '.$ticket->ticket_number : $title;
        $link = url($ticket ? '/tickets/'.$ticket->id : $this->actionPath);
        $body = trans('portal.mail.greeting', ['name' => $user->name], $locale)."\n\n".$title."\n".
            trans('portal.mail.open', [], $locale)."\n".$link;

        Mail::raw($body, fn ($message) => $message->to($user->email)->subject($subject));
    }
}
