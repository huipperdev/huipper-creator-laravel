<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('user.{publicId}', function (User $user, string $publicId): bool {
    return $user->isOperational() && hash_equals($user->public_id, $publicId);
});
