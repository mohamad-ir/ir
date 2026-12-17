<?php

namespace App\Http\Middleware;

use App\Models\ConsultationReviewer;
use App\Services\Consultations\ConsultationVault;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate and privacy headers of every Case Consultation Center page and file:
 * - off: the pages do not exist (404); "team": only the team and reviewers (testing before launch);
 * - unavailable while the encryption keys are locked;
 * - never cached, indexed, tracked or sent as a referrer.
 */
class ConsultationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $mode = Settings::get('consultations.mode', 'off');
        $user = $request->user();
        $isTeam = $user && ($user->isStaff() || ConsultationReviewer::where('user_id', $user->id)->exists());
        abort_if($mode === 'off' || ($mode === 'team' && ! $isTeam), 404);
        abort_unless(app(ConsultationVault::class)->isReady(), 503, 'The consultation service is temporarily unavailable. Please try again later.');

        view()->share('noTracking', true);
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
