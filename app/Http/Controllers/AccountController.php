<?php

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A player's own account: download their data, or delete it for good. */
class AccountController extends Controller
{
    public function export(Request $request): Response
    {
        $user = $request->user();
        $games = Game::where('user_id', $user->id)->with('empires.cities')->get()->map(fn (Game $g) => [
            'name' => $g->name,
            'status' => $g->status,
            'turn' => $g->turn,
            'max_turns' => $g->max_turns,
            'difficulty' => $g->difficulty,
            'map' => "{$g->width}x{$g->height}",
            'started' => $g->created_at?->toIso8601String(),
            'last_played' => $g->updated_at?->toIso8601String(),
            'empires' => $g->empires->map(fn ($e) => [
                'name' => $e->name,
                'you' => ! $e->is_ai,
                'score' => $e->score,
                'eliminated' => (bool) $e->eliminated,
                'cities' => $e->cities->map(fn ($c) => ['name' => $c->name, 'population' => $c->population])->values(),
            ])->values(),
        ]);

        $data = [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'nickname' => $user->name,
                'email' => $user->isGuest() ? null : $user->email,
                'guest' => $user->isGuest(),
                'signed_in_with' => array_values(array_filter([$user->google_id ? 'google' : null, $user->nikniq_id ? 'nikniq' : null, $user->password ? 'password' : null])),
                'created' => $user->created_at?->toIso8601String(),
                'achievements' => $user->achievements ?? [],
            ],
            'games' => $games,
        ];

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="miniciv-data-'.now()->format('Y-m-d').'.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->is_admin) {
            return back()->withErrors(['delete' => 'Administrators cannot delete their account here. Revoke admin first (php artisan admin:revoke).']);
        }
        if (trim((string) $request->input('confirm')) !== $user->name) {
            return back()->withErrors(['delete' => "Type your nickname, {$user->name}, exactly to confirm."]);
        }

        Auth::logout();
        $user->delete(); // games cascade
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Your account and all your games have been deleted.');
    }
}
