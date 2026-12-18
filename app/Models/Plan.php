<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Plan extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'name',
        'participant_count',
        'description',
        'start_date',
        'end_date',
        'cover_image',
        'is_public',
        'slug',
        'memo',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_public' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($plan) {
            if (empty($plan->slug)) {
                $plan->slug = Str::slug($plan->title) . '-' . Str::random(8);
            }
        });
    }

    public function days(): HasMany
    {
        return $this->hasMany(Day::class)->orderBy('day_number');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('order');
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable')->orderBy('order');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PlanAttachment::class)->orderBy('order');
    }

    public function belongings(): HasMany
    {
        return $this->hasMany(Belonging::class)->orderBy('order');
    }

    public function roomAssignments(): HasMany
    {
        return $this->hasMany(RoomAssignment::class);
    }

    public function busAssignments(): HasMany
    {
        return $this->hasMany(BusAssignment::class);
    }

    public function folders(): BelongsToMany
    {
        return $this->belongsToMany(Folder::class, 'folder_plan')
            ->withTimestamps();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if a user can view this plan
     */
    public function canView(?User $user): bool
    {
        // Not authenticated users can only view public plans
        if (!$user) {
            return $this->is_public;
        }

        // Owner can always view their own plan
        if ((int)$this->user_id === (int)$user->id) {
            return true;
        }

        // Admins can view all plans
        if ($user->isAdmin()) {
            return true;
        }

        // Public plans can be viewed by anyone
        if ($this->is_public) {
            return true;
        }

        // Regular users can view plans from same team
        if ($user->isRegularUser()) {
            // Load the plan owner if not already loaded
            if (!$this->relationLoaded('user')) {
                $this->load('user');
            }
            
            if ($this->user && $user->isSameTeam($this->user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a user can edit this plan
     */
    public function canEdit(?User $user): bool
    {
        // Not authenticated users cannot edit
        if (!$user) {
            return false;
        }

        // Owner can always edit their own plan
        if ((int)$this->user_id === (int)$user->id) {
            return true;
        }

        // Admins can edit all plans
        if ($user->isAdmin()) {
            return true;
        }

        // Other users (including same team members) cannot edit
        return false;
    }

    /**
     * Check if a user can delete this plan
     *
     * 一般ユーザーは「自身が作成したプラン」のみ削除できる。
     * 管理者はすべてのプランを削除できる。
     */
    public function canDelete(?User $user): bool
    {
        // Not authenticated users cannot delete
        if (!$user) {
            return false;
        }

        // Owner can always delete their own plan
        if ((int)$this->user_id === (int)$user->id) {
            return true;
        }

        // Admins can delete all plans
        if ($user->isAdmin()) {
            return true;
        }

        // Other users (including same team members) cannot delete
        return false;
    }
}
