<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Auth;

use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Pterodactyl\Facades\Activity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Events\Auth\DirectLogin;

class Login
{
    public static function finish(Request $request, User $user): void
    {
        if ($user->use_totp) {
            throw new \LogicException('techtyl auth: Nutzer mit 2FA duerfen nicht direkt angemeldet werden');
        }

        $request->session()->remove('auth_confirmation_token');
        $request->session()->regenerate();

        Auth::guard()->login($user, true);

        Event::dispatch(new DirectLogin($user, true));
    }

    public static function checkpoint(Request $request, User $user): void
    {
        Activity::event('auth:checkpoint')->withRequestMetadata()->subject($user)->log();

        $request->session()->put('auth_confirmation_token', [
            'user_id' => $user->id,
            'token_value' => Str::random(64),
            'expires_at' => CarbonImmutable::now()->addMinutes(5),
        ]);
    }

    public static function pendingCheckpoint(Request $request): ?string
    {
        $details = $request->session()->get('auth_confirmation_token');
        if (!is_array($details) || !is_string($details['token_value'] ?? null)) {
            return null;
        }
        $expires = $details['expires_at'] ?? null;
        if (!$expires instanceof \Carbon\CarbonInterface || $expires->isBefore(CarbonImmutable::now())) {
            return null;
        }

        return $details['token_value'];
    }
}
