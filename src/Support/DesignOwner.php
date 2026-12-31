<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;

/**
 * Eigentümer von Gestaltungen und Uploads: angemeldeter Kunde oder Gast-Sitzung.
 * Gäste erhalten einen zufälligen Schlüssel in der Sitzung; beim Anmelden gehen
 * ihre Gestaltungen ans Konto (ClaimGuestDesigns).
 */
final class DesignOwner
{
    public const string SESSION_KEY = 'moonshine-product-designer.owner';

    public function userId(): ?int
    {
        $id = Auth::guard((string) config('moonshine-shop.customer_guard', 'web'))->id();

        return $id === null ? null : (int) $id;
    }

    public function token(bool $create = false): ?string
    {
        $token = session(self::SESSION_KEY);

        if (! \is_string($token) && $create) {
            $token = Str::random(40);
            session()->put(self::SESSION_KEY, $token);
        }

        return \is_string($token) ? $token : null;
    }

    /**
     * Eigentümerspalten für neue Gestaltungen und Uploads.
     *
     * @return array{user_id: int|null, owner_token: string|null}
     */
    public function attributes(): array
    {
        $userId = $this->userId();

        return ['user_id' => $userId, 'owner_token' => $userId === null ? $this->token(create: true) : null];
    }

    /**
     * @template TModel of Design|DesignAsset
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scope(Builder $query): Builder
    {
        $userId = $this->userId();
        $token = $this->token();

        if ($userId !== null) {
            return $query->where('user_id', $userId);
        }

        if ($token === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereNull('user_id')->where('owner_token', $token);
    }

    public function owns(Design|DesignAsset $model): bool
    {
        $userId = $this->userId();

        if ($userId !== null) {
            return $model->user_id === $userId;
        }

        $token = $this->token();

        return $model->user_id === null && $token !== null && hash_equals((string) $model->owner_token, $token);
    }

    /**
     * Gast-Gestaltungen und -Uploads einem Konto zuordnen.
     */
    public static function claim(string $token, int $userId): void
    {
        foreach ([Design::class, DesignAsset::class] as $model) {
            $model::query()->whereNull('user_id')->where('owner_token', $token)->update(['user_id' => $userId, 'owner_token' => null]);
        }
    }
}
