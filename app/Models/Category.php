<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Translatable\HasTranslations;

class Category extends Model
{
    use HasFactory, HasTranslations,SoftDeletes;

    protected $translatable = ['name'];

    protected $primaryKey = 'category_id';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'image_url',
        'parent_category_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'description' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Category $category) {
            if (blank($category->slug)) {
                $category->slug = static::uniqueSlug($category->slugSourceName());
            }
        });
    }

    public static function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = 'danh-muc';
        }

        $slug = $base;
        $suffix = 2;

        while (
            static::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($query) => $query->where('category_id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    public function slugSourceName(): string
    {
        return (string) (
            $this->getTranslation('name', 'vi')
            ?: $this->getTranslation('name', 'en')
            ?: 'danh-muc'
        );
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) (
            $this->getTranslation('name', $locale)
            ?: $this->getTranslation('name', 'vi')
            ?: $this->getTranslation('name', 'en')
            ?: ''
        );
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $description = $this->description;

        if (is_string($description)) {
            return $description !== '' ? $description : null;
        }

        if (! is_array($description)) {
            return null;
        }

        $value = $description[$locale] ?? $description['vi'] ?? $description['en'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_category_id', 'category_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_category_id', 'category_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id', 'category_id');
    }

    /**
     * Get the translations for this category.
     */
    // public function translations(): HasMany
    // {
    //     return $this->hasMany(CategoryTranslation::class, 'category_id', 'category_id');
    // }

    /**
     * Get the category name as a localized object.
     */
    // protected function name(): Attribute
    // {
    //     return Attribute::make(
    //         get: function () {
    //             if ($this->relationLoaded('translations')) {
    //                 return $this->translations->keyBy('language_code')->mapWithKeys(function ($translation) {
    //                     return [$translation->language_code => $translation->name];
    //                 })->toArray();
    //             }

    //             // Fallback if translations not loaded
    //             return [];
    //         }
    //     );
    // }

    // /**
    //  * Get the category description as a localized object.
    //  */
    // protected function description(): Attribute
    // {
    //     return Attribute::make(
    //         get: function () {
    //             if ($this->relationLoaded('translations')) {
    //                 return $this->translations->keyBy('language_code')->mapWithKeys(function ($translation) {
    //                     return [$translation->language_code => $translation->description];
    //                 })->toArray();
    //             }

    //             // Fallback if translations not loaded
    //             return [];
    //         }
    //     );
    // }
}
