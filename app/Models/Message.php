<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * One captured email.
 *
 * @property int $id
 * @property int $inbox_id
 * @property string $source
 * @property string|null $from_email
 * @property string|null $from_name
 * @property array<int, array{email: string, name: string|null}> $to
 * @property array<int, array{email: string, name: string|null}>|null $cc
 * @property array<int, array{email: string, name: string|null}>|null $bcc
 * @property string $subject
 * @property string|null $html
 * @property string|null $text
 * @property array<string, string> $headers
 * @property string $raw
 * @property int $size
 * @property float|null $spam_score
 * @property array<string, mixed>|null $report
 * @property Carbon|null $checked_at
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 */
class Message extends Model
{
    use HasFactory, Prunable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'bcc' => 'array',
            'headers' => 'array',
            'report' => 'array',
            'spam_score' => 'float',
            'checked_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Attachment files go with the email.
        static::deleting(function (Message $message) {
            Storage::disk('local')->deleteDirectory("attachments/{$message->id}");
        });
    }

    /** @return BelongsTo<Inbox, $this> */
    public function inbox(): BelongsTo
    {
        return $this->belongsTo(Inbox::class);
    }

    /** @return HasMany<MessageAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class);
    }

    /** Emails older than their inbox's retention period are deleted by `php artisan model:prune`. */
    public function prunable(): Builder
    {
        $older = $this->getConnection()->getDriverName() === 'sqlite'
            ? "messages.created_at < datetime('now', '-' || inboxes.retention_days || ' days')"
            : 'messages.created_at < (NOW() - INTERVAL inboxes.retention_days DAY)';

        return static::query()->whereIn('id', fn ($q) => $q->select('messages.id')->from('messages')
            ->join('inboxes', 'inboxes.id', '=', 'messages.inbox_id')
            ->whereRaw($older));
    }

    /** The light version used in the message list. */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'from' => $this->from_name ?: $this->from_email,
            'from_email' => $this->from_email,
            'to' => collect($this->to)->pluck('email')->implode(', '),
            'preview' => mb_substr(trim(preg_replace('/\s+/', ' ', $this->text ?? strip_tags($this->html ?? ''))), 0, 120),
            'spam_score' => $this->spam_score,
            'checked' => $this->checked_at !== null,
            'unread' => $this->read_at === null,
            'has_attachments' => ($this->attachments_count ?? 0) > 0,
            'source' => $this->source,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
