<?php

namespace App\Support;

use App\Models\Consultation;
use App\Models\User;
use App\Services\Consultations\ConsultationVault;
use App\Services\Consultations\ConsultationWorkflow;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Which consultation links the account menu shows, with counts of cases that have news. */
class ConsultationMenu
{
    /** @return array{consultations: bool, review: bool, unread: int, reviewUnread: int} */
    public static function for(?User $user): array
    {
        $none = ['consultations' => false, 'review' => false, 'unread' => 0, 'reviewUnread' => 0];
        try {
            $mode = Settings::get('consultations.mode', 'off');
            if (! $user || $mode === 'off' || ! Schema::hasTable('consultations') || ! app(ConsultationVault::class)->isReady()) {
                return $none;
            }
            $reviewer = app(ConsultationWorkflow::class)->reviewerFor($user);
            if ($mode === 'team' && ! $user->isStaff() && ! $reviewer) {
                return $none;
            }
            $unread = fn ($query) => $query->whereNotNull('last_activity_at')
                ->whereNotExists(fn ($q) => $q->from('consultation_reads')->whereColumn('consultation_reads.consultation_id', 'consultations.id')
                    ->where('consultation_reads.user_id', $user->id)->whereColumn('consultation_reads.read_at', '>=', 'consultations.last_activity_at'))
                ->count();

            return [
                'consultations' => true,
                'review' => (bool) $reviewer,
                'unread' => $unread(Consultation::where('user_id', $user->id)->where('status', '!=', 'draft')),
                'reviewUnread' => $reviewer ? $unread(Consultation::where('assigned_to', $user->id)->whereIn('status', Consultation::OPEN)) : 0,
            ];
        } catch (Throwable) {
            return $none;
        }
    }
}
