<?php

use App\Models\AssistantConversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/* A live support conversation: only the customer it belongs to listens. */
Broadcast::channel('assistant.{token}', fn (User $user, string $token): bool => AssistantConversation::query()
    ->where('token', $token)
    ->where('user_id', $user->id)
    ->exists());
