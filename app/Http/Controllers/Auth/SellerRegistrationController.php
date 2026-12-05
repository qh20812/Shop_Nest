<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Rules\ValidPhoneNumber;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SellerRegistrationController extends Controller
{
    /**
     * Display the seller registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/SellerRegister');
    }

    /**
     * Handle an incoming seller registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Chuẩn hoá email để không tạo tài khoản trùng chỉ khác hoa/thường.
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        if (filled($request->input('phone_number'))) {
            $country = (string) ($request->input('phone_country') ?: PhoneNumber::DEFAULT_REGION);
            $e164 = PhoneNumber::combine($country, (string) $request->input('phone_number'));

            if ($e164 !== null) {
                $request->merge([
                    'phone_number' => $e164,
                    'phone_country' => $country,
                ]);
            }
        }

        $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users',
            'email' => 'required|string|email|max:255|unique:users',
            'phone_country' => 'nullable|string|size:2',
            'phone_number' => ['required', 'string', new ValidPhoneNumber, 'unique:users'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'shop_name' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            DB::beginTransaction();

            $sellerRole = Role::where('name->en', 'Seller')->firstOrFail();

            $user = User::create([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'username' => $request->username,
                'email' => $request->email,
                'locale' => app()->getLocale(),
                'phone_number' => $request->phone_number,
                'phone_country' => $request->phone_country ?? PhoneNumber::DEFAULT_REGION,
                'password' => Hash::make($request->password),
            ]);

            $user->roles()->attach($sellerRole->id);

            // Create a Shop record if the registrant supplied a shop name during registration.
            // This keeps the user->shop storefront in sync with the seller profile.
            if ($request->filled('shop_name')) {
                $shopName = $request->input('shop_name');
                $slugBase = Str::slug($shopName);
                // make slug unique by appending user id if necessary
                $slug = $slugBase;
                if (Shop::where('slug', $slug)->exists()) {
                    $slug = sprintf('%s-%s', $slugBase, $user->id);
                }

                Shop::create([
                    'owner_id' => $user->id,
                    'name' => $shopName,
                    'slug' => $slug,
                    'status' => 'pending',
                ]);
            }

            DB::commit();

            event(new Registered($user));

            Auth::login($user);

            // Redirect to seller dashboard if it exists, otherwise home
            return redirect()->route('seller.dashboard.index');

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Seller registration failed: '.$e->getMessage());

            return back()->with('error', 'An unexpected error occurred during registration. Please try again.');
        }
    }
}
