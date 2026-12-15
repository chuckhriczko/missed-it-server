<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GameTokens;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
// Name-only players for sharing straight from the game. A player is a user with a placeholder
// email and a random password, so it can never sign in on the website; the game keeps its token.
class PlayerController extends Controller
{
    public const EMAIL_DOMAIN = 'players.missedit.invalid';
    // Names appear on the public leaderboards, so a short blocked-word list (config/leaderboard.php) applies too; board:hide covers the rest.
    private static function nameRules(): array
    {
        return ['name' => ['required', 'string', 'max:40', 'regex:/\S/', function (string $attribute, mixed $value, \Closure $fail) {
            $plain = preg_replace('/[^a-z]/', '', strtr(strtolower((string) $value), ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's']));
            foreach (config('leaderboard.blocked_names', []) as $word) if (str_contains($plain, $word)) { $fail('Please choose a different name.'); return; }
        }]];
    }
    public function store(Request $request, GameTokens $tokens)
    {
        $data = $request->validate(self::nameRules());
        $user = User::create(['name' => trim($data['name']), 'email' => 'player-'.Str::uuid().'@'.self::EMAIL_DOMAIN, 'password' => Str::random(64)]);
        $token = $tokens->issue($user, 'Puzzle Studio');
        \Illuminate\Support\Facades\Log::info('Player created', ['player' => $user->name]);
        return response()->json(['token_type' => 'Bearer', 'token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at->toIso8601String(), 'name' => $user->name], 201)
            ->header('Cache-Control', 'no-store');
    }
    // A fresh 90-day token for a player whose current one is still valid, so a long-time player keeps their name and scores.
    public function refresh(Request $request, GameTokens $tokens)
    {
        $user = $request->user();
        $request->user()->currentAccessToken()->delete();
        $token = $tokens->issue($user, 'Nearly Home');
        return response()->json(['token_type' => 'Bearer', 'token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at->toIso8601String(), 'name' => $user->name])
            ->header('Cache-Control', 'no-store');
    }
    public function rename(Request $request)
    {
        $data = $request->validate(self::nameRules());
        $request->user()->forceFill(['name' => trim($data['name'])])->save();
        return response()->json(['data' => ['name' => $request->user()->name]])->header('Cache-Control', 'no-store');
    }
}
