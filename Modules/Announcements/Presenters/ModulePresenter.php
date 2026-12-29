<?php

namespace TypiCMS\Modules\Announcements\Presenters;

use Illuminate\Support\Facades\Storage;
use TypiCMS\Modules\Core\Presenters\Presenter;
Use Illuminate\Support\Carbon;

class ModulePresenter extends Presenter
{
    /**
     * The photo from storage (S3 in production), as in News; without a photo
     * the core's "image not found" fallback, unchanged.
     */
    public function image($width = null, $height = null, array $options = [])
    {
        if (is_object($this->entity->image)) {
            return Storage::url($this->entity->image->path);
        }

        return parent::image($width, $height, $options);
    }

    public function dateLocalized($column = 'date')
    {
        return $this->entity->{$column}->format('d.m.Y');
    }
}
