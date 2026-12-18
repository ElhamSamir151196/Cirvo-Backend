<?php

namespace App\Modules\Messaging\Providers;

use App\Modules\Messaging\Broadcasting\ConversationChannel;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\RateLimiter;

final class MessagingServiceProvider extends ModuleServiceProvider
{
    /** Messages a member may send (or edit) per minute. */
    public const PER_MINUTE = 30;

    protected function moduleName(): string
    {
        return 'Messaging';
    }

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(self::PER_MINUTE)->by($request->user()?->id ?: $request->ip()));

        Broadcast::channel('conversations.{conversationId}', ConversationChannel::class);
    }
}
