<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class BlogCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class, 'blog_category_id');
    }

    /** A stored name is authoritative only on older posts without a category ID. */
    public function assignedPosts(): Builder
    {
        return BlogPost::query()->where(fn ($query) => $query
            ->where('blog_category_id', $this->id)
            ->orWhere(fn ($legacy) => $legacy->whereNull('blog_category_id')->where('category', $this->name)));
    }

    public function updateWithPosts(array $attributes): void
    {
        $this->getConnection()->transaction(function () use ($attributes) {
            if ($attributes['name'] !== $this->name) {
                $this->assignedPosts()->update(['category' => $attributes['name']]);
            }
            $this->update($attributes);
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: Str::random(8);
        $slug = $base;
        $counter = 2;

        while (self::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
