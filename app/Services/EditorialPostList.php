<?php

namespace App\Services;

use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;

final class EditorialPostList
{
    public static function query(?string $status, ?string $locale, ?string $search): Builder
    {
        return BlogPost::query()
            ->with([
                'author:id,name',
                'publisher:id,name',
                'blogCategory:id,name,slug',
                'translationVariants:id,translation_group,title,slug,content_locale,status,published_at',
            ])
            ->withCount('revisions')
            ->when(filled($status) && $status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($locale, fn ($query) => $query->where('content_locale', $locale))
            ->when(filled($search), fn ($query) => $query->where(fn ($nested) => $nested
                ->where('title', 'like', "%{$search}%")
                ->orWhere('excerpt', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%")
                ->orWhereHas('blogCategory', fn ($category) => $category->where('name', 'like', "%{$search}%"))))
            ->latest('updated_at')
            ->latest('id');
    }
}
