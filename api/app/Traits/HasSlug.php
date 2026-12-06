<?php

namespace App\Traits;

use Illuminate\Support\Str;

trait HasSlug
{
    /**
     * Boot the trait.
     */
    protected static function bootHasSlug()
    {
        static::creating(function ($model) {
            if (empty($model->slug)) {
                $source = $model->name_en ?? $model->title_en ?? $model->name;
                if ($source) {
                    $model->slug = static::generateUniqueSlug($source);
                }
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('name_en') || $model->isDirty('title_en') || $model->isDirty('name')) {
                $source = $model->name_en ?? $model->title_en ?? $model->name;
                if ($source) {
                    $model->slug = static::generateUniqueSlug($source, $model->id);
                }
            }
        });
    }

    /**
     * Generate a unique slug.
     */
    protected static function generateUniqueSlug(string $source, $id = null): string
    {
        $slug = Str::slug($source);
        $originalSlug = $slug;
        $count = 1;

        while (static::where('slug', $slug)->where('id', '!=', $id)->exists()) {
            $slug = "{$originalSlug}-{$count}";
            $count++;
        }

        return $slug;
    }
}
