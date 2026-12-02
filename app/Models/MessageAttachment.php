<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $message_id
 * @property string $filename
 * @property string $content_type
 * @property string|null $content_id
 * @property bool $inline
 * @property int $size
 * @property string $path
 */
class MessageAttachment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inline' => 'boolean'];
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
