<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep the legacy /settings/* links out of the customer account shell.
 *
 * Sellers and admins are sent to their own settings area. Mutating requests
 * are never redirected: a stale form must still be able to PATCH/PUT/DELETE
 * and receive the real validation response.
 */
class RedirectRoleSettings
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET')) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $scope = match (true) {
            $user->isAdmin() => 'admin',
            $user->isSeller() => 'seller',
            default => null,
        };

        if ($scope === null) {
            return $next($request);
        }

        return redirect()->to($this->targetUrl($scope, $request->path()), 302);
    }

    private function targetUrl(string $scope, string $path): string
    {
        $tab = match ($path) {
            'settings/password' => 'password',
            'settings/appearance' => 'appearance',
            default => 'profile',
        };

        return "/{$scope}/settings/{$tab}";
    }
}
