<?php
// Nearly Home's global leaderboards (App\Http\Controllers\Api\LeaderboardController).
return [
    // Campaign chapters in order; room keys are "<chapter>-<01..09>".
    'chapters' => ['cinder', 'ring', 'wormhole', 'enceladus', 'daphnis', 'rhea', 'dione', 'earth'],
    'difficulties' => ['cruise', 'standard', 'expert'],
    // Room key => highest believable score, generated from the game's audit (see leaderboard-rooms.php).
    'rooms' => require __DIR__.'/leaderboard-rooms.php',
    // Lower-case fragments refused in player names, after digits and symbols are read as letters (0→o, 1→i, @→a, $→s...).
    // Short on purpose: `php artisan board:hide <name>` handles anything this misses.
    'blocked_names' => ['fuck', 'shit', 'cunt', 'nigg', 'fagg', 'bitch', 'whore', 'nazi', 'hitler', 'penis', 'vagina', 'porn'],
];
