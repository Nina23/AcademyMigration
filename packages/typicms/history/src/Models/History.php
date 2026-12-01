<?php

namespace TypiCMS\Modules\History\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Laracasts\Presenter\PresentableTrait;
use Throwable;
use TypiCMS\Modules\Core\Models\Base;
use TypiCMS\Modules\History\Presenters\ModulePresenter;
use TypiCMS\Modules\Users\Models\User;

class History extends Base
{
    use PresentableTrait;

    protected $table = 'history';

    protected $presenter = ModulePresenter::class;

    protected $guarded = [];

    protected $appends = ['href'];

    protected $casts = [
        'old' => 'object',
        'new' => 'object',
    ];

    public $order = 'id';

    public $direction = 'desc';

    public function historable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getHrefAttribute(): ?string
    {
        // The model class of a removed module (e.g. Advertismentboards) no longer exists: the row
        // is listed like that of a deleted item, without loading the relation.
        if (!$this->historableClassExists()) {
            $this->setRelation('historable', null);

            return null;
        }

        if ($this->historable) {
            return $this->historable->editUrl();
        }

        return null;
    }

    private function historableClassExists(): bool
    {
        $class = Relation::getMorphedModel((string) $this->historable_type) ?? (string) $this->historable_type;

        try {
            return $class !== '' && class_exists($class);
        } catch (Throwable $e) {
            // A stale Composer class map still lists the class, but its file is gone.
            return false;
        }
    }
}
