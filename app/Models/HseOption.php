<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** An entry of an admin-managed dropdown list (departments, event classes, causes). */
class HseOption extends Model
{
    public const GROUPS = ['location', 'department', 'event_class', 'direct_cause', 'underlying_cause', 'root_cause'];

    protected $fillable = ['group', 'key', 'label_en', 'label_ar', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    private static ?Collection $cache = null;

    protected static function booted(): void
    {
        // Any change to the lists invalidates the in-memory copy.
        static::saved(fn () => static::$cache = null);
        static::deleted(fn () => static::$cache = null);
    }

    /** All options (active and inactive), loaded once and reused until an option changes. */
    public static function allCached(): Collection
    {
        return static::$cache ??= static::query()->orderBy('group')->orderBy('sort_order')->orderBy('id')->get();
    }

    /** group => [active keys in display order] — what the forms offer. */
    public static function activeKeys(): array
    {
        $keys = array_fill_keys(self::GROUPS, []);
        foreach (static::allCached()->where('is_active', true) as $option) {
            $keys[$option->group][] = $option->key;
        }

        return $keys;
    }

    /** Every key of a group, including inactive ones (old reports may still use them). */
    public static function keysFor(string $group): array
    {
        return static::allCached()->where('group', $group)->pluck('key')->all();
    }

    /** group => key => label in the current locale (includes inactive options for display). */
    public static function labels(?string $locale = null): array
    {
        $column = ($locale ?? app()->getLocale()) === 'ar' ? 'label_ar' : 'label_en';
        $labels = array_fill_keys(self::GROUPS, []);
        foreach (static::allCached() as $option) {
            $labels[$option->group][$option->key] = $option->{$column};
        }

        return $labels;
    }

    public function label(): string
    {
        return app()->getLocale() === 'ar' ? $this->label_ar : $this->label_en;
    }
}
