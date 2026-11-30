<?php

namespace TypiCMS\Modules\Biographies\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laracasts\Presenter\PresentableTrait;
use Spatie\Translatable\HasTranslations;
use TypiCMS\Modules\Core\Models\Base;
use TypiCMS\Modules\Files\Models\File;
use TypiCMS\Modules\Files\Traits\HasFiles;
use TypiCMS\Modules\History\Traits\Historable;
use TypiCMS\Modules\Biographies\Presenters\ModulePresenter;
use TypiCMS\Modules\Departments\Models\Department;
use Illuminate\Support\Arr;
use TypiCMS\Modules\Core\Facades\TypiCMS;
use TypiCMS\Modules\Pages\Models\Page;

class Biography extends Base
{
    use HasFiles;
    use HasTranslations;
    use Historable;
    use PresentableTrait;

    protected $presenter = ModulePresenter::class;

    protected $guarded = [];

    public $translatable = [
        'title',
        'slug',
        'status',
        'summary',
        'name',
        'section',
        'awards',
        'publications',
        'chef_departments',
        'directory_departments'
    ];

    public function getThumbAttribute(): string
    {
        return $this->present()->image(null, 54);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }


    public function isDirectoryDepartments($locale = null): bool
    {

        $locale = $locale ?: app()->getLocale();
        return (bool) $this->translate('directory_departments', $locale);
    
    }

    public function isChefDepartments($locale = null): bool
    {
        
        $locale = $locale ?: app()->getLocale();
        return (bool) $this->translate('chef_departments', $locale);
    }

    /**
     * The biography's URL in $locale: its page (with the locale prefix and the parent pages)
     * plus its slug. Without a published version in $locale: that page, i.e. the list.
     *
     * Four pages are linked to this module, so the route name ($locale::biography) only
     * points to the last one registered; the page is the one whose slug is the category's.
     */
    public function uri($locale = null): string
    {
        $locale = $locale ?: config('app.locale');
        $page = $this->page($locale);
        if (!$page || !$page->isPublished($locale)) {
            return '/';
        }

        $slug = $this->translate('slug', $locale);
        if ($slug && $this->isPublished($locale)) {
            return url($page->uri($locale).'/'.$slug);
        }

        return url($page->uri($locale));
    }

    /**
     * The biographies page of this biography's category in $locale.
     */
    private function page(string $locale): ?Page
    {
        $categorySlug = $this->department?->category?->translate('slug', $locale);
        if (!$categorySlug) {
            return null;
        }

        return Arr::first(
            TypiCMS::getPagesLinkedToModule('biographies'),
            fn (Page $page) => $page->translate('slug', $locale) === $categorySlug
        );
    }
}
