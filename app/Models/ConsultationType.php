<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A kind of service members can request. Its "kind" decides the legal nature of the answer and
 * the default rules; name, guidance, response time and retention are managed by administrators.
 */
class ConsultationType extends Model
{
    public const KINDS = [
        'educational' => 'Educational case review',
        'second_opinion' => 'Second opinion',
        'clinical' => 'Clinical consultation',
    ];

    /** What each kind is and is not — shown to members and printed under every answer. */
    public const KIND_NOTES = [
        'educational' => 'An educational discussion of a de-identified case. It does not create a doctor–patient relationship and must not be used on its own for diagnosis or treatment decisions.',
        'second_opinion' => 'An independent expert opinion on a diagnosis or plan already made by the treating doctor. It does not replace the treating doctor, who remains responsible for care.',
        'clinical' => 'A medical consultation by a qualified clinician. Only enable this service after confirming the legal requirements where it is provided.',
    ];

    protected $fillable = ['name', 'slug', 'kind', 'description', 'guidance', 'response_hours', 'retention_months', 'deletion_policy', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'response_hours' => 'integer', 'retention_months' => 'integer', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (ConsultationType $type) {
            if (! $type->slug) {
                $base = Str::slug($type->name) ?: 'service';
                $slug = $base;
                for ($i = 2; static::where('slug', $slug)->whereKeyNot($type->id)->exists(); $i++) {
                    $slug = "{$base}-{$i}";
                }
                $type->slug = $slug;
            }
            if (! array_key_exists($type->kind, self::KINDS)) {
                $type->kind = 'educational';
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function kindNote(): string
    {
        return self::KIND_NOTES[$this->kind] ?? '';
    }

    /** Creates the three standard services once (the clinical one switched off). */
    public static function ensureDefaults(): void
    {
        if (static::query()->exists()) {
            return;
        }
        static::create(['name' => 'Educational case review', 'slug' => 'educational-review', 'kind' => 'educational', 'response_hours' => 120, 'sort_order' => 1,
            'description' => 'Discuss an interesting or difficult de-identified case with an experienced reviewer.',
            'guidance' => 'Remove names, dates of birth, hospital numbers and faces from every image before uploading.']);
        static::create(['name' => 'Second opinion', 'slug' => 'second-opinion', 'kind' => 'second_opinion', 'response_hours' => 72, 'sort_order' => 2, 'deletion_policy' => 'retain',
            'description' => 'An independent opinion on a diagnosis or treatment plan from the treating team.',
            'guidance' => 'Describe the current diagnosis and plan, and the specific question you would like answered.']);
        static::create(['name' => 'Clinical consultation', 'slug' => 'clinical-consultation', 'kind' => 'clinical', 'response_hours' => 48, 'sort_order' => 3, 'deletion_policy' => 'retain', 'is_active' => false,
            'description' => 'A medical consultation. Switched off until the legal requirements have been confirmed.']);
    }
}
