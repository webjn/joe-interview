<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'category_id', 'title', 'description', 'price'])]
class Ad extends Model
{
    use HasFactory;

    public const DETAIL_RELATIONS = ['category', 'fieldValues.categoryField'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function fieldValues(): HasMany
    {
        return $this->hasMany(AdFieldValue::class);
    }

    #[Scope]
    protected function withDetails(Builder $query): void
    {
        $query->with(self::DETAIL_RELATIONS);
    }

    public function loadDetails(): static
    {
        return $this->load(self::DETAIL_RELATIONS);
    }
}
