<?php

namespace App\Support;

use App\Models\Consultation;
use Illuminate\Support\Collection;

/** Data for the OCT image viewer and the document chips of a case page. */
class ConsultationViewer
{
    /** @return array{viewerImages: array, imageIndex: array<int, int>, filesByMessage: Collection} */
    public static function data(Consultation $case, Collection $documents): array
    {
        $images = $documents->filter->isImage()->values();

        return [
            'viewerImages' => $images->map(fn ($f) => [
                'src' => $f->preview_path ? route('account.consultations.files.preview', [$case, $f]) : route('account.consultations.files.show', [$case, $f]),
                'srcset' => '',
                'full' => route('account.consultations.files.show', [$case, $f]),
                'label' => collect([$f->modality?->abbreviation ?: $f->modality?->name, $f->eye])->filter()->implode(' · '),
                'alt' => 'Case image',
                'caption' => collect([$f->displayName(), $f->taken_on?->format('j M Y')])->filter()->implode(' — '),
            ])->all(),
            'imageIndex' => $images->pluck('id')->flip()->all(),
            'filesByMessage' => $documents->groupBy('consultation_message_id'),
        ];
    }
}
