<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A test inbox. Apps send email to it with its API key instead of to real people.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $token_hash
 * @property string $token
 * @property int $retention_days
 * @property int $max_messages
 * @property Carbon|null $last_message_at
 */
#[Fillable(['name', 'retention_days'])]
#[Hidden(['token', 'token_hash'])]
class Inbox extends Model
{
    use HasFactory;

    public const RETENTION_CHOICES = [1, 3, 7, 14, 30];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'last_message_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** Make a new API key: "il_" + 40 random characters. The hash is what requests are matched against. */
    public function rotateToken(): string
    {
        $token = 'il_'.Str::random(40);
        $this->token = $token;
        $this->token_hash = hash('sha256', $token);

        return $token;
    }

    public static function findByToken(?string $token): ?self
    {
        if (! $token || ! str_starts_with($token, 'il_')) {
            return null;
        }

        return static::where('token_hash', hash('sha256', $token))->first();
    }

    /** Keep the inbox under its size limit by dropping the oldest emails. */
    public function trim(): void
    {
        $keep = $this->messages()->latest('id')->limit($this->max_messages)->pluck('id');
        if ($keep->count() < $this->max_messages) {
            return;
        }
        $this->messages()->whereNotIn('id', $keep)->get()->each->delete();
    }
}
