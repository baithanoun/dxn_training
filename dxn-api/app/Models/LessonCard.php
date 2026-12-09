<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['level_id', 'title', 'body', 'tip', 'media_url', 'order_index'])]
class LessonCard extends Model
{
    public function media(): HasMany
    {
        return $this->hasMany(CardMedia::class, 'card_id')->orderBy('order_index')->orderBy('id');
    }
}
