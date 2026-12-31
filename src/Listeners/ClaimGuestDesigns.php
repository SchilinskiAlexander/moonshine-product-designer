<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Listeners;

use Illuminate\Auth\Events\Login;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;

/**
 * Gast-Gestaltungen beim Anmelden ins Kundenkonto übernehmen.
 */
final class ClaimGuestDesigns
{
    public function handle(Login $event): void
    {
        if ($event->guard !== (string) config('moonshine-shop.customer_guard', 'web') || ! app()->bound('session')) {
            return;
        }

        $token = session(DesignOwner::SESSION_KEY);

        if (\is_string($token)) {
            DesignOwner::claim($token, (int) $event->user->getAuthIdentifier());
            session()->forget(DesignOwner::SESSION_KEY);
        }
    }
}
