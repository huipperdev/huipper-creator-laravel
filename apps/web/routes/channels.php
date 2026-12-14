<?php

use App\Domains\Realtime\Models\LiveSession;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;

Broadcast::channel('user.{publicId}', function (User $user, string $publicId): bool {
    return $user->isOperational() && hash_equals($user->public_id, $publicId);
});

Broadcast::channel('live.{livePublicId}', function (User $user, string $livePublicId): bool {
    if (! $user->isOperational()) {
        return false;
    }

    $session = LiveSession::query()
        ->where('public_id', $livePublicId)
        ->whereIn('status', ['live', 'reconnecting'])
        ->first();

    if ($session === null) {
        return false;
    }

    if ($session->creator_user_id === $user->id) {
        return true;
    }

    return DB::table('live_participants')
        ->where('live_session_id', $session->id)
        ->where('user_id', $user->id)
        ->whereNull('kicked_at_utc')
        ->exists();
});
