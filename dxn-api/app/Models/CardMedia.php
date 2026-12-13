<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['card_id', 'type', 'url', 'order_index'])]
class CardMedia extends Model
{
    public const TYPE_IMAGE = 'image';

    public const TYPE_VIDEO = 'video';

    public const TYPE_AUDIO = 'audio';

    public const TYPE_PDF = 'pdf';

    public const TYPE_WORD = 'word';

    public const TYPE_YOUTUBE = 'youtube';

    public function card(): BelongsTo
    {
        return $this->belongsTo(LessonCard::class, 'card_id');
    }
}
