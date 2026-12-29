<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GameTokens;
use App\Services\PlayerNames;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
// Name-only players for sharing straight from the game. A player is a user with a placeholder
// email and a random password, so it can never sign in on the website; the game keeps its token.
class PlayerController extends Controller
{
    public const EMAIL_DOMAIN = 'players.missedit.invalid';
    // Names appear on the public leaderboards, so a short blocked-word list (config/leaderboard.php) applies too; board:hide covers the rest.
    public function store(Request $request, GameTokens $tokens)
    {
        $data = $request->validate(PlayerNames::rules());
        $user = User::create(['name' => trim($data['name']), 'email' => 'player-'.Str::uuid().'@'.self::EMAIL_DOMAIN, 'password' => Str::random(64)]);
        $token = $tokens->issue($user, 'Puzzle Studio');
        \Illuminate\Support\Facades\Log::info('Player created', ['player' => $user->name]);
        return response()->json(['token_type' => 'Bearer', 'token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at->toIso8601String(), 'name' => $user->name], 201)
            ->header('Cache-Control', 'no-store');
    }
    // Another five years for a player whose token is still valid, so a long-time player keeps their name and scores. It stays
    // the same token: a new one would lock out a phone that never got the reply, and any other phone that Android's backup
    // gave the old one to.
    public function refresh(Request $request, GameTokens $tokens)
    {
        $token = $tokens->extend($request->user()->currentAccessToken());
        return response()->json(['token_type' => 'Bearer', 'token' => $request->bearerToken(), 'expires_at' => $token->expires_at->toIso8601String(), 'name' => $request->user()->name])
            ->header('Cache-Control', 'no-store');
    }
    public function rename(Request $request)
    {
        $data = $request->validate(PlayerNames::rules());
        $request->user()->forceFill(['name' => trim($data['name'])])->save();
        return response()->json(['data' => ['name' => $request->user()->name]])->header('Cache-Control', 'no-store');
    }
}
