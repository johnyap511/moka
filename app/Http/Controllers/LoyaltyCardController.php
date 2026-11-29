<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyCard;
use App\Support\Loyalty;
use Illuminate\Http\Request;

/**
 * The guest's loyalty card (Sam, 29 Nov 2026). No login and no app: the private link is
 * the key. The page shows a first name, the last four digits of the mobile and the stamps.
 * It shows no booking, no unit and no full number, and nothing can be claimed from it:
 * a free night is given only by staff, to a booking under the card's own mobile.
 */
class LoyaltyCardController extends Controller
{
    private function card(string $token): ?LoyaltyCard
    {
        return Loyalty::on() ? LoyaltyCard::where('token', $token)->first() : null;
    }

    public function show(Request $request, string $token)
    {
        $card = $this->card($token);
        if (!$card) {
            return response()->view('loyalty.gone', ['closed' => false], 404);
        }
        if ($card->status !== 'active') {
            return response()->view('loyalty.gone', ['closed' => true], 410);
        }

        // Count the guest's own visits, not a staff preview.
        $staff = auth()->check() && auth()->user()->hasRole('admin');
        if (!$staff) {
            $card->forceFill(['opens' => $card->opens + 1, 'opened_at' => $card->opened_at ?: now()])->save();
        }

        $reward = $card->reward;
        $need   = (int) Loyalty::cfg('need');

        return response()->view('loyalty.card', [
            'card'     => $card,
            'need'     => $need,
            'filled'   => Loyalty::filled($card),
            'reward'   => $reward,
            'whatsapp' => Loyalty::cfg('whatsapp'),
            'maxStay'  => (int) Loyalty::cfg('max_stay_nights'),
        ])->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** Lets the card be saved to the phone's home screen and open like an app. */
    public function manifest(string $token)
    {
        abort_unless($this->card($token), 404);

        return response()->json([
            'name' => 'MOKA Card', 'short_name' => 'MOKA Card', 'start_url' => '/card/' . $token, 'scope' => '/card/' . $token,
            'display' => 'standalone', 'background_color' => '#f4f5f3', 'theme_color' => '#0f766e',
            'icons' => [
                ['src' => '/images/layout/favicon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/images/layout/favicon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ])->header('Content-Type', 'application/manifest+json')->header('Cache-Control', 'no-store, private');
    }
}
