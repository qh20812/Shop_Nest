<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The prepaid wallet is a personal ledger for customers and for sellers whose
 * promotion budgets are debited from it. Admins and shippers have no spending
 * path, so their personal wallet is not part of the UI.
 */
class EnsureWalletAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // The pivot constraint and the role filter must stay in one group:
        // an ungrouped `orWhere` turns the relation constraint into
        // `(user_id = ? and role = 'Customer') or (role = 'Seller')`, which
        // matches any account as soon as one seller exists in the database.
        $allowed = $user !== null && $user->role()
            ->where(function ($query) {
                $query->where('name->en', 'Customer')
                    ->orWhere('name->en', 'Seller');
            })
            ->exists();

        if ($allowed) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'The wallet is available to customers and sellers.');
        }

        if ($user !== null && $user->role()->where('name->en', 'Admin')->exists()) {
            return redirect('/admin/dashboard');
        }

        if ($user !== null && $user->role()->where('name->en', 'Shipper')->exists()) {
            return redirect('/shipper/dashboard');
        }

        return redirect('/');
    }
}
