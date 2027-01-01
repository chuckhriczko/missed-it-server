<?php
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\LeaderboardController;
use App\Http\Controllers\Api\LogController;
use App\Http\Controllers\Api\PlayerController;
use App\Http\Controllers\Api\PuzzleController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\TokenController;
use App\Http\Controllers\PuzzleController as WebPuzzleController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

Route::prefix('v1')->name('api.')->group(function () {
    Route::post('/tokens', [TokenController::class, 'store'])->middleware('throttle:api-login')->name('tokens.store');
    Route::post('/players', [PlayerController::class, 'store'])->middleware('throttle:player-create')->name('players.store');
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:game-reports')->name('reports.store');
    Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:game-feedback')->name('feedback.store');
    // A player token is optional here (Chain Reaction's /client-log does the same); with one, entries carry the player's id.
    Route::post('/logs', [LogController::class, 'store'])->middleware('throttle:game-logs')->name('logs.store');
    Route::middleware('throttle:api-public')->group(function () {
        Route::get('/puzzles', [PuzzleController::class, 'index'])->name('puzzles.index');
        Route::get('/puzzles/{puzzle}', [PuzzleController::class, 'show'])->name('puzzles.show');
        Route::get('/puzzles/{puzzle}/download', [WebPuzzleController::class, 'download'])->name('puzzles.download');
        Route::get('/leaderboards/{board}', [LeaderboardController::class, 'show'])->name('leaderboards.show');
        Route::post('/puzzles/{puzzle}/clears', [PuzzleController::class, 'clear'])->middleware('throttle:puzzle-clears')->name('puzzles.clears');
    });
    Route::middleware(['auth:sanctum', 'throttle:api-auth'])->group(function () {
        Route::get('/me', [TokenController::class, 'me'])->name('me');
        Route::patch('/me', [PlayerController::class, 'rename'])->middleware(CheckAbilities::class.':puzzles:write')->name('me.update');
        Route::get('/me/puzzles', [PuzzleController::class, 'index'])->name('me.puzzles');
        Route::post('/me/token', [PlayerController::class, 'refresh'])->middleware('throttle:token-create')->name('me.token');
        Route::post('/scores', [LeaderboardController::class, 'submit'])->middleware([CheckAbilities::class.':puzzles:write', 'throttle:score-submit'])->name('scores.store');
        Route::delete('/tokens/current', [TokenController::class, 'destroy'])->name('tokens.destroy');
        Route::post('/puzzles', [PuzzleController::class, 'store'])->middleware([CheckAbilities::class.':puzzles:write', 'throttle:puzzle-uploads'])->name('puzzles.store');
        Route::delete('/puzzles/{puzzle}', [PuzzleController::class, 'destroy'])->middleware(CheckAbilities::class.':puzzles:write')->name('puzzles.destroy');
    });
});
